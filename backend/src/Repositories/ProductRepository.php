<?php
declare(strict_types=1);
namespace Anbar\Repositories;

use Anbar\Database\Sql;
use Anbar\Http\Problem;
use Anbar\Security\Uuid;
use Anbar\Tenancy\TenantContext;
use Anbar\Tenancy\TenantPolicy;
use PDO;

final class ProductRepository
{
    public function __construct(private PDO $pdo) {}

    public function get(TenantContext $context, string $id): array
    {
        TenantPolicy::requirePermission($this->pdo, $context, 'business.read');
        return Sql::one($this->pdo, 'SELECT id,name,sku,base_kind,version FROM products WHERE tenant_id=? AND id=?', [$context->tenantId,Uuid::check($id)])
            ?? throw new Problem('NOT_FOUND', 404, 'Resource not found.');
    }

    /** Bounded keyset page; same tenant predicate is used for search and count. */
    public function page(TenantContext $context, string $search = '', ?string $after = null, int $limit = 100): array
    {
        TenantPolicy::requirePermission($this->pdo, $context, 'business.read');
        if ($limit < 1 || $limit > 100 || strlen($search) > 200) {
            throw new Problem('INVALID_INPUT', 422, 'Invalid page parameters.');
        }
        $needle = '%'.str_replace(['!','%','_'], ['!!','!%','!_'], $search).'%';
        $where = "tenant_id=? AND archived_at IS NULL AND name LIKE ? ESCAPE '!'";
        $params = [$context->tenantId,$needle];
        $count = Sql::run($this->pdo, 'SELECT COUNT(*) FROM products WHERE '.$where, $params)->fetchColumn();
        if ($after !== null) {
            $where .= ' AND id>?';
            $params[] = Uuid::check($after);
        }
        $rows = Sql::run($this->pdo, 'SELECT id,name,sku,base_kind,version FROM products WHERE '.$where.' ORDER BY id LIMIT '.$limit, $params)->fetchAll();
        return ['items'=>$rows,'count'=>(string) $count,'next_after'=>count($rows)===$limit ? $rows[array_key_last($rows)]['id'] : null];
    }

    /** Internal export page only; production export requires a separate reauthentication gate. */
    public function exportPage(TenantContext $context, ?string $after = null): array
    {
        TenantPolicy::requirePermission($this->pdo, $context, 'business.export');
        return $this->page($context, '', $after);
    }
}
