<?php
declare(strict_types=1);

namespace Anbar\Http;

use Anbar\Config\Settings;
use Anbar\Database\Connection;
use Anbar\Mail\IdentityMail;
use Anbar\Mail\OutboxCipher;
use Anbar\Security\AccountLifecycle;
use Anbar\Security\IdentitySessions;
use Anbar\Security\TenantIdentity;
use Closure;
use Throwable;

final readonly class IdentityEndpoints
{
    public function __construct(private Closure $loadSettings) {}

    public function handle(string $method, string $operation, ?string $resourceId, array $server,
        #[\SensitiveParameter] array $cookies, #[\SensitiveParameter] string $body, int &$status, array &$headers): ?array
    {
        if (!in_array($server['HTTPS'] ?? '', ['on','1'], true)) {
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
        if (strlen($body)>Application::MAX_BODY || (int) ($server['CONTENT_LENGTH'] ?? 0)>Application::MAX_BODY) {
            throw new Problem('PAYLOAD_TOO_LARGE', 413, 'The request body is too large.');
        }
        try {
            $pdo = Connection::open($settings, identity: true);
        } catch (Throwable) {
            throw new Problem('UNAVAILABLE', 503, 'Identity service is unavailable.');
        }

        $ip = filter_var($server['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: 'unknown';
        if (in_array($operation, ['auth_register','auth_resend','auth_verify','auth_recovery','auth_reset'], true)) {
            return $this->lifecycle($operation, $settings, $pdo, $server, $body, $ip, $status);
        }
        $sessions = new IdentitySessions($pdo);
        $tenants = new TenantIdentity($pdo, $sessions);
        $token = is_string($cookies[Application::COOKIE] ?? null) ? $cookies[Application::COOKIE] : '';
        $csrf = $server['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!is_string($csrf)) {
            $csrf = '';
        }

        switch ($operation) {
            case 'auth_login':
                $input = IdentityInput::json($server, $body, ['email','password']);
                $result = $sessions->login(IdentityInput::email($input['email']), IdentityInput::password($input['password'],1), $ip, $token);
                $headers['Set-Cookie'] = self::cookie($result['token'], 43200);
                return $result['profile'];
            case 'auth_me':
                return $sessions->me($token);
            case 'auth_logout':
                $sessions->logout($token, $csrf);
                $headers['Set-Cookie'] = self::cookie('',0);
                return self::emptyResponse($status, $headers);
            case 'auth_session_list':
                return $sessions->list($token, ...IdentityInput::page($server));
            case 'auth_session_revoke':
                if ($sessions->revokeById($token, $csrf, IdentityInput::uuid($resourceId))) {
                    $headers['Set-Cookie'] = self::cookie('',0);
                }
                return self::emptyResponse($status, $headers);
            case 'auth_selectTenant':
                $input = IdentityInput::json($server, $body, ['tenant_id'], ['device_id']);
                $result = $tenants->select($token, $csrf, IdentityInput::uuid($input['tenant_id']),
                    array_key_exists('device_id', $input) ? IdentityInput::uuid($input['device_id']) : null);
                $headers['Set-Cookie'] = self::cookie($result['token'], 43200);
                return $result['profile'];
            case 'tenant_create':
                $input = IdentityInput::json($server, $body, ['name','operation_id']);
                $status = 201;
                return $tenants->create($token, $csrf, IdentityInput::name($input['name']), IdentityInput::uuid($input['operation_id']));
            case 'tenant_members_list':
                return $tenants->listMembers($token, ...IdentityInput::page($server));
            case 'tenant_members_revoke':
                $tenants->revokeMember($token, $csrf, IdentityInput::uuid($resourceId));
                return self::emptyResponse($status, $headers);
            case 'device_list':
                return $tenants->listDevices($token, ...IdentityInput::page($server));
            case 'device_create':
                $input = IdentityInput::json($server, $body, ['label','trusted_cache']);
                $status = 201;
                return $tenants->addDevice($token, $csrf, IdentityInput::name($input['label']), IdentityInput::bool($input['trusted_cache']));
            case 'device_revoke':
                $result = $tenants->revokeDevice($token, $csrf, IdentityInput::uuid($resourceId));
                if ($result['current']) {
                    $headers['Set-Cookie'] = self::cookie('',0);
                }
                return $result['receipt'];
            case 'subscription_get':
                return $tenants->subscription($token);
            default:
                throw new Problem('NOT_FOUND', 404, 'Endpoint is not available.');
        }
    }

    private function lifecycle(string $operation, Settings $settings, \PDO $pdo, array $server,
        #[\SensitiveParameter] string $body, string $ip, int &$status): array
    {
        if ($settings->mailKey === null || !OutboxCipher::available()
            || ($settings->environment !== 'test' && $settings->smtp === null)) {
            throw new Problem('UNAVAILABLE', 503, 'Account email service is unavailable.');
        }
        $accounts = new AccountLifecycle($pdo, new IdentityMail($pdo, hex2bin($settings->mailKey)));
        $required = match ($operation) {
            'auth_register' => ['email','password','display_name'],
            'auth_verify' => ['token','password'],
            'auth_reset' => ['token','new_password'],
            default => ['email'],
        };
        $input = IdentityInput::json($server, $body, $required);
        match ($operation) {
            'auth_register' => $accounts->register(IdentityInput::email($input['email']), IdentityInput::password($input['password']),
                IdentityInput::name($input['display_name']),$ip),
            'auth_resend' => $accounts->resend(IdentityInput::email($input['email']),$ip),
            'auth_recovery' => $accounts->recover(IdentityInput::email($input['email']),$ip),
            'auth_verify' => $accounts->verify(IdentityInput::token($input['token']), IdentityInput::password($input['password']),$ip),
            'auth_reset' => $accounts->reset(IdentityInput::token($input['token']), IdentityInput::password($input['new_password']),$ip),
        };
        $status = 202;
        return ['status'=>'accepted'];
    }

    private static function emptyResponse(int &$status, array &$headers): ?array
    {
        $status = 204;
        unset($headers['Content-Type']);
        return null;
    }

    private static function cookie(#[\SensitiveParameter] string $token, int $maxAge): string
    {
        return Application::COOKIE.'='.$token.'; Max-Age='.$maxAge.'; Path=/api/v1; Secure; HttpOnly; SameSite=Strict';
    }
}
