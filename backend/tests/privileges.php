<?php
declare(strict_types=1);

require __DIR__ . '/support.php';

use Anbar\Config\Settings;
use Anbar\Database\Connection;
use Anbar\Database\MigrationRunner;
use Anbar\Security\Uuid;
use Anbar\Services\InventoryService;
use Anbar\Tenancy\TenantContext;
use Anbar\Tests\Suite;
use function Anbar\Tests\connection;
use function Anbar\Tests\seed;
use function Anbar\Tests\product;
use function Anbar\Tests\purchaseCommand;
use function Anbar\Tests\saleCommand;
use function Anbar\Tests\snapshot;

$settings = Settings::load();
if ($settings->environment !== 'test' || $settings->database['name'] !== 'anbar_test_privileges') {
    throw new RuntimeException('Permission tests require the isolated anbar_test_privileges database.');
}
$admin = connection();
if ((int) $admin->query('SELECT COUNT(*) FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn() !== 0) {
    throw new RuntimeException('Permission tests require an empty database; existing data will not be erased.');
}
(new MigrationRunner($admin, dirname(__DIR__) . '/database/migrations'))->migrate();
$fixture = seed($admin);
$a = $fixture['a'];
$productId = product($admin, $a['tenant'], 'Synthetic restricted-runtime product');
$suite = new Suite();
$user = 'anbar_test_' . bin2hex(random_bytes(6));
$password = bin2hex(random_bytes(32));
// CI containers see a bridge address, not localhost. The account is ephemeral,
// has a fresh random password, and receives only this disposable schema's grants.
$account = $admin->quote($user) . "@'%'";
$created = false;
try {
    $admin->exec('CREATE USER ' . $account . ' IDENTIFIED BY ' . $admin->quote($password));
    $created = true;
    $template = file_get_contents(dirname(__DIR__) . '/database/runtime-grants.example.sql');
    if ($template === false) {
        throw new RuntimeException('Runtime permission template unavailable.');
    }
    $template = preg_replace('/^--.*$/m', '', $template);
    $template = str_replace(
        ['__ANBAR_DATABASE__', '__ANBAR_RUNTIME_USER__', "@'localhost'"],
        [$settings->database['name'], $user, "@'%'"],
        $template,
    );
    foreach (explode(';', $template) as $sql) {
        if (trim($sql) !== '') {
            $admin->exec(trim($sql));
        }
    }
    $runtimeSettings = new Settings('test', array_replace($settings->database, ['user' => $user, 'password' => $password]));
    $runtime = Connection::open($runtimeSettings);
    $context = TenantContext::fromAuthenticatedUser($runtime, $a['user'], $a['tenant']);
    $service = new InventoryService($runtime);
    $purchase = purchaseCommand($a, $productId, '3');
    $purchase['payment_method'] = 'check';
    $purchase['cheque'] = ['number' => 'SYNTHETIC-PRIVILEGE-CHECK', 'issue_date' => '2026-11-30', 'due_date' => '2099-01-01'];
    $purchaseResult = $service->purchase($context, Uuid::create(), $purchase);
    $suite->same($purchaseResult['total_irr'], '300', 'restricted runtime posts purchase and cheque atomically');
    $sale = saleCommand($a, $productId, '1', '120');
    $operation = Uuid::create();
    $saleResult = $service->sale($context, $operation, $sale);
    $suite->same($saleResult['total_irr'], '120', 'restricted runtime posts sale and receipt');
    $suite->same($service->sale($context, $operation, $sale), $saleResult, 'restricted runtime can replay immutable operation result');

    $before = snapshot($admin);
    $denied = static function (string $sql, string $label) use ($runtime, $suite): void {
        $runtime->beginTransaction();
        try {
            $error = $suite->rejects(static fn () => $runtime->exec($sql), $label, PDOException::class);
            $suite->check(in_array((int) ($error->errorInfo[1] ?? 0), [1044, 1142, 1143, 1227], true), $label . ' is an access-control error');
        } finally {
            if ($runtime->inTransaction()) {
                $runtime->rollBack();
            }
        }
    };
    $denied('UPDATE invoices SET total_irr=total_irr', 'posted invoice update denied');
    $denied('DELETE FROM invoices', 'posted invoice deletion denied');
    $denied('UPDATE inventory_movements SET delta_base=delta_base', 'movement rewrite denied');
    $denied('DELETE FROM inventory_movements', 'movement deletion denied');
    $denied('UPDATE audit_events SET action=action', 'audit rewrite denied');
    $denied('DELETE FROM audit_events', 'audit deletion denied');
    $denied('UPDATE idempotency_keys SET scope=scope', 'idempotency result rewrite denied');
    $denied('UPDATE inventory_lots SET quantity_base=quantity_base', 'original lot quantity rewrite denied');
    $denied('UPDATE products SET name=name', 'ungranted catalog column update denied');
    $denied('UPDATE tenant_entitlement SET status=status', 'business runtime entitlement rewrite denied');
    $denied('UPDATE memberships SET status=status', 'business runtime membership rewrite denied');
    $denied('UPDATE schema_migrations SET state=state', 'migration bookkeeping write denied');
    $denied('SELECT password_hash FROM users', 'business runtime cannot read password hashes');
    $denied('SELECT email FROM users', 'business runtime cannot read identity email addresses');
    $denied('SELECT * FROM owner_mfa', 'business runtime cannot read platform MFA');
    $denied('SELECT * FROM platform_sessions', 'business runtime cannot read platform sessions');
    $denied('ALTER TABLE invoices ADD COLUMN synthetic_permission_probe INT NULL', 'DDL alter denied');
    $denied('CREATE TABLE synthetic_permission_probe (id INT) ENGINE=InnoDB', 'DDL create denied');
    $suite->same(snapshot($admin), $before, 'permission-denial probes preserve every schema row');

    echo json_encode([
        'suite' => 'mysql-runtime-privileges',
        'checks' => $suite->checks,
        'failures' => 0,
        'php' => PHP_VERSION,
        'mysql' => $admin->query('SELECT VERSION()')->fetchColumn(),
        'credential' => 'ephemeral restricted fixture account; removed after test',
    ], JSON_THROW_ON_ERROR) . PHP_EOL;
} finally {
    unset($service, $denied);
    if (isset($runtime)) {
        $runtime = null;
    }
    if ($created) {
        $admin->exec('DROP USER ' . $account);
    }
}
