<?php
declare(strict_types=1);

namespace Anbar\Mail;

use Anbar\Database\Sql;
use Anbar\Security\Uuid;
use PDO;
use RuntimeException;
use Throwable;

final class IdentityMail
{
    public function __construct(private PDO $pdo, #[\SensitiveParameter] private string $key)
    {
        if (!extension_loaded('sodium') || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('Identity mail encryption is unavailable.');
        }
    }

    public function enqueue(string $to, string $kind, #[\SensitiveParameter] ?string $token = null): void
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $message = json_encode([$to, $kind, $token], JSON_THROW_ON_ERROR);
        Sql::insert($this->pdo, 'identity_mail', ['id' => Uuid::create(),
            'challenge_digest' => $token === null ? null : hash('sha256', $token, true),
            'ciphertext' => $nonce.sodium_crypto_secretbox($message, $nonce, $this->key)]);
    }

    /** At-least-once transport. A retry sends the same one-time code. */
    public function dispatch(MailProvider $provider, int $limit = 20): array
    {
        $lock = 'anbar-mail-'.substr(hash('sha256', (string) $this->pdo->query('SELECT DATABASE()')->fetchColumn()), 0, 40);
        $stats = ['accepted_by_transport'=>0, 'expired'=>0, 'retried'=>0, 'abandoned'=>0];
        if ((int) Sql::run($this->pdo, 'SELECT GET_LOCK(?,0)', [$lock])->fetchColumn() !== 1) {
            return $stats;
        }
        try {
            $limit = max(1, min(50, $limit));
            $rows = Sql::run($this->pdo, 'SELECT m.id,m.ciphertext,m.attempts,
                (c.consumed_at IS NOT NULL OR c.expires_at <= UTC_TIMESTAMP(6)) AS obsolete
                FROM identity_mail m LEFT JOIN identity_challenges c ON c.token_digest=m.challenge_digest
                WHERE m.finished_at IS NULL AND m.next_at <= UTC_TIMESTAMP(6)
                ORDER BY m.next_at,m.id LIMIT '.$limit)->fetchAll();
            foreach ($rows as $row) {
                if ($row['obsolete'] === '1') {
                    $this->finish($row['id'], 'expired');
                    ++$stats['expired'];
                    continue;
                }
                try {
                    $nonceSize = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
                    $raw = sodium_crypto_secretbox_open(substr($row['ciphertext'], $nonceSize), substr($row['ciphertext'], 0, $nonceSize), $this->key);
                    if ($raw === false) {
                        throw new RuntimeException('Undecryptable queued message.');
                    }
                    [$recipient, $kind, $token] = json_decode($raw, true, 4, JSON_THROW_ON_ERROR);
                    [$subject, $body] = match ($kind) {
                        'verify' => ['Anbar email verification', "Your one-time Anbar verification code (expires in 30 minutes):\n".$token],
                        'reset' => ['Anbar password recovery', "Your one-time Anbar password reset code (expires in 20 minutes):\n".$token],
                        'password_changed' => ['Anbar password changed', 'The password was changed and existing customer sessions were revoked. Contact support if this was unexpected.'],
                    };
                    $provider->send($recipient, $subject, $body);
                } catch (Throwable) {
                    if ((int) $row['attempts'] >= 4) {
                        $this->finish($row['id'], 'abandoned');
                        ++$stats['abandoned'];
                    } else {
                        Sql::run($this->pdo, 'UPDATE identity_mail SET attempts=attempts+1,next_at=UTC_TIMESTAMP(6)+INTERVAL 1 MINUTE WHERE id=?', [$row['id']]);
                        ++$stats['retried'];
                    }
                    continue;
                }
                $this->finish($row['id'], 'sent');
                ++$stats['accepted_by_transport'];
            }
            return $stats;
        } finally {
            Sql::run($this->pdo, 'SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private function finish(string $id, string $outcome): void
    {
        Sql::run($this->pdo, 'UPDATE identity_mail SET ciphertext=NULL,finished_at=UTC_TIMESTAMP(6),outcome=? WHERE id=?', [$outcome,$id]);
    }
}
