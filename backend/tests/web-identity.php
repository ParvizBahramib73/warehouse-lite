<?php
declare(strict_types=1);

require __DIR__.'/support.php';
require __DIR__.'/FakeMailer.php';

use Anbar\Config\Settings;
use Anbar\Database\MigrationRunner;
use Anbar\Database\Sql;
use Anbar\Http\Application;
use Anbar\Tests\Suite;
use function Anbar\Tests\connection;
use function Anbar\Tests\id;

$settings = Settings::load();
if ($settings->database['name'] !== 'anbar_test_web_identity') {
    throw new RuntimeException('An empty anbar_test_web_identity database is required.');
}
$pdo = connection();
$suite = new Suite();
$origin = 'https://staging.example.test';
$tls = ['HTTPS' => 'on', 'HTTP_ORIGIN' => $origin, 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '192.0.2.1'];
$user = 'fixture_identity_'.bin2hex(random_bytes(6));
$secret = bin2hex(random_bytes(24));
// The isolated Docker service sees the runner's bridge address. Only this
// temporary fixture account needs the same host scope as privileges.php.
$account = $pdo->quote($user)."@'%'";
$runtime = $settings->database;
$mailKey = bin2hex(random_bytes(32));
$privateSettings = new Settings('test', $runtime, [...$runtime, 'user' => $user, 'password' => $secret], $origin, $mailKey);
$app = new Application(fn () => $privateSettings);
$request = static fn (string $method, string $path, array $server = [], array $cookies = [], string $body = '') => $app->handle($method, '/api/v1/'.$path, $server, $cookies, $body);

$suite->same($request('GET', 'health')['body'], ['status' => 'ok'], 'liveness without database state');
$suite->same($request('GET', 'ready')['status'], 503, 'empty database is not ready');
$suite->same((int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn(), 0, 'readiness is read-only');
(new MigrationRunner($pdo, dirname(__DIR__).'/database/migrations'))->migrate();
$suite->same($request('GET', 'ready')['body'], ['status' => 'ready'], 'readiness after migrations');
Sql::run($pdo, 'UPDATE schema_migrations SET checksum = ? WHERE version = ?', [str_repeat('0', 64), '005_web_identity']);
$suite->same($request('GET', 'ready')['status'], 503, 'readiness rejects release checksum mismatch');

$pdo->exec('CREATE USER '.$account.' IDENTIFIED BY '.$pdo->quote($secret));
try {
    $grantSql = file_get_contents(dirname(__DIR__).'/database/identity-grants.example.sql');
    $grantSql = str_replace(['__ANBAR_DATABASE__', '__ANBAR_IDENTITY_USER__', "@'localhost'"],
        [$runtime['name'], $user, "@'%'"], $grantSql);
    foreach (explode(';', trim($grantSql, "\r\n;")) as $grant) {
        $pdo->exec($grant);
    }
    $password = 'synthetic identity password';
    $hash = password_hash($password, PASSWORD_ARGON2ID);
    foreach ([1 => 'owner', 2 => 'other', 3 => 'pending', 4 => 'disabled'] as $n => $label) {
        Sql::insert($pdo, 'users', ['id' => id($n), 'email' => $label.'@example.test', 'password_hash' => $hash,
            'email_verified_at' => $n === 3 ? null : '2026-01-01 00:00:00', 'disabled_at' => $n === 4 ? '2026-01-01 00:00:00' : null]);
    }
    foreach ([1, 2] as $n) {
        Sql::insert($pdo, 'tenants', ['id' => id($n), 'name' => 'Synthetic tenant '.$n]);
        Sql::insert($pdo, 'memberships', ['tenant_id' => id($n), 'user_id' => id($n)]);
        Sql::insert($pdo, 'roles', ['tenant_id' => id($n), 'id' => id(10 + $n), 'name' => 'owner']);
        Sql::insert($pdo, 'membership_roles', ['tenant_id' => id($n), 'user_id' => id($n), 'role_id' => id(10 + $n)]);
    }
    $credentials = static fn (string $email, string $value = 'synthetic identity password') => json_encode(['email' => $email, 'password' => $value], JSON_THROW_ON_ERROR);
    $login = static fn (string $email, array $cookies = []) => $request('POST', 'auth/login', $tls, $cookies, $credentials($email));
    $cookieValue = static function (array $response): array {
        preg_match('/^__Secure-anbar_session=([a-f0-9]{64});/', $response['headers']['Set-Cookie'], $match);
        return [Application::COOKIE => $match[1]];
    };

    $suite->same($request('POST', 'auth/login', [...$tls, 'HTTPS' => ''], [], $credentials('owner@example.test'))['status'], 403, 'HTTPS required');
    $suite->same($request('POST', 'auth/login', [...$tls, 'HTTP_ORIGIN' => 'https://other.example.test'], [], $credentials('owner@example.test'))['body']['error']['code'], 'ORIGIN_REJECTED', 'cross-origin login blocked');
    $suite->same($request('POST', 'auth/login', $tls, [], str_repeat('x', 8193))['status'], 413, 'body limit enforced before parsing');
    $suite->same($request('POST', 'auth/login', $tls, [], '{')['status'], 400, 'invalid JSON rejected');
    $suite->same($request('POST', 'auth/login', $tls, [], '{"email":"<script>","password":"abc"}')['status'], 422, 'invalid fields rejected');
    foreach (['missing', 'pending', 'disabled'] as $label) {
        $suite->same($login($label.'@example.test')['status'], 401, 'generic rejection for '.$label);
    }
    $suite->same($login("x' OR 1=1 --@example.test")['status'], 422, 'invalid injection-like email is rejected');
    $response = $login('OWNER@example.test');
    $suite->same($response['status'], 200, 'verified identity can sign in');
    $suite->same($response['headers']['Cache-Control'], 'no-store', 'private response is noncacheable');
    $suite->check(str_contains($response['headers']['Set-Cookie'], 'Path=/api/v1; Secure; HttpOnly; SameSite=Strict') && !str_contains($response['headers']['Set-Cookie'], 'Domain='), 'cookie attributes');
    $suite->same(array_column($response['body']['memberships'], 'tenant_id'), [id(1)], 'another tenant is excluded');
    $suite->same($response['body']['tenant_id'], null, 'pre-tenant session carries no active tenant');
    $other = $login('other@example.test');
    $suite->same(array_column($other['body']['memberships'], 'tenant_id'), [id(2)], 'second identity gets only its membership');
    $cookie = $cookieValue($response);
    $suite->same($request('GET', 'auth/me', $tls, $cookie)['body'], $response['body'], 'identity can read own session');
    $suite->same($request('GET', 'auth/me', $tls, [Application::COOKIE => $response['body']['csrf_token']])['status'], 401, 'CSRF token cannot act as the session token');
    $rotated = $login('owner@example.test', $cookie);
    $suite->same($request('GET', 'auth/me', $tls, $cookie)['status'], 401, 'old token revoked during sign-in rotation');
    $newCookie = $cookieValue($rotated);
    $suite->check($newCookie !== $cookie, 'rotation replaces the token');
    $suite->same($request('POST', 'auth/logout', $tls, $newCookie)['status'], 403, 'logout requires CSRF');
    $logout = $request('POST', 'auth/logout', [...$tls, 'HTTP_X_CSRF_TOKEN' => $rotated['body']['csrf_token']], $newCookie);
    $suite->same($logout['status'], 204, 'logout revokes and expires cookie');
    $suite->same($logout['body'], null, 'logout has no body');
    $suite->same($request('GET', 'auth/me', $tls, $newCookie)['status'], 401, 'logged-out cookie cannot authenticate');
    Sql::run($pdo, 'UPDATE identity_session_activity SET last_seen_at=UTC_TIMESTAMP(6) - INTERVAL 31 MINUTE');
    $suite->same($request('GET', 'auth/me', $tls, $cookieValue($other))['status'], 401, 'idle timeout is enforced');
    for ($i = 1; $i <= 7; ++$i) {
        $suite->same($request('POST', 'auth/login', $tls, [], $credentials('throttle@example.test'))['status'], 401, 'failed login '.$i);
    }
    $limited = $request('POST', 'auth/login', $tls, [], $credentials('throttle@example.test'));
    $suite->same($limited['status'], 429, 'rate limit enforced');
    $suite->same($limited['headers']['Retry-After'], '900', 'retry interval returned');
    $suite->same($request('GET', 'products', $tls, $newCookie)['status'], 404, 'unimplemented operations stay unavailable');
    require __DIR__.'/identity-cases.php';
} finally {
    $pdo->exec('DROP USER '.$account);
}

echo json_encode(['suite' => 'web-identity', 'checks' => $suite->checks, 'failures' => 0], JSON_THROW_ON_ERROR).PHP_EOL;
