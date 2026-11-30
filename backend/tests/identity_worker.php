<?php
declare(strict_types=1);

require __DIR__.'/support.php';

use Anbar\Http\Problem;
use Anbar\Mail\IdentityMail;
use Anbar\Security\AccountLifecycle;
use function Anbar\Tests\connection;

if (PHP_SAPI!=='cli' || $argc!==4 || getenv('ANBAR_DB_NAME')!=='anbar_test_web_identity') {
    throw new RuntimeException('Identity worker requires its isolated synthetic database.');
}
$fixture = json_decode(file_get_contents($argv[1]),true,8,JSON_THROW_ON_ERROR);
$pdo = connection();
$id = $pdo->query('SELECT CONNECTION_ID()')->fetchColumn();
touch($argv[3]);
$deadline = microtime(true)+15;
while (!is_file($argv[2]) && microtime(true)<$deadline) { usleep(1000); }
if (!is_file($argv[2])) {
    throw new RuntimeException('Identity test barrier timed out.');
}
$started = microtime(true);
try {
    (new AccountLifecycle($pdo,new IdentityMail($pdo,hex2bin($fixture['mail_key']))))->verify($fixture['token'],$fixture['password'],'192.0.2.240');
    $status = 202;
} catch (Problem $failure) {
    $status = $failure->status;
}
echo json_encode(['status'=>$status,'connection_id'=>$id,'started'=>$started,'finished'=>microtime(true)],JSON_THROW_ON_ERROR).PHP_EOL;
