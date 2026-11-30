<?php
declare(strict_types=1);

namespace Anbar\Security;

use Anbar\Database\Sql;
use Anbar\Http\Problem;
use PDO;

final class IdentitySessions
{
    private const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$cUlCVlUxZktxWFlhaThtNQ$Z6JIVJ3nXsetueAI6oKoh846ZmXpYw/ubyR1dSYnLwA';
    private RateLimiter $rate;

    public function __construct(private PDO $pdo)
    {
        $this->rate = new RateLimiter($pdo);
    }

    public function login(string $email, #[\SensitiveParameter] string $password, string $clientIp, #[\SensitiveParameter] string $previousToken): array
    {
        $this->rate->enforce('login-ip:'.$clientIp, 90, 900);
        $this->rate->enforce('login:'.$clientIp.'|'.$email, 7, 900);
        $this->rate->enforce('login-identity:'.$email, 25, 900);
        $user = Sql::one($this->pdo, 'SELECT id,password_hash FROM users WHERE email=?', [$email]);
        $hash = $user['password_hash'] ?? self::DUMMY_HASH;
        $argon = password_get_info($hash)['algoName'] === 'argon2id';
        $matches = password_verify($password, $argon ? $hash : self::DUMMY_HASH);
        if (!$argon || !$matches || $user === null) {
            SecurityEvents::add($this->pdo, 'login_rejected');
            throw new Problem('UNAUTHENTICATED', 401, 'Sign-in failed.');
        }

        $result = IdentityTransaction::run($this->pdo, function () use ($user, $hash, $password, $previousToken): ?array {
            $locked = $this->lockUser($user['id']);
            if ($locked === null || !hash_equals($locked['password_hash'], $hash)) {
                SecurityEvents::add($this->pdo, 'login_rejected');
                return null;
            }
            if (password_needs_rehash($hash, PASSWORD_ARGON2ID)) {
                Sql::run($this->pdo, 'UPDATE users SET password_hash=? WHERE id=?', [AccountLifecycle::passwordHash($password), $user['id']]);
            }
            if (self::validToken($previousToken)) {
                $own = Sql::one($this->pdo, 'SELECT id,token_digest FROM identity_sessions WHERE user_id=? AND token_digest=?', [$user['id'], self::digest($previousToken)]);
                if ($own !== null) {
                    $this->revoke($own);
                }
            }
            $new = $this->issue($user['id']);
            SecurityEvents::add($this->pdo, 'login_succeeded', $user['id']);
            return ['token'=>$new['token'], 'profile'=>$this->profile($user['id'], $new['token'])];
        });
        return $result ?? throw new Problem('UNAUTHENTICATED', 401, 'Sign-in failed.');
    }

    public function me(#[\SensitiveParameter] string $token): array
    {
        $session = $this->read($token, 'me');
        return $this->profile($session['user_id'], $token, $session['tenant_id']);
    }

    public function logout(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $csrf): void
    {
        $this->write($token, $csrf, 'logout', function (array $session): void {
            $this->revoke($session);
            SecurityEvents::add($this->pdo, 'logout', $session['user_id'], $session['tenant_id'], $session['id']);
        });
    }

    public function list(#[\SensitiveParameter] string $token, ?string $cursor, int $limit): array
    {
        $session = $this->read($token, 'sessions-list');
        $params = [$session['user_id']];
        $after = '';
        if ($cursor !== null) {
            $after = ' AND i.id>?';
            $params[] = $cursor;
        }
        $rows = Sql::run($this->pdo, 'SELECT i.id,i.created_at,i.expires_at,a.last_seen_at,s.tenant_id
            FROM identity_sessions i JOIN identity_session_activity a ON a.session_id=i.id
            LEFT JOIN sessions s ON s.token_digest=i.token_digest AND s.user_id=i.user_id
            WHERE i.user_id=? AND i.revoked_at IS NULL AND i.expires_at>UTC_TIMESTAMP(6)
              AND a.last_seen_at>UTC_TIMESTAMP(6)-INTERVAL 30 MINUTE'.$after.' ORDER BY i.id LIMIT '.($limit+1), $params)->fetchAll();
        $more = count($rows) > $limit;
        $items = array_map(static fn (array $row): array => ['id'=>$row['id'], 'current'=>$row['id']===$session['id'],
            'tenant_id'=>$row['tenant_id'], 'created_at'=>self::iso($row['created_at']), 'expires_at'=>self::iso($row['expires_at']),
            'last_seen_at'=>self::iso($row['last_seen_at'])], array_slice($rows, 0, $limit));
        return ['items'=>$items,'next_cursor'=>$more ? $items[array_key_last($items)]['id'] : null];
    }

    public function revokeById(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $csrf, string $id): bool
    {
        return $this->write($token, $csrf, 'session-revoke', function (array $session) use ($id): bool {
            $target = Sql::one($this->pdo, 'SELECT id,token_digest FROM identity_sessions WHERE id=? AND user_id=? FOR UPDATE', [$id,$session['user_id']]);
            if ($target === null) {
                throw new Problem('NOT_FOUND', 404, 'Session not found.');
            }
            if ($this->revoke($target)) {
                SecurityEvents::add($this->pdo, 'session_revoked', $session['user_id'], resource: $id);
            }
            return $id === $session['id'];
        });
    }

    /** Serialize all identity writes, including password changes, on the same user row. */
    public function write(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $csrf, string $bucket, callable $work): mixed
    {
        $session = $this->active($token);
        $this->rate->enforce($bucket.':'.$session['user_id'], 30, 60);
        if (!hash_equals(self::csrf($token), $csrf)) {
            throw new Problem('CSRF_REJECTED', 403, 'The CSRF token is invalid.');
        }
        return IdentityTransaction::run($this->pdo, function () use ($session, $token, $work): mixed {
            if ($this->lockUser($session['user_id']) === null) {
                throw new Problem('UNAUTHENTICATED', 401, 'An active identity session is required.');
            }
            $current = $this->active($token, true);
            Sql::run($this->pdo, 'UPDATE identity_session_activity SET last_seen_at=UTC_TIMESTAMP(6) WHERE session_id=?', [$current['id']]);
            return $work($current);
        });
    }

    public function active(#[\SensitiveParameter] string $token, bool $lock = false): array
    {
        $row = self::validToken($token) ? Sql::one($this->pdo, 'SELECT i.id,i.user_id,i.expires_at,i.token_digest,
                s.tenant_id,s.device_id FROM identity_sessions i
            JOIN identity_session_activity a ON a.session_id=i.id JOIN users u ON u.id=i.user_id
            LEFT JOIN sessions s ON s.token_digest=i.token_digest AND s.user_id=i.user_id
            LEFT JOIN memberships m ON m.tenant_id=s.tenant_id AND m.user_id=s.user_id
            LEFT JOIN devices d ON d.tenant_id=s.tenant_id AND d.id=s.device_id AND d.user_id=s.user_id
            WHERE i.token_digest=? AND i.revoked_at IS NULL AND i.expires_at>UTC_TIMESTAMP(6)
              AND a.last_seen_at>UTC_TIMESTAMP(6)-INTERVAL 30 MINUTE AND u.email_verified_at IS NOT NULL AND u.disabled_at IS NULL
              AND (s.id IS NULL OR (s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP(6)
                AND m.status="active" AND m.revoked_at IS NULL AND d.id IS NOT NULL AND d.revoked_at IS NULL))'.($lock ? ' FOR SHARE' : ''), [self::digest($token)]) : null;
        return $row ?? throw new Problem('UNAUTHENTICATED', 401, 'An active identity session is required.');
    }

    public function read(#[\SensitiveParameter] string $token, string $bucket): array
    {
        $session = $this->active($token);
        $this->rate->enforce($bucket.':'.$session['user_id'], 120, 60);
        Sql::run($this->pdo, 'UPDATE identity_session_activity SET last_seen_at=UTC_TIMESTAMP(6) WHERE session_id=?', [$session['id']]);
        return $session;
    }

    public function issue(string $userId, ?string $expires = null): array
    {
        $token = bin2hex(random_bytes(32));
        $id = Uuid::create();
        Sql::run($this->pdo, 'INSERT INTO identity_sessions (id,user_id,token_digest,expires_at) VALUES (?,?,?,COALESCE(?,UTC_TIMESTAMP(6)+INTERVAL 12 HOUR))',
            [$id,$userId,self::digest($token),$expires]);
        Sql::insert($this->pdo, 'identity_session_activity', ['session_id'=>$id]);
        return ['token'=>$token,'id'=>$id];
    }

    public function revoke(array $session): bool
    {
        $changed = Sql::run($this->pdo, 'UPDATE identity_sessions SET revoked_at=UTC_TIMESTAMP(6) WHERE id=? AND revoked_at IS NULL', [$session['id']])->rowCount();
        Sql::run($this->pdo, 'UPDATE sessions SET revoked_at=UTC_TIMESTAMP(6) WHERE token_digest=? AND revoked_at IS NULL', [$session['token_digest']]);
        return $changed === 1;
    }

    public function profile(string $userId, #[\SensitiveParameter] string $token, ?string $tenant = null): array
    {
        $memberships = [];
        $rows = Sql::run($this->pdo, "SELECT t.id,t.name,r.name AS role_name FROM memberships m
            JOIN tenants t ON t.id=m.tenant_id
            JOIN membership_roles mr ON mr.tenant_id=m.tenant_id AND mr.user_id=m.user_id
            JOIN roles r ON r.tenant_id=mr.tenant_id AND r.id=mr.role_id
            WHERE m.user_id=? AND m.status='active' AND m.revoked_at IS NULL ORDER BY t.id,r.name LIMIT 1201", [$userId]);
        foreach ($rows as $row) {
            $memberships[$row['id']] ??= ['tenant_id'=>$row['id'],'name'=>$row['name'],'roles'=>[]];
            $memberships[$row['id']]['roles'][] = $row['role_name'];
        }
        foreach ($memberships as $membership) {
            if (mb_strlen($membership['name']) > 100 || count($membership['roles']) > 12
                || array_filter($membership['roles'], static fn (string $role): bool => mb_strlen($role) > 64)) {
                throw new Problem('UNAVAILABLE', 503, 'The identity profile is temporarily unavailable.');
            }
        }
        if (count($memberships) > 100) {
            throw new Problem('UNAVAILABLE', 503, 'The identity profile is temporarily unavailable.');
        }
        $cloud = $tenant === null ? null : Sql::one($this->pdo, 'SELECT state FROM tenant_cloud_state WHERE tenant_id=?', [$tenant]);
        return ['user_id'=>$userId,'tenant_id'=>$tenant,'memberships'=>array_values($memberships),
            'entitlement'=>$tenant === null ? null : $this->entitlement($tenant),
            'cloud_status'=>$tenant === null ? null : (($cloud['state'] ?? null) === 'active' ? 'active' : 'paused_read_only'),
            'csrf_token'=>self::csrf($token)];
    }

    public function entitlement(string $tenant): array
    {
        $row = Sql::one($this->pdo, "SELECT e.status,s.kind,s.ends_at,s.revoked_at,
            (s.starts_at<=UTC_TIMESTAMP(6) AND (s.ends_at>UTC_TIMESTAMP(6) OR (s.kind='gift' AND s.ends_at IS NULL))) AS active
            FROM tenant_entitlement e JOIN subscriptions s ON s.tenant_id=e.tenant_id AND s.id=e.subscription_id WHERE e.tenant_id=?", [$tenant]);
        $state = match (true) {
            $row === null => 'unassigned',
            $row['status'] === 'revoked' || $row['revoked_at'] !== null => 'revoked',
            $row['status'] === 'active' && $row['active'] === '1' => 'active',
            default => 'expired'
        };
        return ['plan'=>$row['kind'] ?? 'none','state'=>$state,
            'expires_at'=>isset($row['ends_at']) ? self::iso($row['ends_at']) : null,
            'writes_allowed'=>$state === 'active','server_at'=>gmdate('Y-m-d\TH:i:s\Z')];
    }

    public static function requireTenant(array $session): string
    {
        return $session['tenant_id'] ?? throw new Problem('FORBIDDEN', 403, 'Select an active tenant first.');
    }

    public static function iso(string $timestamp): string
    {
        return str_replace(' ', 'T', $timestamp).'Z';
    }

    public static function csrf(#[\SensitiveParameter] string $token): string
    {
        return hash_hmac('sha256', 'anbar-identity-csrf-v1', $token);
    }

    public static function digest(#[\SensitiveParameter] string $input): string
    {
        return hash('sha256', $input, true);
    }

    private static function validToken(#[\SensitiveParameter] string $token): bool
    {
        return (bool) preg_match('/^[a-f0-9]{64}$/D', $token);
    }

    private function lockUser(string $id): ?array
    {
        return Sql::one($this->pdo, 'SELECT password_hash FROM users WHERE id=? AND email_verified_at IS NOT NULL AND disabled_at IS NULL FOR UPDATE', [$id]);
    }
}
