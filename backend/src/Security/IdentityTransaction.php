<?php
declare(strict_types=1);

namespace Anbar\Security;

use PDO;
use PDOException;
use Throwable;

final class IdentityTransaction
{
    public static function run(PDO $pdo, callable $work): mixed
    {
        for ($attempt = 0; ; ++$attempt) {
            $pdo->beginTransaction();
            try {
                $result = $work();
                $pdo->commit();
                return $result;
            } catch (Throwable $failure) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if (!$failure instanceof PDOException || !in_array((int) ($failure->errorInfo[1] ?? 0), [1205, 1213], true) || $attempt === 2) {
                    throw $failure;
                }
                usleep(random_int(1000, 15000) * (1 + $attempt));
            }
        }
    }
}
