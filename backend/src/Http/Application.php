<?php
declare(strict_types=1);

namespace Anbar\Http;

use Anbar\Config\Settings;
use Anbar\Database\Connection;
use Anbar\Security\Uuid;
use Closure;
use PDO;
use Throwable;

final class Application
{
    public const MAX_BODY = 8192;
    public const COOKIE = '__Secure-anbar_session';
    public const OPERATIONS = [
        'GET /api/v1/health' => 'infra_health',
        'GET /api/v1/ready' => 'infra_readiness',
        'POST /api/v1/auth/register' => 'auth_register',
        'POST /api/v1/auth/verify' => 'auth_verify',
        'POST /api/v1/auth/verification-resend' => 'auth_resend',
        'POST /api/v1/auth/recover' => 'auth_recovery',
        'POST /api/v1/auth/reset' => 'auth_reset',
        'POST /api/v1/auth/login' => 'auth_login',
        'GET /api/v1/auth/me' => 'auth_me',
        'POST /api/v1/auth/logout' => 'auth_logout',
        'GET /api/v1/auth/sessions' => 'auth_session_list',
        'POST /api/v1/auth/sessions/{session_id}/revoke' => 'auth_session_revoke',
        'POST /api/v1/auth/tenant-selection' => 'auth_selectTenant',
        'POST /api/v1/tenants' => 'tenant_create',
        'GET /api/v1/tenants/members' => 'tenant_members_list',
        'POST /api/v1/tenants/members/{user_id}/revoke' => 'tenant_members_revoke',
        'GET /api/v1/devices' => 'device_list',
        'POST /api/v1/devices' => 'device_create',
        'POST /api/v1/devices/{device_id}/revoke' => 'device_revoke',
        'GET /api/v1/subscriptions/current' => 'subscription_get',
    ];
    private Closure $loadSettings;

    public function __construct(?Closure $loadSettings = null)
    {
        $this->loadSettings = $loadSettings ?? Settings::load(...);
    }

    public function handle(string $method, string $path, array $server, #[\SensitiveParameter] array $cookies, #[\SensitiveParameter] string $body): array
    {
        $id = Uuid::create();
        $headers = ['Content-Type'=>'application/json; charset=utf-8','Cache-Control'=>'no-store',
            'X-Content-Type-Options'=>'nosniff','Referrer-Policy'=>'no-referrer','X-Request-Id'=>$id,
            'Content-Security-Policy'=>"default-src 'none'; frame-ancestors 'none'",'X-Robots-Tag'=>'noindex, nofollow'];
        $status = 200;
        try {
            [$operation,$resource] = self::route($method,$path);
            $payload = match ($operation) {
                'infra_health' => ['status'=>'ok'],
                'infra_readiness' => $this->readiness(),
                default => (new IdentityEndpoints($this->loadSettings))->handle($method,$operation,$resource,$server,$cookies,$body,$status,$headers),
            };
        } catch (Problem $failure) {
            $status = $failure->status;
            $payload = self::error($failure->errorCode,$failure->getMessage(),$id);
            if ($failure->retryAfter !== null) {
                $headers['Retry-After'] = (string) $failure->retryAfter;
            }
        } catch (Throwable $failure) {
            error_log('Anbar HTTP failure request_id='.$id.' type='.$failure::class);
            $status = 500;
            $payload = self::error('INTERNAL_ERROR','The request could not be completed.',$id);
        }
        return ['status'=>$status,'headers'=>$headers,'body'=>$payload];
    }

    private static function route(string $method, string $path): array
    {
        $key = $method.' '.$path;
        if (isset(self::OPERATIONS[$key]) && !str_contains($key,'{')) {
            return [self::OPERATIONS[$key],null];
        }
        if ($method==='POST' && preg_match('~^(/api/v1/(?:devices|auth/sessions|tenants/members))/([^/]+)/revoke$~D',$path,$match)) {
            $placeholder = match ($match[1]) {
                '/api/v1/devices' => 'device_id',
                '/api/v1/tenants/members' => 'user_id',
                default => 'session_id',
            };
            return [self::OPERATIONS['POST '.$match[1].'/{'.$placeholder.'}/revoke'],$match[2]];
        }
        throw new Problem('NOT_FOUND',404,'Endpoint is not available.');
    }

    private function readiness(): array
    {
        try {
            $pdo = Connection::open(($this->loadSettings)());
            $actual = $pdo->query('SELECT version, checksum, state FROM schema_migrations')->fetchAll(PDO::FETCH_UNIQUE);
            $files = glob(dirname(__DIR__,2).'/database/migrations/*.sql');
            if (!$files || count($actual)!==count($files)) {
                throw new Problem('UNAVAILABLE',503,'The service is not ready.');
            }
            foreach ($files as $file) {
                $migration = $actual[basename($file,'.sql')] ?? [];
                $checksum = hash_file('sha256',$file);
                if ($checksum===false || ($migration['state'] ?? null)!=='applied' || !hash_equals($migration['checksum'],$checksum)) {
                    throw new Problem('UNAVAILABLE',503,'The service is not ready.');
                }
            }
        } catch (Throwable) {
            throw new Problem('UNAVAILABLE',503,'The service is not ready.');
        }
        return ['status'=>'ready'];
    }

    private static function error(string $code, string $message, string $id): array
    {
        return ['error'=>['code'=>$code,'message'=>$message,'request_id'=>$id]];
    }
}
