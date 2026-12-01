<?php
declare(strict_types=1);

namespace Anbar\Security;

use Anbar\Database\Sql;
use Anbar\Http\Problem;
use PDO;

final class RateLimiter
{
    public function __construct(private PDO $pdo) {}

    public function enforce(string $key, int $limit, int $seconds): void
    {
        if (!$this->allow($key, $limit, $seconds)) {
            throw new Problem('RATE_LIMITED', 429, 'Too many requests. Try again later.', $seconds);
        }
    }

    public function allow(string $key, int $limit, int $seconds): bool
    {
        return IdentityTransaction::run($this->pdo, function () use ($key, $limit, $seconds): bool {
            $subject = hash('sha256', $key, true);
            $now = time();
            $boundary = $now - $seconds;
            Sql::run($this->pdo, 'INSERT INTO auth_rate_limits (subject_digest,window_start,attempts) VALUES (?,?,1)
                ON DUPLICATE KEY UPDATE attempts = IF(window_start <= ?,1,LEAST(attempts + 1,?)), window_start = IF(window_start <= ?,?,window_start)',
                [$subject, $now, $boundary, $limit + 1, $boundary, $now]);
            return (int) Sql::run($this->pdo, 'SELECT attempts FROM auth_rate_limits WHERE subject_digest = ?', [$subject])->fetchColumn() <= $limit;
        });
    }
}
