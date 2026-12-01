<?php
declare(strict_types=1);

namespace Anbar\Security;

use Anbar\Database\Sql;
use PDO;

final class SecurityEvents
{
    public static function add(PDO $pdo, string $event, ?string $user = null, ?string $tenant = null, ?string $resource = null): void
    {
        Sql::insert($pdo, 'identity_security_events', ['id' => Uuid::create(), 'user_id' => $user,
            'tenant_id' => $tenant, 'event_type' => $event, 'resource_id' => $resource]);
    }
}
