<?php
declare(strict_types=1);

require __DIR__.'/support.php';

use Anbar\Services\InventoryService;
use Anbar\Tenancy\TenantContext;
use Anbar\Http\Problem;
use function Anbar\Tests\connection;

if (PHP_SAPI !== 'cli' || $argc !== 4) { throw new RuntimeException('CLI test worker arguments are required.'); }
$input = json_decode(file_get_contents($argv[1]), true, 64, JSON_THROW_ON_ERROR);
$pdo = connection();
$context = TenantContext::fromAuthenticatedUser($pdo, $input['user'], $input['tenant']);
$connectionId = $pdo->query('SELECT CONNECTION_ID()')->fetchColumn();
touch($argv[3]);
$deadline = microtime(true)+15;
while (!is_file($argv[2]) && microtime(true)<$deadline) { usleep(1000); }
if (!is_file($argv[2])) { throw new RuntimeException('Start barrier timed out.'); }
$started = microtime(true);
try {
    // Hold the winning transaction briefly so overlap is observable, not assumed.
    $service = new InventoryService($pdo, static function (string $point): void {
        if ($point === 'after_movements') { usleep(300000); }
    });
    $result = match ($input['method']) {
        'purchase' => $service->purchase($context, $input['operation'], $input['command']),
        'sale' => $service->sale($context, $input['operation'], $input['command']),
        default => throw new RuntimeException('Unsupported synthetic worker operation.'),
    };
    $output = ['ok'=>true,'result'=>$result];
} catch (Throwable $error) {
    $output = ['ok'=>false,'exception'=>$error::class,'error_code'=>$error instanceof Problem ? $error->errorCode : (string) $error->getCode()];
}
$output += ['connection_id'=>$connectionId,'started'=>$started,'finished'=>microtime(true)];
echo json_encode($output, JSON_THROW_ON_ERROR).PHP_EOL;
