<?php
declare(strict_types=1);

namespace Anbar\Tests;

require_once dirname(__DIR__).'/bootstrap.php';

use Anbar\Config\Settings;
use Anbar\Database\Connection;
use Anbar\Database\Sql;
use Anbar\Http\Problem;
use Anbar\Security\Uuid;
use PDO;
use RuntimeException;
use Throwable;

final class Suite
{
    public int $checks = 0;
    public array $labels = [];

    public function check(bool $condition, string $label): void
    {
        ++$this->checks;
        if (!$condition) { throw new RuntimeException('FAIL '.$label); }
        $this->labels[] = $label;
    }

    public function same(mixed $actual, mixed $expected, string $label): void
    {
        $this->check(self::canonical($actual) === self::canonical($expected), $label);
    }

    public function rejects(callable $operation, string $label, ?string $class = null, ?string $code = null): Throwable
    {
        try { $operation(); }
        catch (Throwable $error) {
            if ($class !== null && !($error instanceof $class)) { throw $error; }
            if ($code !== null && (!$error instanceof Problem || $error->errorCode !== $code)) { throw $error; }
            $this->check(true, $label);
            return $error;
        }
        $this->check(false, $label);
        throw new RuntimeException('Unreachable.');
    }

    private static function canonical(mixed $value): mixed
    {
        if (!is_array($value)) { return $value; }
        if (!array_is_list($value)) { ksort($value); }
        return array_map(self::canonical(...), $value);
    }
}

function connection(): PDO
{
    $settings = Settings::load();
    if (getenv('ANBAR_ENV') !== 'test' || $settings->environment !== 'test'
        || !str_starts_with($settings->database['name'], 'anbar_test_')) {
        throw new RuntimeException('Tests require ANBAR_ENV=test and an explicit anbar_test_ database.');
    }
    $pdo = Connection::open($settings);
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $settings->database['name']) {
        throw new RuntimeException('Test database identity mismatch.');
    }
    return $pdo;
}

/** A deterministic UUID constructor for synthetic rows; all identities are fixture-only. */
function id(int $number): string
{
    return sprintf('00000000-0000-4000-8000-%012d', $number);
}

function seed(PDO $pdo): array
{
    $all = ['business.read','business.export','purchases.create','sales.finalize'];
    foreach ($all as $permission) {
        Sql::insert($pdo, 'permissions', ['code'=>$permission,'description'=>'Synthetic acceptance permission']);
    }
    $plan = id(1);
    Sql::insert($pdo, 'plans', ['id'=>$plan,'code'=>'synthetic-only','version'=>'1','limits_json'=>'{}']);
    $result = [];
    foreach (['a'=>100,'b'=>200] as $label=>$base) {
        $tenant = id($base);
        $user = id($base+1);
        $role = id($base+2);
        $subscription = id($base+3);
        $event = id($base+4);
        Sql::insert($pdo, 'users', ['id'=>$user,'email'=>$label.'@synthetic.invalid','email_verified_at'=>'2026-01-01 00:00:00','password_hash'=>'NOT_A_REAL_CREDENTIAL']);
        Sql::insert($pdo, 'tenants', ['id'=>$tenant,'name'=>'Synthetic tenant '.$label]);
        Sql::insert($pdo, 'memberships', ['tenant_id'=>$tenant,'user_id'=>$user,'status'=>'active']);
        Sql::insert($pdo, 'roles', ['tenant_id'=>$tenant,'id'=>$role,'name'=>'Synthetic owner']);
        foreach ($all as $permission) {
            Sql::insert($pdo, 'role_permissions', ['tenant_id'=>$tenant,'role_id'=>$role,'permission_code'=>$permission]);
        }
        Sql::insert($pdo, 'membership_roles', ['tenant_id'=>$tenant,'user_id'=>$user,'role_id'=>$role]);
        Sql::insert($pdo, 'subscriptions', ['tenant_id'=>$tenant,'id'=>$subscription,'plan_id'=>$plan,'kind'=>'paid','starts_at'=>'2000-01-01 00:00:00','ends_at'=>'2099-01-01 00:00:00']);
        Sql::insert($pdo, 'tenant_entitlement', ['tenant_id'=>$tenant,'subscription_id'=>$subscription,'status'=>'active']);
        Sql::insert($pdo, 'cloud_service_events', ['tenant_id'=>$tenant,'id'=>$event,'actor_user_id'=>$user,'state'=>'active','notice_version'=>'synthetic-v1','version'=>'1']);
        Sql::insert($pdo, 'tenant_cloud_state', ['tenant_id'=>$tenant,'event_id'=>$event,'state'=>'active']);
        Sql::insert($pdo, 'tenant_settings', ['tenant_id'=>$tenant,'business_name'=>'Synthetic business '.$label]);
        $supplier = id($base+5);
        $customer = id($base+6);
        Sql::insert($pdo, 'suppliers', ['tenant_id'=>$tenant,'id'=>$supplier,'name'=>'Synthetic supplier '.$label]);
        Sql::insert($pdo, 'customers', ['tenant_id'=>$tenant,'id'=>$customer,'name'=>'Synthetic customer '.$label,'phone'=>'00000000'.$base,'address'=>'Synthetic address '.$label]);
        $result[$label] = compact('tenant','user','role','subscription','event','supplier','customer');
    }
    $reader = id(110);
    $readerRole = id(111);
    Sql::insert($pdo, 'users', ['id'=>$reader,'email'=>'reader@synthetic.invalid','email_verified_at'=>'2026-01-01 00:00:00','password_hash'=>'NOT_A_REAL_CREDENTIAL']);
    Sql::insert($pdo, 'memberships', ['tenant_id'=>$result['a']['tenant'],'user_id'=>$reader]);
    Sql::insert($pdo, 'roles', ['tenant_id'=>$result['a']['tenant'],'id'=>$readerRole,'name'=>'Synthetic reader']);
    Sql::insert($pdo, 'role_permissions', ['tenant_id'=>$result['a']['tenant'],'role_id'=>$readerRole,'permission_code'=>'business.read']);
    Sql::insert($pdo, 'membership_roles', ['tenant_id'=>$result['a']['tenant'],'user_id'=>$reader,'role_id'=>$readerRole]);
    $result['reader'] = $reader;
    $result['reader_role'] = $readerRole;
    return $result;
}

function product(PDO $pdo, string $tenant, string $name, string $price = '120', ?string $productId = null, string $kind = 'piece'): string
{
    $productId ??= Uuid::create();
    Sql::insert($pdo, 'products', ['tenant_id'=>$tenant,'id'=>$productId,'name'=>$name,'sku'=>'duplicate-sku-allowed','base_kind'=>$kind,'replacement_price_irr'=>'100','sale_price_irr'=>$price]);
    Sql::insert($pdo, 'product_units', ['tenant_id'=>$tenant,'id'=>Uuid::create(),'product_id'=>$productId,'unit_code'=>$kind === 'gram' ? 'kg' : 'piece','unit_label'=>$kind === 'gram' ? 'کیلو' : 'عدد','factor_base'=>$kind === 'gram' ? '1000' : '1','is_default'=>'1']);
    Sql::insert($pdo, 'inventory_balances', ['tenant_id'=>$tenant,'product_id'=>$productId]);
    return $productId;
}

function purchaseCommand(array $tenant, string $product, string $quantity = '5', ?string $expiry = null): array
{
    return ['kind'=>'purchase','supplier_id'=>$tenant['supplier'],'payment_method'=>'cash','lines'=>[
        ['product_id'=>$product,'unit_code'=>'piece','quantity'=>$quantity,'unit_price_irr'=>'100','expires_on'=>$expiry],
    ]];
}

function saleCommand(array $tenant, string $product, string $quantity = '1', string $payment = '0'): array
{
    return ['customer_id'=>$tenant['customer'],'payment_method'=>'cash','initial_payment_irr'=>$payment,'lines'=>[
        ['product_id'=>$product,'unit_code'=>'piece','quantity'=>$quantity],
    ]];
}

function countRows(PDO $pdo, string $table, ?string $tenant = null): string
{
    if (!preg_match('/^[a-z_]+$/D', $table)) { throw new RuntimeException('Invalid test table.'); }
    return (string) ($tenant === null
        ? $pdo->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn()
        : Sql::run($pdo, 'SELECT COUNT(*) FROM `'.$table.'` WHERE tenant_id=?', [$tenant])->fetchColumn());
}

/** Exact whole-database snapshot for failure/replay assertions, including audit/outbox/projections. */
function snapshot(PDO $pdo): array
{
    $tables = $pdo->query('SELECT TABLE_NAME FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_COLUMN);
    $result = [];
    foreach ($tables as $table) {
        if (!preg_match('/^[a-z_]+$/D', $table)) { throw new RuntimeException('Unexpected test table.'); }
        $rows = $pdo->query('SELECT * FROM `'.$table.'`')->fetchAll();
        usort($rows, static fn(array $a, array $b): int => strcmp(serialize($a), serialize($b)));
        $result[$table] = $rows;
    }
    return $result;
}

/** Starts independent PHP processes/PDOS, releases both only when they are connected. */
function concurrent(array $jobs, string $worker = 'concurrency_worker.php'): array
{
    if (count($jobs) !== 2) { throw new RuntimeException('Exactly two concurrency participants are required.'); }
    $directory = sys_get_temp_dir().'/anbar-concurrency-'.bin2hex(random_bytes(8));
    if (!mkdir($directory, 0700)) { throw new RuntimeException('Cannot create test barrier.'); }
    $php = getenv('ANBAR_TEST_PHP') ?: PHP_BINARY;
    $processes = [];
    try {
        foreach ($jobs as $index=>$job) {
            $input = $directory.'/job'.$index.'.json';
            file_put_contents($input, json_encode($job, JSON_THROW_ON_ERROR));
            chmod($input, 0600);
            $pipes = [];
            $process = proc_open([$php,__DIR__.'/'.$worker,$input,$directory.'/start',$directory.'/ready'.$index], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
            if (!is_resource($process)) { throw new RuntimeException('Could not start PHP test worker.'); }
            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            $processes[] = ['process'=>$process,'out'=>$pipes[1],'err'=>$pipes[2],'stdout'=>'','stderr'=>''];
        }
        $deadline = microtime(true)+15;
        while ((!is_file($directory.'/ready0') || !is_file($directory.'/ready1')) && microtime(true)<$deadline) {
            foreach ($processes as $process) {
                if (!proc_get_status($process['process'])['running']) {
                    throw new RuntimeException('Worker stopped before the barrier: '.stream_get_contents($process['err']).stream_get_contents($process['out']));
                }
            }
            usleep(10000);
        }
        if (!is_file($directory.'/ready0') || !is_file($directory.'/ready1')) { throw new RuntimeException('Worker readiness timed out.'); }
        touch($directory.'/start');
        $deadline = microtime(true)+20;
        do {
            $running = false;
            foreach ($processes as &$process) {
                $process['stdout'] .= stream_get_contents($process['out']);
                $process['stderr'] .= stream_get_contents($process['err']);
                $state = proc_get_status($process['process']);
                $running = $running || $state['running'];
                if (!$state['running'] && $state['exitcode'] !== -1) { $process['exit'] = $state['exitcode']; }
            }
            unset($process);
            if ($running) { usleep(10000); }
        } while ($running && microtime(true)<$deadline);
        if ($running) { throw new RuntimeException('Concurrent operation timed out.'); }
        $results = [];
        foreach ($processes as &$process) {
            $process['stdout'] .= stream_get_contents($process['out']);
            $process['stderr'] .= stream_get_contents($process['err']);
            if (($process['exit'] ?? -1) !== 0 || $process['stderr'] !== '') {
                throw new RuntimeException('Worker execution failed: '.$process['stderr'].$process['stdout']);
            }
            $results[] = json_decode($process['stdout'], true, 64, JSON_THROW_ON_ERROR);
        }
        unset($process);
        return $results;
    } finally {
        foreach ($processes as $process) {
            if (is_resource($process['process'])) {
                if (proc_get_status($process['process'])['running']) { proc_terminate($process['process']); }
                foreach (['out','err'] as $pipe) { if (is_resource($process[$pipe])) { fclose($process[$pipe]); } }
                proc_close($process['process']);
            }
        }
        foreach (glob($directory.'/*') ?: [] as $file) { unlink($file); }
        rmdir($directory);
    }
}
