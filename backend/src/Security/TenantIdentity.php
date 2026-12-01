<?php
declare(strict_types=1);

namespace Anbar\Security;

use Anbar\Database\Sql;
use Anbar\Http\Problem;
use PDO;

final class TenantIdentity
{
    public function __construct(private PDO $pdo, private IdentitySessions $sessions) {}

    public function create(string $token, string $csrf, string $name, string $operation): array
    {
        return $this->sessions->write($token, $csrf, 'create-tenant', function (array $session) use ($name, $operation): array {
            $user = $session['user_id'];
            $digest = hash('sha256', $name, true);
            $previous = Sql::one($this->pdo, 'SELECT c.tenant_id,c.payload_digest,t.name FROM identity_tenant_creations c
                JOIN tenants t ON t.id=c.tenant_id WHERE c.user_id=? AND c.operation_id=?', [$user,$operation]);
            if ($previous !== null) {
                if (!hash_equals($previous['payload_digest'], $digest)) {
                    throw new Problem('IDEMPOTENCY_MISMATCH', 409, 'Operation ID already used for a different request.');
                }
                $this->member($user, $previous['tenant_id']);
                return ['tenant_id'=>$previous['tenant_id'],'name'=>$previous['name'],'roles'=>['owner']];
            }
            $tenant = Uuid::create();
            $role = Uuid::create();
            Sql::insert($this->pdo, 'tenants', ['id'=>$tenant,'name'=>$name]);
            Sql::insert($this->pdo, 'memberships', ['tenant_id'=>$tenant,'user_id'=>$user]);
            Sql::insert($this->pdo, 'roles', ['tenant_id'=>$tenant,'id'=>$role,'name'=>'owner']);
            Sql::insert($this->pdo, 'membership_roles', ['tenant_id'=>$tenant,'user_id'=>$user,'role_id'=>$role]);
            foreach (['business.read'=>'Read business data', 'business.export'=>'Export business data', 'purchases.create'=>'Post purchases', 'sales.finalize'=>'Post sales'] as $code=>$description) {
                Sql::run($this->pdo, 'INSERT IGNORE INTO permissions(code,description) VALUES(?,?)', [$code,$description]);
                Sql::insert($this->pdo, 'role_permissions', ['tenant_id'=>$tenant,'role_id'=>$role,'permission_code'=>$code]);
            }
            Sql::insert($this->pdo, 'identity_tenant_creations', ['user_id'=>$user,'operation_id'=>$operation,'tenant_id'=>$tenant,'payload_digest'=>$digest]);
            SecurityEvents::add($this->pdo, 'tenant_created', $user, $tenant);
            return ['tenant_id'=>$tenant,'name'=>$name,'roles'=>['owner']];
        });
    }

    public function select(string $token, string $csrf, string $tenant, ?string $requestedDevice): array
    {
        return $this->sessions->write($token, $csrf, 'select-tenant', function (array $session) use ($tenant, $requestedDevice): array {
            $user = $session['user_id'];
            $this->member($user, $tenant);
            $device = $requestedDevice ?? ($tenant === $session['tenant_id'] ? $session['device_id'] : null);
            if ($device === null) {
                $device = Uuid::create();
                Sql::insert($this->pdo, 'devices', ['tenant_id'=>$tenant,'id'=>$device,'user_id'=>$user,'name'=>'Browser']);
            } else {
                $this->device($tenant, $user, $device, activeOnly: true);
            }
            $this->sessions->revoke($session);
            $new = $this->sessions->issue($user, $session['expires_at']);
            Sql::insert($this->pdo, 'sessions', ['tenant_id'=>$tenant,'id'=>$new['id'],'user_id'=>$user,'device_id'=>$device,
                'token_digest'=>IdentitySessions::digest($new['token']),'csrf_digest'=>IdentitySessions::digest(IdentitySessions::csrf($new['token'])),
                'expires_at'=>$session['expires_at']]);
            SecurityEvents::add($this->pdo, 'tenant_session_rotated', $user, $tenant);
            return ['token'=>$new['token'],'profile'=>$this->sessions->profile($user,$new['token'],$tenant)];
        });
    }

    public function listDevices(string $token, ?string $cursor, int $limit): array
    {
        $session = $this->sessions->read($token, 'device-list');
        $tenant = IdentitySessions::requireTenant($session);
        $params = [$tenant,$session['user_id']];
        $after = '';
        if ($cursor !== null) {
            $after = ' AND id>?';
            $params[] = $cursor;
        }
        $rows = Sql::run($this->pdo, 'SELECT id,name,trusted,created_at,revoked_at FROM devices WHERE tenant_id=? AND user_id=?'
            .$after.' ORDER BY id LIMIT '.($limit+1), $params)->fetchAll();
        $items = array_map(self::devicePayload(...), array_slice($rows, 0, $limit));
        return ['items'=>$items,'next_cursor'=>count($rows)>$limit ? $items[array_key_last($items)]['id'] : null];
    }

    public function addDevice(string $token, string $csrf, string $name, bool $trusted): array
    {
        return $this->sessions->write($token, $csrf, 'device-create', function (array $session) use ($name, $trusted): array {
            $tenant = IdentitySessions::requireTenant($session);
            $user = $session['user_id'];
            $id = Uuid::create();
            Sql::insert($this->pdo, 'devices', ['tenant_id'=>$tenant,'id'=>$id,'user_id'=>$user,'name'=>$name,'trusted'=>(int) $trusted]);
            SecurityEvents::add($this->pdo, 'device_registered', $user, $tenant, $id);
            return self::devicePayload($this->device($tenant,$user,$id));
        });
    }

    public function revokeDevice(string $token, string $csrf, string $id): array
    {
        return $this->sessions->write($token, $csrf, 'device-revoke', function (array $session) use ($id): array {
            $tenant = IdentitySessions::requireTenant($session);
            $user = $session['user_id'];
            $row = $this->device($tenant, $user, $id);
            if ($row['revoked_at'] === null) {
                Sql::run($this->pdo, 'UPDATE devices SET revoked_at=UTC_TIMESTAMP(6),version=version+1 WHERE tenant_id=? AND id=? AND user_id=?', [$tenant,$id,$user]);
                Sql::run($this->pdo, 'UPDATE sessions SET revoked_at=UTC_TIMESTAMP(6) WHERE tenant_id=? AND device_id=? AND user_id=? AND revoked_at IS NULL', [$tenant,$id,$user]);
                Sql::run($this->pdo, 'UPDATE identity_sessions i JOIN sessions s ON s.token_digest=i.token_digest AND s.user_id=i.user_id
                    SET i.revoked_at=s.revoked_at WHERE s.tenant_id=? AND s.device_id=? AND i.user_id=? AND i.revoked_at IS NULL', [$tenant,$id,$user]);
                SecurityEvents::add($this->pdo, 'device_revoked', $user, $tenant, $id);
                $row = $this->device($tenant, $user, $id);
            }
            return ['receipt'=>['id'=>$id,'revoked_at'=>IdentitySessions::iso($row['revoked_at'])],'current'=>$session['device_id']===$id];
        });
    }

    public function subscription(string $token): array
    {
        $session = $this->sessions->read($token, 'subscription-read');
        return $this->sessions->entitlement(IdentitySessions::requireTenant($session));
    }

    public function listMembers(string $token, ?string $cursor, int $limit): array
    {
        $session = $this->sessions->read($token, 'members-list');
        $tenant = IdentitySessions::requireTenant($session);
        $this->owner($tenant, $session['user_id']);
        $params = [$tenant];
        $after = '';
        if ($cursor !== null) {
            $after = ' AND user_id>?';
            $params[] = $cursor;
        }
        $rows = Sql::run($this->pdo, 'WITH page AS (SELECT tenant_id,user_id,status FROM memberships WHERE tenant_id=?'
            .$after.' ORDER BY user_id LIMIT '.($limit+1).')
            SELECT p.user_id,p.status,r.name AS role_name FROM page p LEFT JOIN membership_roles mr ON mr.tenant_id=p.tenant_id AND mr.user_id=p.user_id
            LEFT JOIN roles r ON r.tenant_id=mr.tenant_id AND r.id=mr.role_id ORDER BY p.user_id,r.name', $params);
        $members = [];
        foreach ($rows as $row) {
            $id = $row['user_id'];
            $members[$id] ??= ['user_id'=>$id,'status'=>$row['status'],'roles'=>[]];
            if ($row['role_name'] !== null) {
                $members[$id]['roles'][] = $row['role_name'];
            }
        }
        $items = array_slice(array_values($members),0,$limit);
        return ['items'=>$items,'next_cursor'=>count($members)>$limit ? $items[array_key_last($items)]['user_id'] : null];
    }

    public function revokeMember(string $token, string $csrf, string $target): void
    {
        $this->sessions->write($token,$csrf,'revoke-member',function (array $session) use ($target): void {
            $tenant = IdentitySessions::requireTenant($session);
            $this->owner($tenant,$session['user_id']);
            $member = Sql::one($this->pdo,'SELECT user_id,status FROM memberships WHERE tenant_id=? AND user_id=? FOR UPDATE',[$tenant,$target]);
            if ($member === null) {
                throw new Problem('NOT_FOUND',404,'Membership not found.');
            }
            if ($this->hasOwnerRole($tenant,$target)) {
                throw new Problem('FORBIDDEN',403,'Owner membership cannot be revoked here.');
            }
            if ($member['status']==='revoked') {
                return;
            }
            Sql::run($this->pdo,"UPDATE memberships SET status='revoked',revoked_at=UTC_TIMESTAMP(6),version=version+1 WHERE tenant_id=? AND user_id=?",[$tenant,$target]);
            Sql::run($this->pdo,'UPDATE sessions SET revoked_at=UTC_TIMESTAMP(6) WHERE tenant_id=? AND user_id=? AND revoked_at IS NULL', [$tenant,$target]);
            Sql::run($this->pdo,'UPDATE identity_sessions i JOIN sessions s ON s.token_digest=i.token_digest AND s.user_id=i.user_id
                SET i.revoked_at=s.revoked_at WHERE s.tenant_id=? AND i.user_id=? AND i.revoked_at IS NULL', [$tenant,$target]);
            SecurityEvents::add($this->pdo,'membership_revoked',$session['user_id'],$tenant,$target);
        });
    }

    private function owner(string $tenant, string $user): void
    {
        $this->member($user,$tenant);
        if (!$this->hasOwnerRole($tenant,$user)) {
            throw new Problem('FORBIDDEN',403,'Owner membership is required.');
        }
    }

    private function hasOwnerRole(string $tenant, string $user): bool
    {
        return Sql::one($this->pdo,"SELECT r.id FROM membership_roles m JOIN roles r ON r.tenant_id=m.tenant_id AND r.id=m.role_id
            WHERE m.tenant_id=? AND m.user_id=? AND r.name='owner' LIMIT 1 FOR SHARE",[$tenant,$user])!==null;
    }

    private function member(string $user, string $tenant): void
    {
        if (Sql::one($this->pdo, "SELECT m.user_id FROM memberships m JOIN membership_roles r ON r.tenant_id=m.tenant_id AND r.user_id=m.user_id
            WHERE m.tenant_id=? AND m.user_id=? AND m.status='active' AND m.revoked_at IS NULL LIMIT 1 FOR SHARE", [$tenant,$user]) === null) {
            throw new Problem('FORBIDDEN', 403, 'An active tenant membership is required.');
        }
    }

    private function device(string $tenant, string $user, string $id, bool $activeOnly = false): array
    {
        return Sql::one($this->pdo, 'SELECT id,name,trusted,created_at,revoked_at FROM devices WHERE tenant_id=? AND user_id=? AND id=?'
            .($activeOnly ? ' AND revoked_at IS NULL' : '').' FOR SHARE', [$tenant,$user,$id])
            ?? throw new Problem('NOT_FOUND', 404, 'Device not found.');
    }

    private static function devicePayload(array $row): array
    {
        return ['id'=>$row['id'],'label'=>$row['name'],'trusted_cache'=>$row['trusted']==='1','sync_enabled'=>false,
            'status'=>$row['revoked_at']===null ? 'active' : 'revoked','created_at'=>IdentitySessions::iso($row['created_at'])];
    }
}
