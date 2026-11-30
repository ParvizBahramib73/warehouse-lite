<?php
declare(strict_types=1);
namespace Anbar\Tenancy;

use Anbar\Database\Sql;
use Anbar\Http\Problem;
use PDO;

final class TenantPolicy
{
    public static function requirePermission(PDO $pdo, TenantContext $context, string $permission, bool $lock = false): void
    {
        $member = Sql::one($pdo,
            'SELECT m.status,u.email_verified_at,u.disabled_at FROM memberships m JOIN users u ON u.id=m.user_id WHERE m.tenant_id=? AND m.user_id=?'.($lock ? ' FOR SHARE' : ''),
            [$context->tenantId, $context->userId]);
        if (!$member || $member['status'] !== 'active' || $member['email_verified_at'] === null || $member['disabled_at'] !== null) {
            throw new Problem('MEMBERSHIP_REQUIRED', 403, 'An active verified membership is required.');
        }
        $allowed = Sql::one($pdo,
            'SELECT rp.permission_code FROM membership_roles mr JOIN role_permissions rp ON rp.tenant_id=mr.tenant_id AND rp.role_id=mr.role_id WHERE mr.tenant_id=? AND mr.user_id=? AND rp.permission_code=? LIMIT 1'.($lock ? ' FOR SHARE' : ''),
            [$context->tenantId, $context->userId, $permission]);
        if (!$allowed) {
            throw new Problem('PERMISSION_DENIED', 403, 'Permission is required.');
        }
    }

    public static function requireWrites(PDO $pdo, TenantContext $context, string $permission): void
    {
        self::requirePermission($pdo, $context, $permission, true);
        $cloud = Sql::one($pdo, 'SELECT state FROM tenant_cloud_state WHERE tenant_id=? FOR SHARE', [$context->tenantId]);
        if (!$cloud || $cloud['state'] !== 'active') {
            throw new Problem('CLOUD_PAUSED', 403, 'Cloud business writes are paused.');
        }
        $entitlement = Sql::one($pdo,
            "SELECT e.status,s.kind,s.ends_at,s.revoked_at,(s.starts_at<=UTC_TIMESTAMP(6)) AS started,(s.ends_at>UTC_TIMESTAMP(6)) AS current_term FROM tenant_entitlement e JOIN subscriptions s ON s.tenant_id=e.tenant_id AND s.id=e.subscription_id WHERE e.tenant_id=? FOR SHARE",
            [$context->tenantId]);
        if (!$entitlement || $entitlement['status'] !== 'active' || $entitlement['revoked_at'] !== null
            || $entitlement['started'] !== '1'
            || !($entitlement['current_term'] === '1' || ($entitlement['kind'] === 'gift' && $entitlement['ends_at'] === null))) {
            throw new Problem('ENTITLEMENT_REQUIRED', 403, 'An active server entitlement is required for new writes.');
        }
    }
}
