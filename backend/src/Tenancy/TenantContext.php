<?php
declare(strict_types=1);
namespace Anbar\Tenancy;

use Anbar\Security\Uuid;
use PDO;

/** Internal service context. HTTP authentication/session resolution is NOT implemented. */
final readonly class TenantContext
{
    private function __construct(public string $tenantId, public string $userId) {}

    /** The caller must already have authenticated the global user; body IDs never authenticate. */
    public static function fromAuthenticatedUser(PDO $pdo, string $userId, string $selectedTenant): self
    {
        $context = new self(Uuid::check($selectedTenant), Uuid::check($userId));
        TenantPolicy::requirePermission($pdo, $context, 'business.read');
        return $context;
    }
}
