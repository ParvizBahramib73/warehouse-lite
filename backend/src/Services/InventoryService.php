<?php
declare(strict_types=1);
namespace Anbar\Services;

use Anbar\Database\Sql;
use Anbar\Domain\Amount;
use Anbar\Domain\Fefo;
use Anbar\Domain\Quantity;
use Anbar\Http\Problem;
use Anbar\Security\Uuid;
use Anbar\Tenancy\TenantContext;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;

/** Internal transaction proof for G2-A; no public HTTP command is enabled. */
final class InventoryService
{
    public function __construct(private PDO $pdo, private ?Closure $faultHook = null) {}

    public function purchase(TenantContext $context, string $operationId, array $command): array
    {
        self::keys($command, ['kind','supplier_id','payment_method','lines','cheque']);
        return (new CommandBus($this->pdo))->execute($context, $operationId, 'purchases.create', $command, function () use ($context, $command): array {
            $tenant = $context->tenantId;
            $kind = $command['kind'] ?? 'purchase';
            $supplier = $command['supplier_id'] ?? null;
            $method = $command['payment_method'] ?? 'credit';
            if (!in_array($kind, ['opening','purchase'], true) || !in_array($method, ['cash','transfer','credit','check'], true)
                || ($kind === 'opening' && ($supplier !== null || $method === 'check')) || ($kind === 'purchase' && $supplier === null)) {
                throw new Problem('INVALID_INPUT', 422, 'Invalid purchase header.');
            }
            if ($supplier !== null) {
                $this->party($context, 'suppliers', Uuid::check($supplier));
            }
            $rawLines = $this->lines($command['lines'] ?? null, 50);
            $products = $this->lockProducts($context, $rawLines);
            $lines = [];
            $total = '0';
            foreach ($rawLines as $line) {
                self::keys($line, ['product_id','unit_code','quantity','unit_price_irr','expires_on']);
                $product = $products[$line['product_id']];
                $snapshot = $this->snapshot($context, $product, $line);
                $price = Amount::integer($line['unit_price_irr'] ?? '', $kind !== 'opening');
                $lineTotal = Amount::lineTotal($price, $snapshot['input_thousandths']);
                $total = Amount::add($total, $lineTotal);
                $lines[] = $snapshot + ['id'=>Uuid::create(), 'lot_id'=>Uuid::create(), 'unit_price_irr'=>$price, 'total_irr'=>$lineTotal, 'expires_on'=>self::date($line['expires_on'] ?? null)];
            }
            $purchaseId = Uuid::create();
            Sql::insert($this->pdo, 'purchases', ['tenant_id'=>$tenant,'id'=>$purchaseId,'supplier_id'=>$supplier,'kind'=>$kind,'payment_method'=>$method,'total_irr'=>$total,'created_by'=>$context->userId]);
            foreach ($lines as $index => $line) {
                $lotId = $line['lot_id'];
                unset($line['lot_id']);
                Sql::insert($this->pdo, 'purchase_lines', ['tenant_id'=>$tenant,'purchase_id'=>$purchaseId,'line_no'=>$index + 1] + $line);
                Sql::insert($this->pdo, 'inventory_lots', ['tenant_id'=>$tenant,'id'=>$lotId,'purchase_line_id'=>$line['id'],'product_id'=>$line['product_id'],'quantity_base'=>$line['quantity_base'],'remaining_base'=>$line['quantity_base'],'total_cost_irr'=>$line['total_irr'],'expires_on'=>$line['expires_on']]);
                Sql::insert($this->pdo, 'inventory_movements', ['tenant_id'=>$tenant,'id'=>Uuid::create(),'product_id'=>$line['product_id'],'lot_id'=>$lotId,'kind'=>$kind,'delta_base'=>$line['quantity_base'],'purchase_line_id'=>$line['id'],'created_by'=>$context->userId]);
                $this->changeBalance($context, $line['product_id'], $line['quantity_base'], false);
                $product = $products[$line['product_id']];
                $basePrice = Amount::ratioHalfUp($line['unit_price_irr'], $product['base_kind'] === 'gram' ? '1000' : '1', $line['factor_base']);
                $settings = Sql::one($this->pdo, 'SELECT margin_bps FROM tenant_settings WHERE tenant_id=?', [$tenant]);
                $replacement = $product['replacement_price_irr'] === '0' ? $basePrice : $product['replacement_price_irr'];
                $salePrice = $product['replacement_price_irr'] === '0' ? Amount::suggestedPrice($replacement, $settings['margin_bps'] ?? '1000') : $product['sale_price_irr'];
                Sql::run($this->pdo, 'UPDATE products SET last_buy_price_irr=?,replacement_price_irr=?,sale_price_irr=?,version=version+1 WHERE tenant_id=? AND id=?', [$basePrice,$replacement,$salePrice,$tenant,$line['product_id']]);
                $products[$line['product_id']]['replacement_price_irr'] = $replacement;
                $products[$line['product_id']]['sale_price_irr'] = $salePrice;
            }
            if ($method === 'check') {
                $cheque = $command['cheque'] ?? [];
                if (!is_array($cheque)) {
                    throw new Problem('INVALID_INPUT', 422, 'Cheque details are required.');
                }
                self::keys($cheque, ['number','issue_date','due_date']);
                $number = trim($cheque['number'] ?? '');
                $issue = self::date($cheque['issue_date'] ?? null);
                $due = self::date($cheque['due_date'] ?? null);
                if ($number === '' || strlen($number) > 100 || $issue === null || $due === null || $total === '0') {
                    throw new Problem('INVALID_INPUT', 422, 'Valid cheque details are required.');
                }
                $chequeId = Uuid::create();
                Sql::insert($this->pdo, 'cheques', ['tenant_id'=>$tenant,'id'=>$chequeId,'supplier_id'=>$supplier,'purchase_id'=>$purchaseId,'number'=>$number,'issue_date'=>$issue,'due_date'=>$due,'amount_irr'=>$total,'created_by'=>$context->userId]);
                Sql::insert($this->pdo, 'cheque_events', ['tenant_id'=>$tenant,'id'=>Uuid::create(),'cheque_id'=>$chequeId,'from_status'=>null,'to_status'=>'pending','version'=>'1','reason'=>'purchase.created','created_by'=>$context->userId]);
            } elseif (isset($command['cheque'])) {
                throw new Problem('INVALID_INPUT', 422, 'Cheque details require check payment.');
            }
            $this->checkpoint();
            return ['type'=>'purchase','id'=>$purchaseId,'total_irr'=>$total,'line_count'=>count($lines)];
        });
    }

    public function sale(TenantContext $context, string $operationId, array $command): array
    {
        self::keys($command, ['customer_id','lines','initial_payment_irr','payment_method']);
        return (new CommandBus($this->pdo))->execute($context, $operationId, 'sales.finalize', $command, function () use ($context, $command): array {
            $tenant = $context->tenantId;
            $customer = $this->party($context, 'customers', Uuid::check($command['customer_id'] ?? ''));
            $rawLines = $this->lines($command['lines'] ?? null, 50);
            $products = $this->lockProducts($context, $rawLines);
            $lines = [];
            $required = [];
            $total = '0';
            $replacementTotal = '0';
            foreach ($rawLines as $line) {
                self::keys($line, ['product_id','unit_code','quantity']);
                $product = $products[$line['product_id']];
                $snapshot = $this->snapshot($context, $product, $line);
                $baseFactor = $product['base_kind'] === 'gram' ? '1000' : '1';
                $price = Amount::integer(Amount::ratioHalfUp($product['sale_price_irr'], $snapshot['factor_base'], $baseFactor));
                $lineTotal = Amount::lineTotal($price, $snapshot['input_thousandths']);
                $replacement = Amount::ratioHalfUp($product['replacement_price_irr'], $snapshot['quantity_base'], $baseFactor);
                $total = Amount::add($total, $lineTotal);
                $replacementTotal = Amount::add($replacementTotal, $replacement);
                $required[$product['id']] = Amount::add($required[$product['id']] ?? '0', $snapshot['quantity_base']);
                $lines[] = $snapshot + ['id'=>Uuid::create(),'product_name_snapshot'=>$product['name'],'unit_price_irr'=>$price,'total_irr'=>$lineTotal,'replacement_cost_irr'=>$replacement];
            }
            $payment = Amount::integer($command['initial_payment_irr'] ?? '0');
            $method = $command['payment_method'] ?? 'cash';
            if (Amount::compare($payment, $total) > 0 || !in_array($method, ['cash','transfer'], true)) {
                throw new Problem('INVALID_PAYMENT', 422, 'Payment cannot exceed the invoice total.');
            }
            $utc = (string) $this->pdo->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
            $today = (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Tehran'))->format('Y-m-d');
            $allocations = [];
            $historical = '0';
            ksort($required, SORT_STRING);
            foreach ($required as $productId => $quantity) {
                // ID ordering is the lock order; FEFO ordering happens only after locks.
                $lots = Sql::run($this->pdo, 'SELECT id,expires_on AS expiry_date,created_at,quantity_base,remaining_base,total_cost_irr AS total_amount FROM inventory_lots WHERE tenant_id=? AND product_id=? ORDER BY id FOR UPDATE', [$tenant,$productId])->fetchAll();
                try {
                    $chosen = Fefo::allocate($lots, $quantity, $today);
                } catch (DomainException $error) {
                    throw new Problem('INSUFFICIENT_STOCK', 409, 'Insufficient unexpired stock.');
                }
                foreach ($chosen as $index => $allocation) {
                    $historical = Amount::add($historical, $allocation['acquisition_cost']);
                    $allocations[] = ['id'=>Uuid::create(),'product_id'=>$productId,'lot_id'=>$allocation['lot_id'],'allocation_order'=>$index + 1,'quantity_base'=>$allocation['quantity_base'],'cost_irr'=>$allocation['acquisition_cost']];
                }
            }
            $sequence = Sql::one($this->pdo, "SELECT `last_value` FROM invoice_sequences WHERE tenant_id=? AND business_date=? AND document_type='sale' FOR UPDATE", [$tenant,$today]);
            $next = Amount::add($sequence['last_value'] ?? '0', '1');
            if (Amount::compare($next, '999999') > 0) {
                throw new Problem('SEQUENCE_EXHAUSTED', 409, 'Daily invoice sequence limit reached.');
            }
            if ($sequence) {
                Sql::run($this->pdo, "UPDATE invoice_sequences SET `last_value`=? WHERE tenant_id=? AND business_date=? AND document_type='sale'", [$next,$tenant,$today]);
            } else {
                Sql::insert($this->pdo, 'invoice_sequences', ['tenant_id'=>$tenant,'business_date'=>$today,'document_type'=>'sale','last_value'=>$next]);
            }
            $number = 'WL-'.str_replace('-', '', $today).'-'.str_pad($next, 6, '0', STR_PAD_LEFT);
            $saleId = Uuid::create();
            $invoiceId = Uuid::create();
            Sql::insert($this->pdo, 'sales', ['tenant_id'=>$tenant,'id'=>$saleId,'customer_id'=>$customer['id'],'status'=>'posted','created_by'=>$context->userId]);
            Sql::insert($this->pdo, 'invoices', ['tenant_id'=>$tenant,'id'=>$invoiceId,'sale_id'=>$saleId,'customer_id'=>$customer['id'],'number'=>$number,'business_date'=>$today,'total_irr'=>$total,'historical_cost_irr'=>$historical,'replacement_cost_irr'=>$replacementTotal,'customer_name_snapshot'=>$customer['name'],'customer_phone_snapshot'=>$customer['phone'],'customer_address_snapshot'=>$customer['address'],'created_by'=>$context->userId]);
            foreach ($lines as $index => $line) {
                Sql::insert($this->pdo, 'invoice_lines', ['tenant_id'=>$tenant,'invoice_id'=>$invoiceId,'line_no'=>$index + 1] + $line);
            }
            foreach ($allocations as $allocation) {
                Sql::insert($this->pdo, 'sale_lot_allocations', ['tenant_id'=>$tenant,'sale_id'=>$saleId] + $allocation);
                Sql::insert($this->pdo, 'inventory_movements', ['tenant_id'=>$tenant,'id'=>Uuid::create(),'product_id'=>$allocation['product_id'],'lot_id'=>$allocation['lot_id'],'kind'=>'sale','delta_base'=>'-'.$allocation['quantity_base'],'sale_allocation_id'=>$allocation['id'],'created_by'=>$context->userId]);
                $affected = Sql::run($this->pdo, 'UPDATE inventory_lots SET remaining_base=remaining_base-? WHERE tenant_id=? AND id=? AND remaining_base>=?', [$allocation['quantity_base'],$tenant,$allocation['lot_id'],$allocation['quantity_base']])->rowCount();
                if ($affected !== 1) {
                    throw new Problem('STOCK_CONFLICT', 409, 'Inventory changed.');
                }
                $this->changeBalance($context, $allocation['product_id'], $allocation['quantity_base'], true);
            }
            Sql::insert($this->pdo, 'customer_account_events', ['tenant_id'=>$tenant,'id'=>Uuid::create(),'customer_id'=>$customer['id'],'kind'=>'invoice','delta_irr'=>$total,'invoice_id'=>$invoiceId]);
            if ($payment !== '0') {
                $paymentId = Uuid::create();
                Sql::insert($this->pdo, 'payments', ['tenant_id'=>$tenant,'id'=>$paymentId,'customer_id'=>$customer['id'],'amount_irr'=>$payment,'method'=>$method,'created_by'=>$context->userId]);
                Sql::insert($this->pdo, 'invoice_payment_allocations', ['tenant_id'=>$tenant,'id'=>Uuid::create(),'payment_id'=>$paymentId,'invoice_id'=>$invoiceId,'customer_id'=>$customer['id'],'amount_irr'=>$payment]);
                Sql::insert($this->pdo, 'customer_account_events', ['tenant_id'=>$tenant,'id'=>Uuid::create(),'customer_id'=>$customer['id'],'kind'=>'payment','delta_irr'=>'-'.$payment,'payment_id'=>$paymentId]);
            }
            $this->checkpoint();
            return ['type'=>'invoice','id'=>$invoiceId,'sale_id'=>$saleId,'number'=>$number,'total_irr'=>$total,'historical_cost_irr'=>$historical,'replacement_cost_irr'=>$replacementTotal];
        });
    }

    private function lockProducts(TenantContext $context, array $lines): array
    {
        $ids = [];
        foreach ($lines as $line) {
            $ids[] = Uuid::check($line['product_id'] ?? '');
        }
        $ids = array_values(array_unique($ids));
        sort($ids, SORT_STRING);
        $products = [];
        foreach ($ids as $id) {
            $product = Sql::one($this->pdo, 'SELECT * FROM products WHERE tenant_id=? AND id=? AND archived_at IS NULL FOR UPDATE', [$context->tenantId,$id]);
            if (!$product) {
                throw new Problem('NOT_FOUND', 404, 'Resource not found.');
            }
            $products[$id] = $product;
        }
        foreach ($ids as $id) {
            $balance = Sql::one($this->pdo, 'SELECT on_hand_base,writes_frozen FROM inventory_balances WHERE tenant_id=? AND product_id=? FOR UPDATE', [$context->tenantId,$id]);
            if ($balance && $balance['writes_frozen'] === '1') {
                throw new Problem('INVENTORY_FROZEN', 409, 'Inventory requires reconciliation.');
            }
            $lots = Sql::run($this->pdo, 'SELECT id,remaining_base FROM inventory_lots WHERE tenant_id=? AND product_id=? ORDER BY id FOR UPDATE', [$context->tenantId,$id])->fetchAll();
            $sum = '0';
            foreach ($lots as $lot) {
                $journal = (string) Sql::run($this->pdo, 'SELECT COALESCE(SUM(delta_base),0) FROM inventory_movements WHERE tenant_id=? AND lot_id=?', [$context->tenantId,$lot['id']])->fetchColumn();
                if ($journal !== $lot['remaining_base']) {
                    throw new Problem('INVENTORY_MISMATCH', 409, 'Inventory requires reconciliation.');
                }
                $sum = Amount::add($sum, $lot['remaining_base']);
            }
            if ($sum !== ($balance['on_hand_base'] ?? '0')) {
                throw new Problem('INVENTORY_MISMATCH', 409, 'Inventory requires reconciliation.');
            }
            if (!$balance) {
                Sql::insert($this->pdo, 'inventory_balances', ['tenant_id'=>$context->tenantId,'product_id'=>$id,'on_hand_base'=>'0']);
            }
        }
        return $products;
    }

    private function snapshot(TenantContext $context, array $product, array $line): array
    {
        $unitCode = $line['unit_code'] ?? '';
        $unit = Sql::one($this->pdo, 'SELECT unit_label,factor_base FROM product_units WHERE tenant_id=? AND product_id=? AND unit_code=? FOR SHARE', [$context->tenantId,$product['id'],$unitCode]);
        if (!$unit) {
            throw new Problem('INVALID_UNIT', 422, 'Unit is not configured for this product.');
        }
        if (($unitCode === 'piece' && $unit['factor_base'] !== '1') || ($unitCode === 'kg' && $unit['factor_base'] !== '1000')) {
            throw new Problem('INVALID_UNIT', 422, 'Invalid configured base unit.');
        }
        $quantity = Quantity::parse(['kind'=>$product['base_kind'],'unitConfigs'=>[$unitCode=>$unit['factor_base']]], $unitCode, $line['quantity'] ?? '');
        return ['product_id'=>$product['id'],'unit_code'=>$unitCode,'unit_label'=>$unit['unit_label'],'base_kind'=>$product['base_kind'],'factor_base'=>$quantity['factor'],'quantity_base'=>$quantity['base'],'input_thousandths'=>$quantity['thousandths']];
    }

    private function changeBalance(TenantContext $context, string $productId, string $quantity, bool $subtract): void
    {
        $row = Sql::one($this->pdo, 'SELECT on_hand_base FROM inventory_balances WHERE tenant_id=? AND product_id=? FOR UPDATE', [$context->tenantId,$productId]);
        $next = $subtract ? Amount::subtract($row['on_hand_base'], $quantity) : Amount::add($row['on_hand_base'], $quantity);
        Amount::integer($next);
        Sql::run($this->pdo, 'UPDATE inventory_balances SET on_hand_base=?,version=version+1 WHERE tenant_id=? AND product_id=?', [$next,$context->tenantId,$productId]);
    }

    private function party(TenantContext $context, string $table, string $id): array
    {
        // $table is a source-code constant ('customers'/'suppliers'), not request input.
        return Sql::one($this->pdo, 'SELECT id,name,phone,address FROM '.$table.' WHERE tenant_id=? AND id=? AND archived_at IS NULL FOR SHARE', [$context->tenantId,$id])
            ?? throw new Problem('NOT_FOUND', 404, 'Resource not found.');
    }

    private function lines(mixed $lines, int $max): array
    {
        if (!is_array($lines) || !array_is_list($lines) || count($lines) < 1 || count($lines) > $max) {
            throw new Problem('INVALID_INPUT', 422, 'A bounded nonempty list of lines is required.');
        }
        foreach ($lines as $line) {
            if (!is_array($line)) {
                throw new Problem('INVALID_INPUT', 422, 'Invalid document line.');
            }
        }
        return $lines;
    }

    private static function keys(array $input, array $allowed): void
    {
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw new Problem('INVALID_INPUT', 422, 'Unknown input field.');
        }
    }

    private static function date(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d') !== $value || $value < '1000-01-01') {
            throw new Problem('INVALID_DATE', 422, 'Invalid ISO calendar date.');
        }
        return $value;
    }

    private function checkpoint(): void
    {
        if ($this->faultHook !== null) {
            ($this->faultHook)('after_movements');
        }
    }
}
