<?php
declare(strict_types=1);
namespace Anbar\Database;

use PDO;
use PDOStatement;
use InvalidArgumentException;

final class Sql
{
    public static function run(PDO $pdo, string $sql, array $params = []): PDOStatement
    {
        $statement = $pdo->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    public static function one(PDO $pdo, string $sql, array $params = []): ?array
    {
        $row = self::run($pdo, $sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** Internal fixed identifiers only. Values are always bound, never concatenated. */
    public static function insert(PDO $pdo, string $table, array $values): void
    {
        foreach ([$table, ...array_keys($values)] as $identifier) {
            if (!preg_match('/^[a-z][a-z0-9_]*$/D', $identifier)) {
                throw new InvalidArgumentException('Invalid internal SQL identifier.');
            }
        }
        $columns = '`'.implode('`,`', array_keys($values)).'`';
        self::run($pdo, 'INSERT INTO `'.$table.'` ('.$columns.') VALUES ('.implode(',', array_fill(0, count($values), '?')).')', array_values($values));
    }
}
