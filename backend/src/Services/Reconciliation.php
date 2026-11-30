<?php
declare(strict_types=1);
namespace Anbar\Services;

use Anbar\Database\Sql;
use Anbar\Tenancy\TenantContext;
use Anbar\Tenancy\TenantPolicy;
use LogicException;
use PDO;
use Throwable;

final class Reconciliation
{
    public function __construct(private PDO $pdo) {}

    /** One consistent InnoDB snapshot. Detection only: never repairs historical records. */
    public function inspect(TenantContext $context): array
    {
        if ($this->pdo->inTransaction()) {
            throw new LogicException('Reconciliation must own its snapshot.');
        }
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->pdo->exec('SET TRANSACTION READ ONLY');
        $this->pdo->beginTransaction();
        try {
            TenantPolicy::requirePermission($this->pdo, $context, 'business.read');
            $watermark = Sql::run($this->pdo, 'SELECT last_seq FROM tenant_change_counters WHERE tenant_id=?', [$context->tenantId])->fetchColumn();
            $lots = Sql::run($this->pdo,
                'SELECT l.id,l.product_id,l.remaining_base,COALESCE(SUM(m.delta_base),0) AS journal_base FROM inventory_lots l LEFT JOIN inventory_movements m ON m.tenant_id=l.tenant_id AND m.lot_id=l.id WHERE l.tenant_id=? GROUP BY l.tenant_id,l.id,l.product_id,l.remaining_base HAVING l.remaining_base<>journal_base',
                [$context->tenantId])->fetchAll();
            $products = Sql::run($this->pdo,
                'SELECT p.id,COALESCE(b.on_hand_base,0) AS on_hand_base,COALESCE(SUM(l.remaining_base),0) AS lots_base FROM products p LEFT JOIN inventory_balances b ON b.tenant_id=p.tenant_id AND b.product_id=p.id LEFT JOIN inventory_lots l ON l.tenant_id=p.tenant_id AND l.product_id=p.id WHERE p.tenant_id=? GROUP BY p.tenant_id,p.id,b.on_hand_base HAVING COALESCE(b.on_hand_base,0)<>COALESCE(SUM(l.remaining_base),0)',
                [$context->tenantId])->fetchAll();
            $this->pdo->commit();
            return ['tenant_id'=>$context->tenantId, 'watermark'=>$watermark === false ? '0' : $watermark, 'ok'=>$lots === [] && $products === [], 'lot_mismatches'=>$lots, 'product_mismatches'=>$products];
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }
}
