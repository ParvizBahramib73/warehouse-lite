<?php
declare(strict_types=1);

namespace Anbar\Http;

use Anbar\Config\Settings;
use Anbar\Database\Connection;
use Anbar\Security\IdentitySessions;
use Anbar\Security\Uuid;
use Closure;
use JsonException;
use PDO;
use Throwable;

final class Application
{
    public const MAX_BODY = 8192;
    public const COOKIE = '__Secure-anbar_session';
    public const OPERATIONS = [
        'GET /api/v1/health' => 'infra_health',
        'GET /api/v1/ready' => 'infra_readiness',
        'POST /api/v1/auth/login' => 'auth_login',
        'GET /api/v1/auth/me' => 'auth_me',
        'POST /api/v1/auth/logout' => 'auth_logout',
    ];
    private Closure $loadSettings;

    public function __construct(?Closure $loadSettings = null)
    {
        $this->loadSettings = $loadSettings ?? Settings::load(...);
    }

    public function handle(string $method, string $path, array $server, array $cookies, string $body): array
    {
        $id = Uuid::create();
        $headers = ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer', 'X-Request-Id' => $id,
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'", 'X-Robots-Tag' => 'noindex, nofollow'];
        $status = 200;
        try {
            $payload = match (self::OPERATIONS[$method.' '.$path] ?? null) {
                'infra_health' => ['status' => 'ok'],
                'infra_readiness' => $this->readiness(),
                'auth_login', 'auth_me', 'auth_logout' =>
                    $this->identity($method, $path, $server, $cookies, $body, $status, $headers),
                default => throw new Problem('NOT_FOUND', 404, 'Endpoint is not available.'),
            };
        } catch (Problem $failure) {
            $status = $failure->status;
            $payload = self::error($failure->errorCode, $failure->getMessage(), $id);
            if ($failure->retryAfter !== null) {
                $headers['Retry-After'] = (string) $failure->retryAfter;
            }
        } catch (Throwable $failure) {
            error_log('Anbar HTTP failure request_id='.$id.' type='.$failure::class);
            $status = 500;
            $payload = self::error('INTERNAL_ERROR', 'The request could not be completed.', $id);
        }
        return ['status' => $status, 'headers' => $headers, 'body' => $payload];
    }

    private function identity(string $method, string $path, array $server, array $cookies, string $body, int &$status, array &$headers): ?array
    {
        if (!in_array($server['HTTPS'] ?? '', ['on', '1'], true)) {
            throw new Problem('FORBIDDEN', 403, 'HTTPS is required.');
        }
        try {
            $settings = ($this->loadSettings)();
        } catch (Throwable) {
            throw new Problem('UNAVAILABLE', 503, 'Identity service is unavailable.');
        }
        if ($settings->origin === null || $settings->identityDatabase === null) {
            throw new Problem('UNAVAILABLE', 503, 'Identity service is unavailable.');
        }
        if ($method === 'POST' && ($server['HTTP_ORIGIN'] ?? null) !== $settings->origin) {
            throw new Problem('ORIGIN_REJECTED', 403, 'The request origin is not allowed.');
        }
        if (strlen($body) > self::MAX_BODY || (int) ($server['CONTENT_LENGTH'] ?? 0) > self::MAX_BODY) {
            throw new Problem('PAYLOAD_TOO_LARGE', 413, 'The request body is too large.');
        }
        [$email, $password] = $path === '/api/v1/auth/login' ? self::credentials($server, $body) : ['', ''];
        $token = is_string($cookies[self::COOKIE] ?? null) ? $cookies[self::COOKIE] : '';
        try {
            $sessions = new IdentitySessions(Connection::open($settings, identity: true));
        } catch (Throwable) {
            throw new Problem('UNAVAILABLE', 503, 'Identity service is unavailable.');
        }
        if ($path === '/api/v1/auth/login') {
            $ip = filter_var($server['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: 'unknown';
            $session = $sessions->login($email, $password, $ip, $token);
            $headers['Set-Cookie'] = self::cookie($session['token'], 43200);
            return $session['profile'];
        }
        if ($path === '/api/v1/auth/me') {
            return $sessions->me($token);
        }
        $sessions->logout($token, (string) ($server['HTTP_X_CSRF_TOKEN'] ?? ''));
        $headers['Set-Cookie'] = self::cookie('', 0);
        unset($headers['Content-Type']);
        $status = 204;
        return null;
    }

    private function readiness(): array
    {
        try {
            $pdo = Connection::open(($this->loadSettings)());
            $actual = $pdo->query('SELECT version, checksum, state FROM schema_migrations')->fetchAll(PDO::FETCH_UNIQUE);
            $files = glob(dirname(__DIR__, 2).'/database/migrations/*.sql');
            if (!$files || count($actual) !== count($files)) {
                throw new Problem('UNAVAILABLE', 503, 'The service is not ready.');
            }
            foreach ($files as $file) {
                $migration = $actual[basename($file, '.sql')] ?? [];
                $checksum = hash_file('sha256', $file);
                if ($checksum === false || ($migration['state'] ?? null) !== 'applied' || !hash_equals($migration['checksum'], $checksum)) {
                    throw new Problem('UNAVAILABLE', 503, 'The service is not ready.');
                }
            }
        } catch (Throwable) {
            throw new Problem('UNAVAILABLE', 503, 'The service is not ready.');
        }
        return ['status' => 'ready'];
    }

    private static function credentials(array $server, string $body): array
    {
        if (strtolower(trim(explode(';', $server['CONTENT_TYPE'] ?? '', 2)[0])) !== 'application/json') {
            throw new Problem('BAD_REQUEST', 400, 'A JSON request is required.');
        }
        try {
            $json = json_decode($body, false, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new Problem('BAD_REQUEST', 400, 'Malformed JSON request.');
        }
        if (!$json instanceof \stdClass || count(get_object_vars($json)) !== 2
            || !is_string($json->email ?? null) || strlen($json->email) > 254 || !filter_var($json->email, FILTER_VALIDATE_EMAIL)
            || !is_string($json->password ?? null) || $json->password === '' || mb_strlen($json->password) > 128) {
            throw new Problem('DOMAIN_VALIDATION_FAILED', 422, 'Invalid sign-in fields.');
        }
        return [strtolower($json->email), $json->password];
    }

    private static function cookie(string $token, int $maxAge): string
    {
        return self::COOKIE.'='.$token.'; Max-Age='.$maxAge.'; Path=/api/v1; Secure; HttpOnly; SameSite=Strict';
    }

    private static function error(string $code, string $message, string $id): array
    {
        return ['error' => ['code' => $code, 'message' => $message, 'request_id' => $id]];
    }
}
