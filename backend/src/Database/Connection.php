<?php
declare(strict_types=1);

namespace Anbar\Database;

use Anbar\Config\Settings;
use PDO;
use RuntimeException;

final class Connection
{
    public static function open(Settings $settings, bool $identity = false): PDO
    {
        if (PHP_VERSION_ID < 80400 || PHP_VERSION_ID >= 80500 || PHP_INT_SIZE !== 8) {
            throw new RuntimeException('PHP 8.4 on a 64-bit runtime is required.');
        }
        foreach (['pdo_mysql', 'bcmath'] as $extension) {
            if (!extension_loaded($extension)) {
                throw new RuntimeException('Required database/domain extension is unavailable.');
            }
        }
        $db = $identity ? $settings->identityDatabase : $settings->database;
        if ($db === null) {
            throw new RuntimeException('Identity database configuration is unavailable.');
        }
        $socket = $db['socket'] ?? null;
        if (!$socket && (!in_array($db['host'] ?? '127.0.0.1', ['localhost','127.0.0.1','::1'], true)
            || (int) ($db['port'] ?? 3306) < 1 || (int) ($db['port'] ?? 3306) > 65535)) {
            throw new RuntimeException('Only local database endpoints are supported until a verified TLS configuration is implemented.');
        }
        if ($socket && (!is_string($socket) || !str_starts_with($socket, '/') || str_contains($socket, "\0"))) {
            throw new RuntimeException('Invalid local database socket.');
        }
        $endpoint = $socket ? 'unix_socket='.$socket : 'host='.($db['host'] ?? '127.0.0.1').';port='.($db['port'] ?? 3306);
        if (str_contains((string) ($socket ?: ($db['host'] ?? '')), ';')) {
            throw new RuntimeException('Invalid database endpoint.');
        }
        $pdo = new PDO('mysql:'.$endpoint.';dbname='.$db['name'].';charset=utf8mb4', $db['user'], $db['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES => true,
            PDO::ATTR_TIMEOUT => 5,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
        ]);
        $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        if (!preg_match('/^8\.0\.(\d+)/', $version, $match) || (int) $match[1] < 22 || stripos($version, 'mariadb') !== false) {
            throw new RuntimeException('MySQL 8.0.22 or later in the 8.0 series is required for read-only FOR SHARE privileges.');
        }
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ZERO_DATE,NO_ZERO_IN_DATE,NO_ENGINE_SUBSTITUTION'");
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = 5');
        return $pdo;
    }
}
