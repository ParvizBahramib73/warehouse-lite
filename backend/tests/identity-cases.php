<?php
declare(strict_types=1);

use Anbar\Database\Connection;
use Anbar\Database\Sql;
use Anbar\Mail\IdentityMail;
use Anbar\Mail\OutboxCipher;
use Anbar\Security\Uuid;
use Anbar\Tests\FakeMailer;
use function Anbar\Tests\concurrent;

$limitedPdo = Connection::open($privateSettings, identity: true);
$key = hex2bin($mailKey);
if (getenv('ANBAR_TEST_WITHOUT_SODIUM') === '1') {
    $suite->check(!extension_loaded('sodium'), 'this identity run actually excludes sodium');
}
if (getenv('ANBAR_TEST_WITHOUT_SECRETBOX') === '1') {
    $suite->check(!function_exists('sodium_crypto_secretbox') && !function_exists('sodium_crypto_secretbox_open'),
        'this identity run excludes both Secretbox functions');
}
$cipher = new OutboxCipher($key);
$rowId = Uuid::create();
$challengeDigest = random_bytes(32);
$sealed = $cipher->seal('synthetic mail', $rowId, $challengeDigest);
$suite->same($cipher->open($sealed, $rowId, $challengeDigest), 'synthetic mail', 'OpenSSL envelope roundtrip');
$suite->check($sealed !== $cipher->seal('synthetic mail', $rowId, $challengeDigest), 'new encryption uses a fresh nonce');
$tampered = substr($sealed, 0, -1) . (substr($sealed, -1) ^ "\x01");
$suite->rejects(static fn()=> $cipher->open($tampered, $rowId, $challengeDigest), 'modified ciphertext rejected', RuntimeException::class);
$suite->rejects(static fn()=> $cipher->open(substr($sealed, 0, 40), $rowId, $challengeDigest), 'truncated envelope rejected', RuntimeException::class);
$suite->rejects(static fn()=> $cipher->open($sealed, Uuid::create(), $challengeDigest), 'message is bound to the outbox row', RuntimeException::class);
$suite->rejects(static fn()=> $cipher->open($sealed, $rowId, null), 'message is bound to the challenge', RuntimeException::class);
$suite->rejects(static fn()=> (new OutboxCipher(random_bytes(32)))->open($sealed, $rowId, $challengeDigest), 'wrong encryption key rejected', RuntimeException::class);
$mail = new IdentityMail($limitedPdo, hex2bin($mailKey));
$fake = new FakeMailer();
$verifySubject = 'Anbar email verification';
$resetSubject = 'Anbar password recovery';
$post = static function (string $path, array $input, array $session = [], array $server = []) use ($request,$tls,$cookieValue): array {
    $headers = $session ? ['HTTP_X_CSRF_TOKEN'=>$session['body']['csrf_token']] : [];
    return $request('POST',$path,[...$tls,...$headers,...$server],$session ? $cookieValue($session) : [],
        json_encode((object)$input,JSON_THROW_ON_ERROR));
};
$register = static fn (string $email, string $pass) => ['email'=>$email,'password'=>$pass,'display_name'=>'کاربر آزمایشی'];
$emailA = 'account-a@example.test';
$emailB = 'account-b@example.test';
$authPass = 'account fixture password';
$newPass = 'fixture password after reset';
$verified = static function (string $email) use ($pdo): ?string {
    return Sql::one($pdo,'SELECT email_verified_at FROM users WHERE email=?',[$email])['email_verified_at'] ?? null;
};
$countOutgoing = static fn () => (int) $pdo->query('SELECT COUNT(*) FROM identity_mail')->fetchColumn();
$suite->same($post('auth/register',$register('invalid',$authPass))['status'],422,'registration rejects bad email');
$suite->same($post('auth/register',$register($emailA,'short'))['status'],422,'registration rejects short password');
$suite->same($post('auth/register',$register($emailA,$authPass),[],['HTTP_ORIGIN'=>'https://example.invalid'])['status'],403,'registration checks Origin');
$suite->same($post('auth/register',$register($emailA,$authPass))['body'],['status'=>'accepted'],'registration accepted without exposing identity');
$suite->same($verified($emailA),null,'registration remains unverified');
$suite->same($post('auth/login',['email'=>$emailA,'password'=>$authPass])['status'],401,'pending account cannot log in');
$suite->same($countOutgoing(),1,'registration queues exactly one encrypted message');
$suite->same($mail->dispatch($fake)['accepted_by_transport'],1,'fake transport processes registration message');
$original = $fake->code($emailA,$verifySubject);
$suite->check(Sql::one($pdo,'SELECT token_digest FROM identity_challenges WHERE token_digest=?',[hash('sha256',$original,true)])!==null,'challenge stores a token digest');
$suite->same((int) $pdo->query('SELECT COUNT(*) FROM identity_mail WHERE finished_at IS NOT NULL AND ciphertext IS NOT NULL')->fetchColumn(),0,'dispatched encrypted payload erased');
$suite->same($post('auth/verify',['token'=>$original,'password'=>'incorrect password for code'])['status'],422,'email verifier must know the registration password');
$suite->same($verified($emailA),null,'wrong password does not activate a pending identity');
$unknown = 'unknown@example.test';
$suite->same($post('auth/verification-resend',['email'=>$unknown])['body'],['status'=>'accepted'],'unknown resend uses generic response');
$suite->same($countOutgoing(),1,'unknown resend creates no mail');
$suite->same($post('auth/verification-resend',['email'=>$emailA])['status'],202,'resend for pending account accepted');
$suite->same($mail->dispatch($fake)['accepted_by_transport'],1,'resend dispatches a new verification code');
$resent = $fake->code($emailA,$verifySubject);
$suite->check($resent!==$original,'resend does not reuse the code');
$bodyA = ['token'=>$resent,'password'=>$authPass];
$suite->same($post('auth/verify',$bodyA)['status'],202,'valid verification succeeds');
$suite->check($verified($emailA)!==null,'verified time committed');
$suite->same($post('auth/verify',$bodyA)['status'],422,'verification code cannot be replayed');
$suite->same($post('auth/verify',['token'=>$original,'password'=>$authPass])['status'],422,'sibling code invalidated');
$before = $countOutgoing();
$suite->same($post('auth/register',$register($emailA,$newPass))['body'],['status'=>'accepted'],'duplicate verified registration stays generic');
$suite->same($countOutgoing(),$before,'duplicate registration cannot change a verified credential or send mail');

$suite->same($post('auth/register',$register($emailB,$authPass))['status'],202,'second account registered');
$mail->dispatch($fake);
$expired = $fake->code($emailB,$verifySubject);
Sql::run($pdo,'UPDATE identity_challenges SET expires_at=UTC_TIMESTAMP(6)-INTERVAL 1 SECOND WHERE token_digest=?',[hash('sha256',$expired,true)]);
$suite->same($post('auth/verify',['token'=>$expired,'password'=>$authPass])['status'],422,'expired verification code rejected');
$suite->same($post('auth/verification-resend',['email'=>$emailB])['status'],202,'can request a new code after expiry');
$mail->dispatch($fake);
$pendingB = $fake->code($emailB,$verifySubject);
$fixture = ['mail_key'=>$mailKey,'token'=>$pendingB,'password'=>$authPass];
$race = concurrent([$fixture,$fixture],'identity_worker.php');
$raceStatuses = array_column($race,'status');
sort($raceStatuses);
$suite->same($raceStatuses,[202,422],'concurrent verification consumes a code only once');
$suite->check($race[0]['connection_id']!==$race[1]['connection_id'],'verification used independent MySQL connections');
$suite->check($race[0]['started']<$race[1]['finished'] && $race[1]['started']<$race[0]['finished'],'verification requests overlapped');
$suite->check($verified($emailB)!==null,'concurrent winner commits verification');

$loginDataA = ['email'=>$emailA,'password'=>$authPass];
$a = $post('auth/login',$loginDataA);
$b = $post('auth/login',['email'=>$emailB,'password'=>$authPass]);
$suite->same([$a['status'],$b['status']],[200,200],'both newly verified identities log in');
$suite->same($post('tenants',['name'=>'No CSRF','operation_id'=>Uuid::create()],$a,['HTTP_X_CSRF_TOKEN'=>'wrong'])['status'],403,'tenant creation blocks invalid CSRF');
$suite->same($post('tenants',['name'=>'Other origin','operation_id'=>Uuid::create()],$a,['HTTP_ORIGIN'=>'https://bad.example.test'])['status'],403,'tenant creation blocks untrusted Origin');
$taRequest = ['name'=>'فروشگاه آزمایشی اول','operation_id'=>Uuid::create()];
$ta = $post('tenants',$taRequest,$a);
$tb = $post('tenants',['name'=>'فروشگاه آزمایشی دوم','operation_id'=>Uuid::create()],$b);
$suite->same([$ta['status'],$tb['status']],[201,201],'two verified identities create tenants');
$taId = $ta['body']['tenant_id'];
$tbId = $tb['body']['tenant_id'];
$suite->check($taId!==$tbId,'tenant IDs differ');
$suite->same($ta['body']['roles'],['owner'],'membership includes owner role');
$suite->same($post('tenants',$taRequest,$a)['body'],$ta['body'],'tenant creation replay is idempotent');
$suite->same($post('tenants',[...$taRequest,'name'=>'Different name'],$a)['status'],409,'idempotency key cannot be reused with changed payload');
$suite->same($post('auth/tenant-selection',['tenant_id'=>$tbId],$a)['status'],403,'A cannot activate B tenant');
$suite->same($post('auth/tenant-selection',['tenant_id'=>$taId],$b)['status'],403,'B cannot activate A tenant');
$activeA = $post('auth/tenant-selection',['tenant_id'=>$taId],$a);
$activeB = $post('auth/tenant-selection',['tenant_id'=>$tbId],$b);
$suite->same([$activeA['status'],$activeB['status']],[200,200],'each identity can activate its own tenant');
$suite->same($request('GET','auth/me',$tls,$cookieValue($a))['status'],401,'tenant selection rotates the identity token');
$suite->same($request('GET','auth/me',$tls,$cookieValue($activeA))['body']['tenant_id'],$taId,'active tenant derives from session');
$suite->same($request('GET','subscriptions/current',$tls,$cookieValue($activeA))['body']['state'],'unassigned','tenant creation does not grant a subscription');
$deviceA = $post('devices',['label'=>'Second test device','trusted_cache'=>false],$activeA);
$suite->same($deviceA['status'],201,'actor can create a scoped device');
$suite->same($post('devices',['label'=>'XSS <script>','trusted_cache'=>false],$activeA)['status'],422,'unsafe device label rejected');
$suite->same($post('devices/'.$deviceA['body']['id'].'/revoke',[],$activeB)['status'],404,'another tenant cannot revoke that device');
$suite->same($post('auth/tenant-selection',['tenant_id'=>$tbId,'device_id'=>$deviceA['body']['id']],$activeB)['status'],404,'another tenant cannot attach that device');
$deviceCountA = $request('GET','devices',$tls,$cookieValue($activeA));
$suite->same(count($deviceCountA['body']['items']),2,'tenant A device list includes only its devices');
$suite->same(count($request('GET','devices',$tls,$cookieValue($activeB))['body']['items']),1,'tenant B device list is isolated');
$suite->same($request('GET','devices',[...$tls,'QUERY_STRING'=>'limit=1'],$cookieValue($activeA))['body']['next_cursor']!==null,true,'device listing supports keyset pagination');
$boundDeviceA = $post('auth/tenant-selection',['tenant_id'=>$taId,'device_id'=>$deviceA['body']['id']],$activeA);
$suite->same($boundDeviceA['status'],200,'actor can attach a registered own device');
$secondLoginA = $post('auth/login',$loginDataA);
$sessionRows = $request('GET','auth/sessions',$tls,$cookieValue($secondLoginA))['body']['items'];
$target = array_values(array_filter($sessionRows,static fn(array $r):bool=>!$r['current']))[0]['id'];
$suite->same($post('auth/sessions/'.$target.'/revoke',[],$activeB)['status'],404,'another identity cannot revoke a session');
$suite->same($post('auth/sessions/'.$target.'/revoke',[],$secondLoginA)['status'],204,'actor revokes its other session');
$suite->same($request('GET','auth/me',$tls,$cookieValue($boundDeviceA))['status'],401,'revoked tenant session cannot be reused');
$third = $post('auth/tenant-selection',['tenant_id'=>$taId,'device_id'=>$deviceA['body']['id']],$secondLoginA);
$userAId = $activeA['body']['user_id'];
$userBId = $activeB['body']['user_id'];
$suite->same($post('tenants/members/'.$userBId.'/revoke',[],$third)['status'],404,'target outside current tenant is invisible');
$suite->same($post('tenants/members/'.$userAId.'/revoke',[],$third)['status'],403,'owner membership cannot be removed');
$staffRole = Uuid::create();
Sql::insert($pdo,'roles',['tenant_id'=>$taId,'id'=>$staffRole,'name'=>'staff']);
Sql::insert($pdo,'memberships',['tenant_id'=>$taId,'user_id'=>$userBId]);
Sql::insert($pdo,'membership_roles',['tenant_id'=>$taId,'user_id'=>$userBId,'role_id'=>$staffRole]);
$staff = $post('auth/tenant-selection',['tenant_id'=>$taId],$post('auth/login',['email'=>$emailB,'password'=>$authPass]));
$suite->same($staff['status'],200,'existing invited fixture member can select its own membership');
$suite->same($request('GET','tenants/members',$tls,$cookieValue($staff))['status'],403,'staff cannot list tenant membership');
$members = $request('GET','tenants/members',$tls,$cookieValue($third))['body']['items'];
$suite->same(count($members),2,'owner lists only memberships in its active tenant');
$suite->same($post('tenants/members/'.$userBId.'/revoke',[],$third)['status'],204,'owner revokes non-owner membership');
$suite->same($request('GET','auth/me',$tls,$cookieValue($staff))['status'],401,'membership revocation invalidates its tenant sessions');
$suite->same($request('GET','auth/me',$tls,$cookieValue($activeB))['status'],200,'membership revocation preserves another tenant session');
$suite->same($post('devices/'.$deviceA['body']['id'].'/revoke',[],$third)['status'],200,'device is revoked');
$suite->same($request('GET','auth/me',$tls,$cookieValue($third))['status'],401,'device revocation invalidates bound session');

$liveA = $post('auth/login',$loginDataA);
$liveA2 = $post('auth/tenant-selection',['tenant_id'=>$taId],$post('auth/login',$loginDataA));
$before = $countOutgoing();
$suite->same($post('auth/recover',['email'=>$unknown])['body'],['status'=>'accepted'],'unknown recovery gives same response');
$suite->same($countOutgoing(),$before,'unknown recovery creates no email');
$suite->same($post('auth/recover',['email'=>$emailA])['body'],['status'=>'accepted'],'known recovery gives same response');
$mail->dispatch($fake);
$reset = $fake->code($emailA,$resetSubject);
Sql::run($pdo,'UPDATE identity_challenges SET expires_at=UTC_TIMESTAMP(6)-INTERVAL 1 SECOND WHERE token_digest=?',[hash('sha256',$reset,true)]);
$suite->same($post('auth/reset',['token'=>$reset,'new_password'=>$newPass])['status'],422,'expired recovery code rejected');
$suite->same($post('auth/recover',['email'=>$emailA])['status'],202,'new recovery after expiry');
$mail->dispatch($fake);
$reset = $fake->code($emailA,$resetSubject);
$suite->same($post('auth/reset',['token'=>$reset,'new_password'=>$newPass])['status'],202,'reset accepts a current one-time code');
$suite->same($post('auth/reset',['token'=>$reset,'new_password'=>$newPass])['status'],422,'reset code replay rejected');
$suite->same($request('GET','auth/me',$tls,$cookieValue($liveA))['status'],401,'reset revokes pre-tenant sessions');
$suite->same($request('GET','auth/me',$tls,$cookieValue($liveA2))['status'],401,'reset revokes active tenant sessions');
$suite->same($request('GET','auth/me',$tls,$cookieValue($activeB))['status'],200,'reset does not revoke another identity');
$suite->same($post('auth/login',$loginDataA)['status'],401,'old password rejected after reset');
$suite->same($post('auth/login',['email'=>$emailA,'password'=>$newPass],[],['REMOTE_ADDR'=>'192.0.2.31'])['status'],200,'new password authenticates');
$suite->same($mail->dispatch($fake)['accepted_by_transport'],1,'password change notification reaches fake mail provider');

$suite->same($post('auth/recover',['email'=>$emailB])['status'],202,'recovery does not depend on immediate delivery');
$failingProvider = new class implements \Anbar\Mail\MailProvider {
    public function send(string $recipient,string $subject,string $body): void { throw new RuntimeException('fixture transport unavailable'); }
};
$suite->same($mail->dispatch($failingProvider)['retried'],1,'transport failure retains encrypted payload for a later retry');
$suite->same($mail->dispatch($fake)['accepted_by_transport'],0,'outbox respects retry delay');
Sql::run($pdo,'UPDATE identity_mail SET next_at=UTC_TIMESTAMP(6) WHERE finished_at IS NULL');
$suite->same($mail->dispatch($fake)['accepted_by_transport'],1,'retry uses the fake transport after its backoff');

for ($i=0;$i<5;++$i) {
    $suite->same($post('auth/verification-resend',['email'=>'limited@example.test'])['status'],202,'resend remains generic within rate limit');
}
$suite->same($post('auth/verification-resend',['email'=>'limited@example.test'])['status'],429,'resend is rate limited');
$suite->check((int)$pdo->query("SELECT COUNT(*) FROM identity_security_events WHERE event_type IN ('email_verified','tenant_created','device_revoked','session_revoked','password_reset_and_sessions_revoked')")->fetchColumn()>=7,'security events persisted for sensitive actions');
$suite->rejects(static fn()=> $limitedPdo->query('SELECT * FROM owner_mfa'), 'identity account cannot read platform MFA', PDOException::class);
$suite->rejects(static fn()=> $limitedPdo->query('SELECT * FROM invoices'), 'identity account cannot read business invoices', PDOException::class);

$legacyId = Uuid::create();
$legacyMessage = json_encode(['legacy@example.test','password_changed',null], JSON_THROW_ON_ERROR);
$hasLegacy = function_exists('sodium_crypto_secretbox');
$nonce = random_bytes(24);
$legacy = $hasLegacy ? $nonce.sodium_crypto_secretbox($legacyMessage, $nonce, $key) : random_bytes(80);
Sql::insert($pdo, 'identity_mail', ['id'=>$legacyId,'ciphertext'=>$legacy]);
$stats = $mail->dispatch($fake);
$legacyRow = Sql::one($pdo, 'SELECT ciphertext,attempts,outcome FROM identity_mail WHERE id=?', [$legacyId]);
if ($hasLegacy) {
    $suite->same($stats['accepted_by_transport'], 1, 'reads previous Secretbox rows when sodium is available');
    $suite->same($legacyRow['outcome'], 'sent', 'legacy message was finalized normally');
} else {
    $suite->same($stats['legacy_blocked'], 1, 'unmarked rows are reported without sodium');
    $suite->same($legacyRow, ['ciphertext'=>$legacy,'attempts'=>'0','outcome'=>null], 'blocked legacy rows are preserved without consuming a retry');
    $suite->same($mail->dispatch($fake)['legacy_blocked'], 0, 'legacy rows are deferred to let current traffic proceed');
}
