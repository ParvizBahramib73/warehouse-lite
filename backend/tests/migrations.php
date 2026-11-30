<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use Anbar\Config\Settings;
use Anbar\Database\Connection;
use Anbar\Database\MigrationException;
use Anbar\Database\MigrationRunner;

$settings = Settings::load();
if ($settings->environment !== 'test' || !str_starts_with($settings->database['name'], 'anbar_test_')) {
    throw new RuntimeException('Migration tests require an explicit anbar_test_ database and ANBAR_ENV=test.');
}
$pdo = Connection::open($settings);
$other = Connection::open($settings);
if ((int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn() !== 0) {
    throw new RuntimeException('Migration tests require an initially empty dedicated database; no existing database will be erased.');
}
$directory = dirname(__DIR__) . '/database/migrations';
$runner = new MigrationRunner($pdo, $directory);
$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    ++$checks;
    if (!$condition) {
        throw new RuntimeException('FAIL ' . $message);
    }
};
$rejects = static function (callable $operation, string $message) use ($assert): void {
    try {
        $operation();
    } catch (MigrationException $error) {
        $assert(true, $message);
        return;
    }
    $assert(false, $message);
};

$status = $runner->status();
$assert(count($status) === 5 && array_unique(array_column($status, 'state')) === ['pending'], 'read-only status reports pending');
$assert((int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn() === 0, 'status did not mutate empty database');

$lock = 'anbar-migrate-' . substr(hash('sha256', $settings->database['name']), 0, 48);
$statement = $other->prepare('SELECT GET_LOCK(?,0)');
$statement->execute([$lock]);
$assert((int) $statement->fetchColumn() === 1, 'second connection acquires advisory migration lock');
try {
    $rejects(static fn () => $runner->migrate(), 'concurrent migration rejected');
    $assert((int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn() === 0, 'lock conflict creates no metadata');
} finally {
    $statement = $other->prepare('SELECT RELEASE_LOCK(?)');
    $statement->execute([$lock]);
}

$interrupted = false;
try {
    $runner->migrate(static function (string $version, string $table): void {
        if ($table === 'tenants') {
            throw new RuntimeException('SYNTHETIC_CHECKPOINT_INTERRUPT');
        }
    });
} catch (RuntimeException $error) {
    if ($error->getMessage() !== 'SYNTHETIC_CHECKPOINT_INTERRUPT') {
        throw $error;
    }
    $interrupted = true;
}
$assert($interrupted, 'fault injected after a durable DDL checkpoint');
$assert((int) $pdo->query('SELECT COUNT(*) FROM schema_migration_steps')->fetchColumn() === 2, 'two completed steps survive interruption');
$assert($runner->status()[0]['state'] === 'in_progress', 'interrupted migration is not reported applied');
$runner->migrate();
$assert(array_unique(array_column($runner->status(), 'state')) === ['applied'], 'resume completes all migrations');
$tables = $pdo->query('SELECT TABLE_NAME,ENGINE FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE()')->fetchAll(PDO::FETCH_ASSOC);
$assert(count($tables) === 62, 'all 60 schema tables and two metadata tables created');
$assert(array_unique(array_column($tables, 'ENGINE')) === ['InnoDB'], 'all tables explicitly InnoDB despite server default');
$before = $pdo->query('SELECT * FROM schema_migration_steps ORDER BY version,table_name')->fetchAll(PDO::FETCH_ASSOC);
$runner->migrate();
$after = $pdo->query('SELECT * FROM schema_migration_steps ORDER BY version,table_name')->fetchAll(PDO::FETCH_ASSOC);
$assert($before === $after, 'repeated migration preserves step checkpoints and timestamps');

$pdo->exec('ALTER TABLE products ADD COLUMN synthetic_drift_probe INT NULL');
try {
    $rejects(static fn () => $runner->migrate(), 'unexpected business schema drift rejected');
    $rejects(static fn () => $runner->status(), 'read-only status detects schema drift');
} finally {
    $pdo->exec('ALTER TABLE products DROP COLUMN synthetic_drift_probe');
}
$runner->status();

$checkpoint = $pdo->query("SELECT version,table_name,statement_checksum,schema_checksum,applied_at FROM schema_migration_steps WHERE table_name='products'")->fetch(PDO::FETCH_NUM);
$pdo->exec("DELETE FROM schema_migration_steps WHERE table_name='products'");
try {
    $rejects(static fn () => $runner->migrate(), 'existing table without checkpoint fails closed');
    $assert((int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='products'")->fetchColumn() === 1, 'ambiguous table is preserved');
} finally {
    $statement = $pdo->prepare('INSERT INTO schema_migration_steps(version,table_name,statement_checksum,schema_checksum,applied_at) VALUES (?,?,?,?,?)');
    $statement->execute($checkpoint);
}

$temporary = sys_get_temp_dir() . '/anbar-migration-fixture-' . bin2hex(random_bytes(8));
mkdir($temporary, 0700);
try {
    foreach (glob($directory . '/*.sql') ?: [] as $file) {
        copy($file, $temporary . '/' . basename($file));
    }
    file_put_contents($temporary . '/001_identity_tenancy.sql', "\n", FILE_APPEND);
    $changedRunner = new MigrationRunner($pdo, $temporary);
    $rejects(static fn () => $changedRunner->migrate(), 'changed release migration checksum rejected');
} finally {
    foreach (glob($temporary . '/*.sql') ?: [] as $file) {
        unlink($file);
    }
    rmdir($temporary);
}
$assert(array_unique(array_column($runner->status(), 'state')) === ['applied'], 'all drift fixtures restored to recorded release schema');

echo json_encode([
    'suite' => 'mysql-migrations',
    'checks' => $checks,
    'failures' => 0,
    'php' => PHP_VERSION,
    'mysql' => $pdo->query('SELECT VERSION()')->fetchColumn(),
    'tables' => count($tables),
], JSON_THROW_ON_ERROR) . PHP_EOL;
