<?php
declare(strict_types=1);

use Anbar\Config\Settings;
use Anbar\Database\Connection;
use Anbar\Database\MigrationRunner;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__).'/bootstrap.php';
$command = $argv[1] ?? 'status';
if (!in_array($command, ['status', 'apply'], true)) {
    fwrite(STDERR, "Usage: php backend/bin/migrate.php [status|apply]\n");
    exit(2);
}
try {
    $runner = new MigrationRunner(Connection::open(Settings::load()), dirname(__DIR__).'/database/migrations');
    $result = $command === 'apply' ? $runner->migrate() : $runner->status();
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    // Never print raw PDO messages, DSNs, paths or account names to a collected log.
    fwrite(STDERR, 'Migration stopped: '.get_class($error).'. Review private diagnostics and the recovery runbook.'.PHP_EOL);
    exit(1);
}
