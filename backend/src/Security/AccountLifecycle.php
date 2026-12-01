<?php
declare(strict_types=1);

namespace Anbar\Security;

use Anbar\Database\Sql;
use Anbar\Http\Problem;
use Anbar\Mail\IdentityMail;
use PDO;

final class AccountLifecycle
{
    private RateLimiter $rate;

    public function __construct(private PDO $pdo, private IdentityMail $mail)
    {
        $this->rate = new RateLimiter($pdo);
    }

    public function register(string $email, #[\SensitiveParameter] string $password, string $displayName, string $ip): void
    {
        if (!$this->allowMailRequest('verify', $email, $ip)) {
            return;
        }
        // Every syntactically valid attempt does the same password hashing work.
        $hash = self::passwordHash($password);
        IdentityTransaction::run($this->pdo, function () use ($email, $hash, $displayName): void {
            $user = $this->userByEmail($email);
            if ($user !== null && ($user['email_verified_at'] !== null || $user['disabled_at'] !== null)) {
                return;
            }
            $id = $user['id'] ?? Uuid::create();
            if ($user === null) {
                Sql::insert($this->pdo, 'users', ['id'=>$id, 'email'=>$email, 'password_hash'=>'!pending-verification']);
            }
            $this->issue($id, $email, 'verify', $hash, $displayName);
            SecurityEvents::add($this->pdo, 'verification_requested', $id);
        });
    }

    public function resend(string $email, string $ip): void
    {
        if (!$this->allowMailRequest('verify', $email, $ip)) {
            return;
        }
        IdentityTransaction::run($this->pdo, function () use ($email): void {
            $user = $this->userByEmail($email);
            if ($user === null || $user['email_verified_at'] !== null || $user['disabled_at'] !== null) {
                return;
            }
            // Reissue the most recent registration intent without changing earlier codes.
            $intent = Sql::one($this->pdo, "SELECT credential_hash, display_name FROM identity_challenges
                WHERE user_id=? AND purpose='verify' AND consumed_at IS NULL ORDER BY created_at DESC, token_digest LIMIT 1", [$user['id']]);
            if ($intent !== null) {
                $this->issue($user['id'], $email, 'verify', $intent['credential_hash'], $intent['display_name']);
                SecurityEvents::add($this->pdo, 'verification_resent', $user['id']);
            }
        });
    }

    public function recover(string $email, string $ip): void
    {
        if (!$this->allowMailRequest('reset', $email, $ip)) {
            return;
        }
        IdentityTransaction::run($this->pdo, function () use ($email): void {
            $user = $this->userByEmail($email);
            if ($user !== null && $user['email_verified_at'] !== null && $user['disabled_at'] === null) {
                $this->issue($user['id'], $email, 'reset');
                SecurityEvents::add($this->pdo, 'recovery_requested', $user['id']);
            }
        });
    }

    public function verify(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $password, string $ip): void
    {
        $this->consume($token, 'verify', $ip, function (array $user, array $challenge) use ($password): void {
            if ($user['email_verified_at'] !== null || !password_verify($password, $challenge['credential_hash'])) {
                throw self::invalidProof();
            }
            Sql::run($this->pdo, 'UPDATE users SET email_verified_at=UTC_TIMESTAMP(6),password_hash=?,version=version+1 WHERE id=?', [$challenge['credential_hash'], $user['id']]);
            Sql::insert($this->pdo, 'identity_profiles', ['user_id'=>$user['id'], 'display_name'=>$challenge['display_name']]);
            SecurityEvents::add($this->pdo, 'email_verified', $user['id']);
        });
    }

    public function reset(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $newPassword, string $ip): void
    {
        $this->consume($token, 'reset', $ip, function (array $user) use ($newPassword): void {
            if ($user['email_verified_at'] === null) {
                throw self::invalidProof();
            }
            Sql::run($this->pdo, 'UPDATE users SET password_hash=?,version=version+1 WHERE id=?', [self::passwordHash($newPassword), $user['id']]);
            foreach (['identity_sessions', 'sessions'] as $table) {
                Sql::run($this->pdo, "UPDATE $table SET revoked_at=UTC_TIMESTAMP(6) WHERE user_id=? AND revoked_at IS NULL", [$user['id']]);
            }
            $this->mail->enqueue($user['email'], 'password_changed');
            SecurityEvents::add($this->pdo, 'password_reset_and_sessions_revoked', $user['id']);
        });
    }

    public static function passwordHash(#[\SensitiveParameter] string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID);
    }

    private function consume(#[\SensitiveParameter] string $token, string $purpose, string $ip, callable $accept): void
    {
        $digest = hash('sha256', $token, true);
        $this->rate->enforce('proof-ip:'.$ip, 30, 900);
        $this->rate->enforce('proof:'.$purpose.'|'.$digest, 5, 900);
        $row = Sql::one($this->pdo, 'SELECT user_id FROM identity_challenges WHERE token_digest=? AND purpose=?', [$digest, $purpose]);
        if ($row === null) {
            throw self::invalidProof();
        }
        IdentityTransaction::run($this->pdo, function () use ($row, $digest, $purpose, $accept): void {
            $user = Sql::one($this->pdo, 'SELECT id,email,email_verified_at,disabled_at FROM users WHERE id=? FOR UPDATE', [$row['user_id']]);
            $challenge = Sql::one($this->pdo, 'SELECT credential_hash,display_name FROM identity_challenges
                WHERE token_digest=? AND purpose=? AND consumed_at IS NULL AND expires_at>UTC_TIMESTAMP(6) FOR UPDATE', [$digest, $purpose]);
            if ($user === null || $user['disabled_at'] !== null || $challenge === null) {
                throw self::invalidProof();
            }
            $accept($user, $challenge);
            Sql::run($this->pdo, 'UPDATE identity_challenges SET consumed_at=UTC_TIMESTAMP(6),credential_hash=NULL,display_name=NULL
                WHERE user_id=? AND purpose=? AND consumed_at IS NULL', [$user['id'], $purpose]);
        });
    }

    private function allowMailRequest(string $purpose, string $email, string $ip): bool
    {
        $this->rate->enforce('mail-ip:'.$ip, 30, 900);
        $this->rate->enforce('mail-pair:'.$purpose.'|'.$ip.'|'.$email, 5, 900);
        // Keep email-level quota responses identical for pending, known and unknown addresses.
        return $this->rate->allow('mail-recipient:'.$purpose.'|'.$email, 5, 900);
    }

    private function userByEmail(string $email): ?array
    {
        return Sql::one($this->pdo, 'SELECT id,email_verified_at,disabled_at FROM users WHERE email=? FOR UPDATE', [$email]);
    }

    private function issue(string $user, string $email, string $purpose, ?string $hash = null, ?string $name = null): void
    {
        $token = bin2hex(random_bytes(32));
        $minutes = $purpose === 'verify' ? 30 : 20;
        Sql::run($this->pdo, 'INSERT INTO identity_challenges(token_digest,user_id,purpose,credential_hash,display_name,expires_at)
            VALUES(?,?,?,?,?,UTC_TIMESTAMP(6)+INTERVAL '.$minutes.' MINUTE)', [hash('sha256', $token, true), $user, $purpose, $hash, $name]);
        $this->mail->enqueue($email, $purpose, $token);
    }

    private static function invalidProof(): Problem
    {
        return new Problem('DOMAIN_VALIDATION_FAILED', 422, 'Invalid or expired proof.');
    }
}
