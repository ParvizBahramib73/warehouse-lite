<?php
declare(strict_types=1);

namespace Anbar\Security;

use Anbar\Database\Sql;
use Anbar\Http\Problem;
use PDO;
use Throwable;

final class IdentitySessions
{
    private const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$cUlCVlUxZktxWFlhaThtNQ$Z6JIVJ3nXsetueAI6oKoh846ZmXpYw/ubyR1dSYnLwA';

    public function __construct(private PDO $pdo) {}

    public function login(string $email, string $password, string $clientIp, string $previousToken): array
    {
        $this->throttle('login-ip:'.$clientIp, 90, 900);
        $this->throttle('login:'.$clientIp.'|'.$email, 7, 900);
        $user = Sql::one($this->pdo, 'SELECT id, password_hash, email_verified_at, disabled_at FROM users WHERE email = ?', [$email]);
        $hash = $user['password_hash'] ?? self::DUMMY_HASH;
        $argon = password_get_info($hash)['algoName'] === 'argon2id';
        $passwordMatches = password_verify($password, $argon ? $hash : self::DUMMY_HASH);
        if (!$argon || !$passwordMatches || $user === null || $user['email_verified_at'] === null || $user['disabled_at'] !== null) {
            throw new Problem('UNAUTHENTICATED', 401, 'Sign-in failed.');
        }

        $id = Uuid::create();
        $token = bin2hex(random_bytes(32));
        $this->pdo->beginTransaction();
        try {
            if (self::validToken($previousToken)) {
                Sql::run($this->pdo, 'UPDATE identity_sessions SET revoked_at = UTC_TIMESTAMP(6) WHERE token_digest = ? AND revoked_at IS NULL', [self::digest($previousToken)]);
            }
            Sql::run($this->pdo, 'INSERT INTO identity_sessions (id,user_id,token_digest,expires_at) VALUES (?,?,?,UTC_TIMESTAMP(6) + INTERVAL 12 HOUR)', [$id, $user['id'], self::digest($token)]);
            Sql::insert($this->pdo, 'identity_session_activity', ['session_id' => $id]);
            $profile = $this->profile($user['id'], $token);
            $this->pdo->commit();
            return ['token' => $token, 'profile' => $profile];
        } catch (Throwable $failure) {
            $this->pdo->rollBack();
            throw $failure;
        }
    }

    public function me(string $token): array
    {
        $session = $this->active($token);
        $this->throttle('me:'.$session['user_id'], 120, 60);
        Sql::run($this->pdo, 'UPDATE identity_session_activity SET last_seen_at = UTC_TIMESTAMP(6) WHERE session_id = ?', [$session['id']]);
        return $this->profile($session['user_id'], $token);
    }

    public function logout(string $token, string $csrf): void
    {
        $session = $this->active($token);
        $this->throttle('logout:'.$session['user_id'], 30, 60);
        if (!hash_equals(self::csrf($token), $csrf)) {
            throw new Problem('CSRF_REJECTED', 403, 'The CSRF token is invalid.');
        }
        Sql::run($this->pdo, 'UPDATE identity_sessions SET revoked_at = UTC_TIMESTAMP(6) WHERE id = ? AND revoked_at IS NULL', [$session['id']]);
    }

    private function active(string $token): array
    {
        $row = self::validToken($token) ? Sql::one($this->pdo, '
            SELECT s.id, s.user_id FROM identity_sessions s
            JOIN identity_session_activity a ON a.session_id = s.id
            JOIN users u ON u.id = s.user_id
            WHERE s.token_digest = ? AND s.revoked_at IS NULL AND s.expires_at > UTC_TIMESTAMP(6)
              AND a.last_seen_at > UTC_TIMESTAMP(6) - INTERVAL 30 MINUTE
              AND u.email_verified_at IS NOT NULL AND u.disabled_at IS NULL', [self::digest($token)]) : null;
        if ($row === null) {
            throw new Problem('UNAUTHENTICATED', 401, 'An active identity session is required.');
        }
        return $row;
    }

    private function profile(string $userId, string $token): array
    {
        $memberships = [];
        $rows = Sql::run($this->pdo, '
            SELECT t.id, t.name, r.name AS role_name FROM memberships m
            JOIN tenants t ON t.id = m.tenant_id
            JOIN membership_roles mr ON mr.tenant_id = m.tenant_id AND mr.user_id = m.user_id
            JOIN roles r ON r.tenant_id = mr.tenant_id AND r.id = mr.role_id
            WHERE m.user_id = ? AND m.status = \'active\' AND m.revoked_at IS NULL
            ORDER BY t.id, r.name', [$userId]);
        foreach ($rows as $row) {
            if (!isset($memberships[$row['id']])) {
                $memberships[$row['id']] = ['tenant_id' => $row['id'], 'name' => $row['name'], 'roles' => []];
            }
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
        return ['user_id' => $userId, 'tenant_id' => null, 'memberships' => array_values($memberships),
            'entitlement' => null, 'cloud_status' => null, 'csrf_token' => self::csrf($token)];
    }

    private function throttle(string $key, int $limit, int $seconds): void
    {
        $subject = self::digest($key);
        $now = time();
        $boundary = $now - $seconds;
        $this->pdo->beginTransaction();
        try {
            Sql::run($this->pdo, 'INSERT INTO auth_rate_limits (subject_digest,window_start,attempts) VALUES (?,?,1)
                ON DUPLICATE KEY UPDATE attempts = IF(window_start <= ?,1,LEAST(attempts + 1,?)), window_start = IF(window_start <= ?,?,window_start)',
                [$subject, $now, $boundary, $limit + 1, $boundary, $now]);
            $attempts = Sql::run($this->pdo, 'SELECT attempts FROM auth_rate_limits WHERE subject_digest = ?', [$subject])->fetchColumn();
            $this->pdo->commit();
        } catch (Throwable $failure) {
            $this->pdo->rollBack();
            throw $failure;
        }
        if ((int) $attempts > $limit) {
            throw new Problem('RATE_LIMITED', 429, 'Too many requests. Try again later.', $seconds);
        }
    }

    private static function validToken(string $token): bool
    {
        return (bool) preg_match('/^[a-f0-9]{64}$/D', $token);
    }

    private static function csrf(string $token): string
    {
        return hash_hmac('sha256', 'anbar-identity-csrf-v1', $token);
    }

    private static function digest(string $input): string
    {
        return hash('sha256', $input, true);
    }
}
