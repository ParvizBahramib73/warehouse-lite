<?php
declare(strict_types=1);

require __DIR__.'/support.php';

use Anbar\Database\MigrationRunner;
use Anbar\Database\Sql;
use Anbar\Http\Problem;
use Anbar\Repositories\ProductRepository;
use Anbar\Security\Uuid;
use Anbar\Services\InventoryService;
use Anbar\Services\Reconciliation;
use Anbar\Tenancy\TenantContext;
use Anbar\Tests\Suite;
use function Anbar\Tests\{connection,id,seed,product,purchaseCommand,saleCommand,countRows,snapshot,concurrent};

$pdo = connection();
if ((int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn() !== 0) {
    throw new RuntimeException('Integration tests require an initially empty dedicated database; existing data will not be deleted.');
}
(new MigrationRunner($pdo, dirname(__DIR__).'/database/migrations'))->migrate();
$test = new Suite();
$fixtures = seed($pdo);
$a = $fixtures['a'];
$b = $fixtures['b'];
$contextA = TenantContext::fromAuthenticatedUser($pdo, $a['user'], $a['tenant']);
$contextB = TenantContext::fromAuthenticatedUser($pdo, $b['user'], $b['tenant']);
$reader = TenantContext::fromAuthenticatedUser($pdo, $fixtures['reader'], $a['tenant']);
$repo = new ProductRepository($pdo);
$service = new InventoryService($pdo);
$reconcile = new Reconciliation($pdo);
$sharedProduct = id(500);
$p = product($pdo, $a['tenant'], 'A product', '120', $sharedProduct);
product($pdo, $b['tenant'], 'B product with same UUID', '999', $sharedProduct);
$otherA = product($pdo, $a['tenant'], 'A literal%_! product', '150', id(501));
$onlyB = product($pdo, $b['tenant'], 'ONLY-B-SECRET', '999', id(502));

// Context never falls back to another tenant and every read path rechecks membership.
$test->same($repo->get($contextA, $sharedProduct)['name'], 'A product', 'same object UUID resolves within tenant A');
$test->same($repo->get($contextB, $sharedProduct)['name'], 'B product with same UUID', 'same object UUID resolves within tenant B');
$test->rejects(fn()=> $repo->get($contextA, $onlyB), 'cross-tenant get denied', Problem::class, 'NOT_FOUND');
$test->same($repo->page($contextA)['count'], '2', 'list count only includes tenant A');
$test->same($repo->page($contextA, 'ONLY-B-SECRET')['items'], [], 'search cannot disclose tenant B');
$test->same($repo->page($contextA, '%_!')['count'], '1', 'LIKE wildcard characters are literal search input');
$first = $repo->page($contextA, '', null, 1);
$next = $repo->page($contextA, '', $first['next_after'], 1);
$test->check($first['items'][0]['id'] !== $next['items'][0]['id'], 'keyset page advances within tenant');
$test->same($next['count'], '2', 'keyset count describes complete tenant filter');
$test->same(count($repo->exportPage($contextA)['items']), 2, 'internal export uses tenant scope');
$test->rejects(fn()=> $repo->exportPage($reader), 'export permission required', Problem::class, 'PERMISSION_DENIED');
$test->rejects(fn()=> TenantContext::fromAuthenticatedUser($pdo, $a['user'], $b['tenant']), 'membership required when selecting another tenant', Problem::class, 'MEMBERSHIP_REQUIRED');
$test->rejects(fn()=> TenantContext::fromAuthenticatedUser($pdo, $a['user'], ''), 'missing tenant has no default', InvalidArgumentException::class);
Sql::run($pdo, 'UPDATE users SET email_verified_at=NULL WHERE id=?', [$fixtures['reader']]);
try {
    $test->rejects(fn()=> $repo->page($reader), 'cached context cannot bypass current email verification', Problem::class, 'MEMBERSHIP_REQUIRED');
} finally {
    Sql::run($pdo, "UPDATE users SET email_verified_at='2026-01-01 00:00:00' WHERE id=?", [$fixtures['reader']]);
}

// Bounded synthetic purchase; same product repeated creates separate lots/movements.
$operation = Uuid::create();
$purchase = purchaseCommand($a, $p, '2');
$purchase['lines'][] = ['product_id'=>$p,'unit_code'=>'piece','quantity'=>'3','unit_price_irr'=>'200','expires_on'=>null];
$result = $service->purchase($contextA, $operation, $purchase);
$test->same($result['total_irr'], '800', 'batch amount recomputed exactly');
$test->same(countRows($pdo, 'inventory_lots', $a['tenant']), '2', 'repeated product lines retain separate lots');
$test->same(countRows($pdo, 'inventory_movements', $a['tenant']), '2', 'each purchase lot has its source movement');
$test->same(Sql::one($pdo, 'SELECT on_hand_base FROM inventory_balances WHERE tenant_id=? AND product_id=?', [$a['tenant'],$p])['on_hand_base'], '5', 'purchase stock projection sums repeated lines');
$test->same(countRows($pdo, 'audit_events', $a['tenant']), '1', 'successful operation writes one audit event');
$test->same(countRows($pdo, 'change_log', $a['tenant']), '1', 'successful operation writes one change event');
$test->check($reconcile->inspect($contextA)['ok'], 'purchase journal and both projections reconcile');
$before = snapshot($pdo);
$test->same($service->purchase($contextA, $operation, $purchase), $result, 'duplicate operation returns its original result');
$test->same(snapshot($pdo), $before, 'duplicate operation writes nothing including counter/audit');
$reordered = ['lines'=>array_map(static fn(array $line): array => array_reverse($line, true), $purchase['lines']),'payment_method'=>'cash','supplier_id'=>$a['supplier'],'kind'=>'purchase'];
$test->same($service->purchase($contextA, $operation, $reordered), $result, 'canonical object key order preserves idempotency');
$changed = $purchase;
$changed['lines'][0]['quantity'] = '4';
$test->rejects(fn()=> $service->purchase($contextA, $operation, $changed), 'same key different payload rejected', Problem::class, 'IDEMPOTENCY_CONFLICT');
$test->rejects(fn()=> $service->purchase($reader, $operation, $purchase), 'readable tenant does not allow replay of another actor operation', Problem::class, 'OPERATION_FORBIDDEN');
$test->rejects(fn()=> $service->purchase($reader, Uuid::create(), $purchase), 'new purchase requires command permission', Problem::class, 'PERMISSION_DENIED');
$test->same(snapshot($pdo), $before, 'rejected idempotency and permission requests have no effects');
$bPurchase = purchaseCommand($b, $sharedProduct, '1');
$bResult = $service->purchase($contextB, $operation, $bPurchase);
$test->check($bResult['id'] !== $result['id'], 'operation UUID is tenant scoped');
$test->same(countRows($pdo, 'idempotency_keys'), '2', 'same operation UUID exists independently in two tenants');

$before = snapshot($pdo);
$foreign = purchaseCommand($a, $onlyB, '1');
$test->rejects(fn()=> $service->purchase($contextA, Uuid::create(), $foreign), 'cross-tenant product write denied', Problem::class, 'NOT_FOUND');
$foreign = purchaseCommand($a, $p, '1');
$foreign['supplier_id'] = $b['supplier'];
$test->rejects(fn()=> $service->purchase($contextA, Uuid::create(), $foreign), 'cross-tenant supplier write denied', Problem::class, 'NOT_FOUND');
$invalid = $purchase;
$invalid['lines'][1]['quantity'] = '1.5';
$test->rejects(fn()=> $service->purchase($contextA, Uuid::create(), $invalid), 'invalid second batch row rejected', DomainException::class);
$test->same(snapshot($pdo), $before, 'invalid/foreign batch leaves every table unchanged');
$faulted = new InventoryService($pdo, static function (string $point): void {
    if ($point === 'after_movements') { throw new RuntimeException('SYNTHETIC_FAILURE_AFTER_MOVEMENTS'); }
});
$failure = $test->rejects(fn()=> $faulted->purchase($contextA, Uuid::create(), $purchase), 'injected purchase failure after stock moves rolls back', RuntimeException::class);
if ($failure->getMessage() !== 'SYNTHETIC_FAILURE_AFTER_MOVEMENTS') { throw $failure; }
$test->same($failure->getMessage(), 'SYNTHETIC_FAILURE_AFTER_MOVEMENTS', 'purchase fault hook was actually reached');
$test->same(snapshot($pdo), $before, 'purchase rollback includes lines/lots/prices/balances/audit/idempotency');
$badCheque = $purchase;
$badCheque['payment_method'] = 'check';
$badCheque['cheque'] = ['number'=>'SYNTHETIC-CHEQUE','issue_date'=>'2026-11-30','due_date'=>null];
$test->rejects(fn()=> $service->purchase($contextA, Uuid::create(), $badCheque), 'missing cheque due date rejected after purchase staging', Problem::class, 'INVALID_INPUT');
$test->same(snapshot($pdo), $before, 'late cheque validation rolls back all purchase effects');
$goodCheque = $badCheque;
$goodCheque['cheque']['due_date'] = '2099-01-01';
$chequeResult = $service->purchase($contextA, Uuid::create(), $goodCheque);
$cheques = Sql::run($pdo, 'SELECT amount_irr,status FROM cheques WHERE tenant_id=? AND purchase_id=?', [$a['tenant'],$chequeResult['id']])->fetchAll();
$test->same($cheques, [['amount_irr'=>'800','status'=>'pending']], 'one pending cheque covers the batch sum');
$test->same(countRows($pdo, 'cheque_events', $a['tenant']), '1', 'cheque creation writes its initial event');

// Server time and catalog prices govern posting. Repeated lines consume their aggregate.
$saleOperation = Uuid::create();
$sale = saleCommand($a, $p, '2', '100');
$sale['lines'][] = ['product_id'=>$p,'unit_code'=>'piece','quantity'=>'1'];
$before = snapshot($pdo);
$failure = $test->rejects(fn()=> $faulted->sale($contextA, Uuid::create(), $sale), 'injected sale failure after movements rolls back', RuntimeException::class);
if ($failure->getMessage() !== 'SYNTHETIC_FAILURE_AFTER_MOVEMENTS') { throw $failure; }
$test->same($failure->getMessage(), 'SYNTHETIC_FAILURE_AFTER_MOVEMENTS', 'sale fault hook was actually reached');
$test->same(snapshot($pdo), $before, 'sale rollback includes sequence/receipt/allocations/journals/audit');
$tooMuch = $sale;
$tooMuch['initial_payment_irr'] = '361';
$test->rejects(fn()=> $service->sale($contextA, Uuid::create(), $tooMuch), 'initial payment cannot exceed recomputed invoice', Problem::class, 'INVALID_PAYMENT');
$badPrice = $sale;
$badPrice['lines'][0]['unit_price_irr'] = '1';
$test->rejects(fn()=> $service->sale($contextA, Uuid::create(), $badPrice), 'browser cannot override server catalog price', Problem::class, 'INVALID_INPUT');
$otherCustomer = $sale;
$otherCustomer['customer_id'] = $b['customer'];
$test->rejects(fn()=> $service->sale($contextA, Uuid::create(), $otherCustomer), 'cross-tenant customer cannot receive an invoice', Problem::class, 'NOT_FOUND');
$test->same(snapshot($pdo), $before, 'invalid sale requests leave all tables unchanged');
$invoice = $service->sale($contextA, $saleOperation, $sale);
$test->same($invoice['total_irr'], '360', 'sale price is derived from server catalog');
$test->check((bool) preg_match('/^WL-[0-9]{8}-[0-9]{6}$/D', $invoice['number']), 'invoice number uses approved format');
$test->same(Sql::run($pdo, 'SELECT SUM(quantity_base) FROM sale_lot_allocations WHERE tenant_id=? AND sale_id=?', [$a['tenant'],$invoice['sale_id']])->fetchColumn(), '3', 'duplicate sale lines allocate total requested stock');
$test->same(Sql::one($pdo, 'SELECT on_hand_base FROM inventory_balances WHERE tenant_id=? AND product_id=?', [$a['tenant'],$p])['on_hand_base'], '7', 'sale decreases aggregate stock once');
$test->same(countRows($pdo, 'payments', $a['tenant']), '1', 'initial receipt written once');
$test->same(Sql::run($pdo, 'SELECT SUM(delta_irr) FROM customer_account_events WHERE tenant_id=? AND customer_id=?', [$a['tenant'],$a['customer']])->fetchColumn(), '260', 'invoice and receipt journal yield correct balance');
$posted = Sql::one($pdo, 'SELECT * FROM invoices WHERE tenant_id=? AND id=?', [$a['tenant'],$invoice['id']]);
Sql::run($pdo, "UPDATE customers SET name='Changed synthetic name',phone='000-new',address='Changed synthetic address' WHERE tenant_id=? AND id=?", [$a['tenant'],$a['customer']]);
Sql::run($pdo, "UPDATE products SET sale_price_irr=180 WHERE tenant_id=? AND id=?", [$a['tenant'],$p]);
$test->same(Sql::one($pdo, 'SELECT * FROM invoices WHERE tenant_id=? AND id=?', [$a['tenant'],$invoice['id']]), $posted, 'posted customer snapshot survives catalog edits');
$before = snapshot($pdo);
$test->same($service->sale($contextA, $saleOperation, $sale), $invoice, 'retry preserves original price/result after catalog edit');
$test->same(snapshot($pdo), $before, 'sale retry after price change has no new effects');
$test->check($reconcile->inspect($contextA)['ok'], 'sale journal and projections reconcile');

// DB-level constraints reject foreign identities even if a caller omitted a filter.
$fk = static function (callable $attempt, string $label) use ($test): void {
    $error = $test->rejects($attempt, $label, PDOException::class);
    $test->same((int) ($error->errorInfo[1] ?? 0), 1452, $label.' is a foreign-key rejection');
};
$fk(fn()=> Sql::insert($pdo, 'products', ['tenant_id'=>$a['tenant'],'id'=>Uuid::create(),'name'=>'Foreign media fixture','base_kind'=>'piece','media_id'=>Uuid::create()]), 'unknown tenant-owned media cannot be linked');
$fk(fn()=> Sql::insert($pdo, 'purchases', ['tenant_id'=>$a['tenant'],'id'=>Uuid::create(),'supplier_id'=>$b['supplier'],'kind'=>'purchase','payment_method'=>'cash','total_irr'=>'1','created_by'=>$a['user']]), 'purchase supplier composite FK blocks tenant B');
$firstLot = Sql::one($pdo, 'SELECT id FROM inventory_lots WHERE tenant_id=? AND product_id=? ORDER BY id LIMIT 1', [$a['tenant'],$p])['id'];
$fk(fn()=> Sql::insert($pdo, 'sale_lot_allocations', ['tenant_id'=>$a['tenant'],'id'=>Uuid::create(),'sale_id'=>$invoice['sale_id'],'product_id'=>$otherA,'lot_id'=>$firstLot,'allocation_order'=>'100','quantity_base'=>'1','cost_irr'=>'1']), 'sale allocation cannot relabel a lot as another product');
$foreignLot = Sql::one($pdo, 'SELECT id FROM inventory_lots WHERE tenant_id=? LIMIT 1', [$b['tenant']])['id'];
$fk(fn()=> Sql::insert($pdo, 'sale_lot_allocations', ['tenant_id'=>$a['tenant'],'id'=>Uuid::create(),'sale_id'=>$invoice['sale_id'],'product_id'=>$p,'lot_id'=>$foreignLot,'allocation_order'=>'101','quantity_base'=>'1','cost_irr'=>'1']), 'sale allocation cannot use another tenant lot');
$pdo->beginTransaction();
try {
    $customer2 = Uuid::create();
    $payment2 = Uuid::create();
    Sql::insert($pdo, 'customers', ['tenant_id'=>$a['tenant'],'id'=>$customer2,'name'=>'Other synthetic customer']);
    Sql::insert($pdo, 'payments', ['tenant_id'=>$a['tenant'],'id'=>$payment2,'customer_id'=>$customer2,'amount_irr'=>'1','method'=>'cash','created_by'=>$a['user']]);
    $fk(fn()=> Sql::insert($pdo, 'invoice_payment_allocations', ['tenant_id'=>$a['tenant'],'id'=>Uuid::create(),'payment_id'=>$payment2,'invoice_id'=>$invoice['id'],'customer_id'=>$customer2,'amount_irr'=>'1']), 'receipt and invoice must belong to the same customer');
    $device = Uuid::create();
    Sql::insert($pdo, 'devices', ['tenant_id'=>$a['tenant'],'id'=>$device,'user_id'=>$a['user'],'name'=>'Synthetic device']);
    $fk(fn()=> Sql::insert($pdo, 'sessions', ['tenant_id'=>$a['tenant'],'id'=>Uuid::create(),'user_id'=>$fixtures['reader'],'device_id'=>$device,'token_digest'=>random_bytes(32),'csrf_digest'=>random_bytes(32),'expires_at'=>'2099-01-01 00:00:00']), 'session device and authenticated user must match');
} finally { $pdo->rollBack(); }

// Current rights are checked even with a previously constructed context or saved result.
foreach (['expired','paused'] as $state) {
    if ($state === 'expired') {
        Sql::run($pdo, "UPDATE subscriptions SET ends_at='2001-01-01 00:00:00' WHERE tenant_id=? AND id=?", [$a['tenant'],$a['subscription']]);
    } else {
        Sql::run($pdo, "UPDATE tenant_cloud_state SET state='paused' WHERE tenant_id=?", [$a['tenant']]);
    }
    try {
        $before = snapshot($pdo);
        $test->rejects(fn()=> $service->purchase($contextA, Uuid::create(), $purchase), $state.' account rejects new business writes', Problem::class, $state === 'expired' ? 'ENTITLEMENT_REQUIRED' : 'CLOUD_PAUSED');
        $test->same($service->purchase($contextA, $operation, $purchase), $result, $state.' account can read its already-completed operation result');
        $test->check(count($repo->exportPage($contextA)['items']) > 0, $state.' account retains internal read/export');
        $test->same(snapshot($pdo), $before, $state.' replay never resumes business writes');
    } finally {
        Sql::run($pdo, "UPDATE subscriptions SET ends_at='2099-01-01 00:00:00' WHERE tenant_id=? AND id=?", [$a['tenant'],$a['subscription']]);
        Sql::run($pdo, "UPDATE tenant_cloud_state SET state='active' WHERE tenant_id=?", [$a['tenant']]);
    }
}
Sql::run($pdo, "UPDATE memberships SET status='revoked',revoked_at=UTC_TIMESTAMP(6) WHERE tenant_id=? AND user_id=?", [$a['tenant'],$a['user']]);
try {
    $before = snapshot($pdo);
    $test->rejects(fn()=> $repo->get($contextA, $p), 'revoked membership blocks cached context reads', Problem::class, 'MEMBERSHIP_REQUIRED');
    $test->rejects(fn()=> $service->purchase($contextA, $operation, $purchase), 'revoked membership cannot replay a prior operation', Problem::class, 'MEMBERSHIP_REQUIRED');
    $test->same(snapshot($pdo), $before, 'revoked actor has no write effects');
} finally {
    Sql::run($pdo, "UPDATE memberships SET status='active',revoked_at=NULL WHERE tenant_id=? AND user_id=?", [$a['tenant'],$a['user']]);
}

// Exact zero-sale-price compatibility and rejected floating point input.
$free = product($pdo, $a['tenant'], 'Zero-priced synthetic item', '0');
$service->purchase($contextA, Uuid::create(), purchaseCommand($a, $free, '1'));
$test->same(Sql::one($pdo, 'SELECT sale_price_irr FROM products WHERE tenant_id=? AND id=?', [$a['tenant'],$free])['sale_price_irr'], '0', 'purchase preserves a manually set zero sale price when replacement is nonzero');
$freeInvoice = $service->sale($contextA, Uuid::create(), saleCommand($a, $free));
$test->same($freeInvoice['total_irr'], '0', 'zero-price sale is preserved from D04');
$test->same(countRows($pdo, 'payments', $a['tenant']), '1', 'zero initial payment creates no receipt');
$floatCommand = purchaseCommand($a, $p, '1');
$floatCommand['lines'][0]['unit_price_irr'] = 1.5;
$test->rejects(fn()=> $service->purchase($contextA, Uuid::create(), $floatCommand), 'floating point command money is rejected before transaction', Problem::class, 'INVALID_INPUT');

// D06: independent allocation rounding is intentionally not residual absorption.
$thirds = product($pdo, $a['tenant'], 'Three-for-100 synthetic lot');
Sql::insert($pdo, 'product_units', ['tenant_id'=>$a['tenant'],'id'=>Uuid::create(),'product_id'=>$thirds,'unit_code'=>'pack','unit_label'=>'بسته سه عددی','factor_base'=>'3']);
$thirdPurchase = purchaseCommand($a, $thirds, '1');
$thirdPurchase['lines'][0]['unit_code'] = 'pack';
$thirdPurchase['lines'][0]['unit_price_irr'] = '100';
$service->purchase($contextA, Uuid::create(), $thirdPurchase);
$thirdCosts = [];
for ($i=0; $i<3; $i++) {
    $thirdCosts[] = $service->sale($contextA, Uuid::create(), saleCommand($a, $thirds))['historical_cost_irr'];
}
$test->same($thirdCosts, ['33','33','33'], 'D06 historical cost retains independent 100/3 rounding');
$test->check($reconcile->inspect($contextA)['ok'], 'D06 quantity journal reconciles despite documented one-rial cost residual');

// FEFO uses server UTC converted to Tehran. Fix fixture dates relative to that one day.
$serverUtc = $pdo->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
$today = (new DateTimeImmutable($serverUtc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Tehran'))->format('Y-m-d');
$yesterday = (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');
$tomorrow = (new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
$fefoProduct = product($pdo, $a['tenant'], 'FEFO synthetic item');
$expiryPurchases = [];
foreach ([$yesterday,$today,$tomorrow,null] as $expiry) {
    $r = $service->purchase($contextA, Uuid::create(), purchaseCommand($a, $fefoProduct, '1', $expiry));
    $expiryPurchases[] = Sql::one($pdo, 'SELECT l.id,l.expires_on FROM inventory_lots l JOIN purchase_lines p ON p.tenant_id=l.tenant_id AND p.id=l.purchase_line_id WHERE p.tenant_id=? AND p.purchase_id=?', [$a['tenant'],$r['id']]);
}
$fefoSale = $service->sale($contextA, Uuid::create(), saleCommand($a, $fefoProduct, '2'));
$chosen = Sql::run($pdo, 'SELECT lot_id FROM sale_lot_allocations WHERE tenant_id=? AND sale_id=? ORDER BY allocation_order', [$a['tenant'],$fefoSale['sale_id']])->fetchAll(PDO::FETCH_COLUMN);
$test->same($chosen, [$expiryPurchases[1]['id'],$expiryPurchases[2]['id']], 'today then dated future lots are consumed before undated');
$test->same(Sql::one($pdo, 'SELECT remaining_base FROM inventory_lots WHERE tenant_id=? AND id=?', [$a['tenant'],$expiryPurchases[0]['id']])['remaining_base'], '1', 'expired stock remains on hand but is never sold');
$before = snapshot($pdo);
$test->rejects(fn()=> $service->sale($contextA, Uuid::create(), saleCommand($a, $fefoProduct, '2')), 'expired inventory cannot satisfy shortage', Problem::class, 'INSUFFICIENT_STOCK');
$test->same(snapshot($pdo), $before, 'insufficient eligible stock rolls back complete operation');
$service->sale($contextA, Uuid::create(), saleCommand($a, $fefoProduct, '1'));
$test->same(Sql::one($pdo, 'SELECT remaining_base FROM inventory_lots WHERE tenant_id=? AND id=?', [$a['tenant'],$expiryPurchases[3]['id']])['remaining_base'], '0', 'undated lot is used after dated lots');

// Detection is read-only. The write path independently refuses a mismatched projection.
Sql::run($pdo, 'UPDATE inventory_balances SET on_hand_base=on_hand_base+1 WHERE tenant_id=? AND product_id=?', [$a['tenant'],$p]);
try {
    $before = snapshot($pdo);
    $inspection = $reconcile->inspect($contextA);
    $test->check(!$inspection['ok'] && count($inspection['product_mismatches']) === 1, 'read-only reconciliation detects projection drift');
    $test->same(snapshot($pdo), $before, 'reconciliation does not silently repair drift');
    $test->rejects(fn()=> $service->purchase($contextA, Uuid::create(), purchaseCommand($a, $p, '1')), 'write path blocks projection mismatch', Problem::class, 'INVENTORY_MISMATCH');
    $test->same(snapshot($pdo), $before, 'blocked inconsistent write preserves evidence');
} finally {
    Sql::run($pdo, 'UPDATE inventory_balances SET on_hand_base=on_hand_base-1 WHERE tenant_id=? AND product_id=?', [$a['tenant'],$p]);
}
$missingBalance = Sql::one($pdo, 'SELECT * FROM inventory_balances WHERE tenant_id=? AND product_id=?', [$a['tenant'],$p]);
Sql::run($pdo, 'DELETE FROM inventory_balances WHERE tenant_id=? AND product_id=?', [$a['tenant'],$p]);
try {
    $before = snapshot($pdo);
    $inspection = $reconcile->inspect($contextA);
    $test->check(!$inspection['ok'] && count($inspection['product_mismatches']) === 1, 'missing balance row with positive lot stock is reported');
    $test->rejects(fn()=> $service->purchase($contextA, Uuid::create(), purchaseCommand($a, $p, '1')), 'missing positive-stock projection blocks new writes', Problem::class, 'INVENTORY_MISMATCH');
    $test->same(snapshot($pdo), $before, 'missing balance row is not silently recreated from zero');
} finally {
    Sql::insert($pdo, 'inventory_balances', $missingBalance);
}
$driftLot = Sql::one($pdo, 'SELECT id FROM inventory_lots WHERE tenant_id=? AND product_id=? AND remaining_base>0 ORDER BY id LIMIT 1', [$a['tenant'],$p])['id'];
Sql::run($pdo, 'UPDATE inventory_lots SET remaining_base=remaining_base-1 WHERE tenant_id=? AND id=?', [$a['tenant'],$driftLot]);
try {
    $before = snapshot($pdo);
    $inspection = $reconcile->inspect($contextA);
    $test->check(!$inspection['ok'] && count($inspection['lot_mismatches']) === 1, 'journal source detects a corrupted lot projection');
    $test->rejects(fn()=> $service->sale($contextA, Uuid::create(), saleCommand($a, $p)), 'sale checks lot projection against immutable journal', Problem::class, 'INVENTORY_MISMATCH');
    $test->same(snapshot($pdo), $before, 'lot mismatch is preserved for investigation without implicit repair');
} finally {
    Sql::run($pdo, 'UPDATE inventory_lots SET remaining_base=remaining_base+1 WHERE tenant_id=? AND id=?', [$a['tenant'],$driftLot]);
}
Sql::run($pdo, 'UPDATE inventory_balances SET writes_frozen=1 WHERE tenant_id=? AND product_id=?', [$a['tenant'],$p]);
try {
    $test->rejects(fn()=> $service->sale($contextA, Uuid::create(), saleCommand($a, $p)), 'explicit inventory freeze blocks sale', Problem::class, 'INVENTORY_FROZEN');
} finally {
    Sql::run($pdo, 'UPDATE inventory_balances SET writes_frozen=0 WHERE tenant_id=? AND product_id=?', [$a['tenant'],$p]);
}

// Two actual independent PHP/PDO processes compete for the last item.
$racer = product($pdo, $a['tenant'], 'Concurrent last-item fixture');
$service->purchase($contextA, Uuid::create(), purchaseCommand($a, $racer, '1'));
$baseJob = ['tenant'=>$a['tenant'],'user'=>$a['user'],'method'=>'sale','command'=>saleCommand($a, $racer)];
$race = concurrent([$baseJob+['operation'=>Uuid::create()],$baseJob+['operation'=>Uuid::create()]]);
$test->check($race[0]['connection_id'] !== $race[1]['connection_id'], 'oversell workers use independent MySQL connections');
$test->check(max(array_column($race, 'started')) < min(array_column($race, 'finished')), 'oversell worker operation intervals overlap');
$test->same(count(array_filter($race, static fn(array $r): bool=>$r['ok'])), 1, 'exactly one concurrent last-item sale succeeds');
$loser = array_values(array_filter($race, static fn(array $r): bool=>!$r['ok']))[0];
$test->same($loser['error_code'], 'INSUFFICIENT_STOCK', 'loser observes committed stock shortage');
$test->same(Sql::one($pdo, 'SELECT on_hand_base FROM inventory_balances WHERE tenant_id=? AND product_id=?', [$a['tenant'],$racer])['on_hand_base'], '0', 'concurrent sale cannot oversell');

$duplicateProduct = product($pdo, $a['tenant'], 'Concurrent duplicate fixture');
$service->purchase($contextA, Uuid::create(), purchaseCommand($a, $duplicateProduct, '2'));
$duplicateOperation = Uuid::create();
$duplicateJob = ['tenant'=>$a['tenant'],'user'=>$a['user'],'method'=>'sale','command'=>saleCommand($a, $duplicateProduct),'operation'=>$duplicateOperation];
$invoiceCount = (int) countRows($pdo, 'invoices', $a['tenant']);
$beforeSequence = (int) Sql::one($pdo, 'SELECT last_seq FROM tenant_change_counters WHERE tenant_id=?', [$a['tenant']])['last_seq'];
$duplicates = concurrent([$duplicateJob,$duplicateJob]);
$test->check($duplicates[0]['connection_id'] !== $duplicates[1]['connection_id'], 'duplicate workers use independent MySQL connections');
$test->check(max(array_column($duplicates, 'started')) < min(array_column($duplicates, 'finished')), 'duplicate worker operation intervals overlap');
$test->check($duplicates[0]['ok'] && $duplicates[1]['ok'], 'both concurrent duplicate callers receive success');
$test->same($duplicates[0]['result'], $duplicates[1]['result'], 'concurrent duplicate operation returns one persisted result');
$test->same((int) countRows($pdo, 'invoices', $a['tenant']), $invoiceCount+1, 'concurrent duplicate creates exactly one invoice');
$test->same((int) Sql::one($pdo, 'SELECT last_seq FROM tenant_change_counters WHERE tenant_id=?', [$a['tenant']])['last_seq'], $beforeSequence+1, 'concurrent duplicate advances change sequence once');
$test->same(Sql::one($pdo, 'SELECT on_hand_base FROM inventory_balances WHERE tenant_id=? AND product_id=?', [$a['tenant'],$duplicateProduct])['on_hand_base'], '1', 'concurrent duplicate consumes stock once');
$test->check($reconcile->inspect($contextA)['ok'], 'all tenant A movements reconcile after concurrency');
$test->check($reconcile->inspect($contextB)['ok'], 'tenant B remains independently consistent');

// Every successful command couples exactly one operation result, audit, and change.
foreach ([$a,$b] as $tenant) {
    $count = countRows($pdo, 'idempotency_keys', $tenant['tenant']);
    $test->same(countRows($pdo, 'audit_events', $tenant['tenant']), $count, 'audit count equals successful commands for '.$tenant['tenant']);
    $test->same(countRows($pdo, 'change_log', $tenant['tenant']), $count, 'change count equals successful commands for '.$tenant['tenant']);
}
echo json_encode(['suite'=>'mysql-integration','checks'=>$test->checks,'failures'=>0,'php'=>PHP_VERSION,'mysql'=>$pdo->query('SELECT VERSION()')->fetchColumn(),'concurrency_processes'=>2,'assertions'=>$test->labels], JSON_THROW_ON_ERROR).PHP_EOL;
