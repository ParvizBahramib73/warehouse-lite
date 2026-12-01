<?php
declare(strict_types=1);

require __DIR__ . '/support.php';

use Anbar\Config\Settings;
use Anbar\Database\Connection;
use Anbar\Database\MigrationRunner;
use Anbar\Services\Reconciliation;
use Anbar\Tenancy\TenantContext;
use Anbar\Tests\Suite;
use function Anbar\Tests\id;
use function Anbar\Tests\snapshot;

// This verifier never dumps, restores, creates or erases a database. CI performs
// the synthetic dump/import between assert-empty and verify using MySQL's tools.
$mode = $argv[1] ?? '';
if (!in_array($mode, ['assert-empty', 'verify'], true)) {
    throw new RuntimeException('Usage: php backend/tests/restore.php assert-empty|verify');
}
$settings = Settings::load();
if (getenv('ANBAR_ENV') !== 'test' || $settings->environment !== 'test'
    || $settings->database['name'] !== 'anbar_test_integration') {
    throw new RuntimeException('Restore verification requires ANBAR_ENV=test and source anbar_test_integration.');
}
$targetSettings = new Settings('test', array_replace($settings->database, ['name' => 'anbar_test_restore']));
$target = Connection::open($targetSettings);
$suite = new Suite();
$suite->same($target->query('SELECT DATABASE()')->fetchColumn(), 'anbar_test_restore', 'target database identity is exact');

if ($mode === 'assert-empty') {
    $suite->same(
        (string) $target->query('SELECT COUNT(*) FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn(),
        '0',
        'restore target is empty; no existing tables will be replaced',
    );
    echo json_encode([
        'suite' => 'synthetic-restore-target-empty',
        'checks' => $suite->checks,
        'failures' => 0,
        'php' => PHP_VERSION,
        'mysql' => $target->query('SELECT VERSION()')->fetchColumn(),
    ], JSON_THROW_ON_ERROR) . PHP_EOL;
    exit(0);
}

$source = Connection::open($settings);
$suite->same($source->query('SELECT DATABASE()')->fetchColumn(), 'anbar_test_integration', 'source database identity is exact');
$directory = dirname(__DIR__) . '/database/migrations';
$sourceStatus = (new MigrationRunner($source, $directory))->status();
$targetStatus = (new MigrationRunner($target, $directory))->status();
$suite->check($sourceStatus !== [] && array_unique(array_column($sourceStatus, 'state')) === ['applied'], 'source schema fingerprints match the complete migration release');
$suite->check($targetStatus !== [] && array_unique(array_column($targetStatus, 'state')) === ['applied'], 'restored schema fingerprints match the complete migration release');
$suite->same($targetStatus, $sourceStatus, 'source and restored migration states and checksums agree');

foreach ([$source, $target] as $connection) {
    $invalidEngines = $connection->query("SELECT COUNT(*) FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND (TABLE_TYPE <> 'BASE TABLE' OR ENGINE <> 'InnoDB' OR ENGINE IS NULL)")->fetchColumn();
    $suite->same((string) $invalidEngines, '0', 'every source/restored table uses InnoDB');
}

$capture = static function (PDO $connection): array {
    $connection->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $connection->exec('SET TRANSACTION READ ONLY');
    $connection->beginTransaction();
    try {
        $rows = snapshot($connection);
        $connection->commit();
        return $rows;
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    }
};
// Integration workers have exited before the CI dump. The source is quiescent;
// each capture additionally reads all row data from one consistent snapshot.
$original = $capture($source);
$restored = $capture($target);
$suite->same(array_keys($restored), array_keys($original), 'restore preserves every table, including migration metadata');
foreach ($original as $table => $rows) {
    $suite->same(count($restored[$table]), count($rows), 'restore row count: ' . $table);
    // serialize preserves raw binary digests, JSON strings and integer strings;
    // no lossy float conversion or JSON re-encoding of database rows is involved.
    $suite->same(hash('sha256', serialize($restored[$table])), hash('sha256', serialize($rows)), 'restore byte-preserving row hash: ' . $table);
}

foreach ([100, 200] as $tenantNumber) {
    $tenant = id($tenantNumber);
    $user = id($tenantNumber + 1);
    $originalContext = TenantContext::fromAuthenticatedUser($source, $user, $tenant);
    $restoredContext = TenantContext::fromAuthenticatedUser($target, $user, $tenant);
    $before = (new Reconciliation($source))->inspect($originalContext);
    $after = (new Reconciliation($target))->inspect($restoredContext);
    $suite->check($before['ok'], 'source synthetic tenant journal/projections reconcile');
    $suite->check($after['ok'], 'restored synthetic tenant journal/projections reconcile');
    $suite->same($after, $before, 'restore preserves tenant reconciliation and sequence watermark');
}

echo json_encode([
    'suite' => 'synthetic-mysql-dump-restore',
    'checks' => $suite->checks,
    'failures' => 0,
    'php' => PHP_VERSION,
    'mysql' => $source->query('SELECT VERSION()')->fetchColumn(),
    'restored_mysql' => $target->query('SELECT VERSION()')->fetchColumn(),
], JSON_THROW_ON_ERROR) . PHP_EOL;
