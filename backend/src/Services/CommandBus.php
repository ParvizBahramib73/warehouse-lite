<?php
declare(strict_types=1);
namespace Anbar\Services;

use Anbar\Database\Sql;
use Anbar\Domain\Amount;
use Anbar\Http\Problem;
use Anbar\Security\Uuid;
use Anbar\Tenancy\TenantContext;
use Anbar\Tenancy\TenantPolicy;
use Closure;
use PDO;
use PDOException;
use Throwable;

/** Serializes writes per tenant for the pilot. All side effects must be local DB writes. */
final class CommandBus
{
    public function __construct(private PDO $pdo) {}

    public function execute(TenantContext $context, string $operationId, string $scope, array $payload, Closure $command): array
    {
        Uuid::check($operationId);
        if (!in_array($scope, ['purchases.create','sales.finalize'], true) || $this->pdo->inTransaction()) {
            throw new Problem('INVALID_COMMAND', 422, 'Unsupported command or nested transaction.');
        }
        $encoded = json_encode(self::canonical($payload), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (strlen($encoded) > 262144) {
            throw new Problem('PAYLOAD_TOO_LARGE', 413, 'Command exceeds the allowed size.');
        }
        $digest = hash('sha256', $scope."\n".$encoded, true);
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                $this->pdo->beginTransaction();
                if (!Sql::one($this->pdo, 'SELECT id FROM tenants WHERE id=? FOR UPDATE', [$context->tenantId])) {
                    throw new Problem('NOT_FOUND', 404, 'Resource not found.');
                }
                TenantPolicy::requirePermission($this->pdo, $context, 'business.read', true);
                $previous = Sql::one($this->pdo, 'SELECT actor_user_id,scope,request_digest,response_json FROM idempotency_keys WHERE tenant_id=? AND operation_id=? FOR SHARE', [$context->tenantId,$operationId]);
                if ($previous) {
                    if ($previous['actor_user_id'] !== $context->userId) {
                        throw new Problem('OPERATION_FORBIDDEN', 403, 'Operation belongs to a different actor.');
                    }
                    if ($previous['scope'] !== $scope || !hash_equals($previous['request_digest'], $digest)) {
                        throw new Problem('IDEMPOTENCY_CONFLICT', 409, 'Operation key has already been used with a different request.');
                    }
                    $response = json_decode($previous['response_json'], true, 64, JSON_THROW_ON_ERROR);
                    $this->pdo->commit();
                    return $response;
                }
                TenantPolicy::requireWrites($this->pdo, $context, $scope);
                $response = $command();
                Sql::insert($this->pdo, 'idempotency_keys', [
                    'tenant_id'=>$context->tenantId, 'operation_id'=>$operationId, 'actor_user_id'=>$context->userId,
                    'scope'=>$scope, 'request_digest'=>$digest,
                    'response_json'=>json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'http_status'=>201,
                ]);
                $counter = Sql::one($this->pdo, 'SELECT last_seq FROM tenant_change_counters WHERE tenant_id=? FOR UPDATE', [$context->tenantId]);
                if (!$counter) {
                    Sql::insert($this->pdo, 'tenant_change_counters', ['tenant_id'=>$context->tenantId,'last_seq'=>'0']);
                }
                $sequence = Amount::add($counter['last_seq'] ?? '0', '1');
                Sql::run($this->pdo, 'UPDATE tenant_change_counters SET last_seq=? WHERE tenant_id=?', [$sequence,$context->tenantId]);
                Sql::insert($this->pdo, 'change_log', [
                    'tenant_id'=>$context->tenantId, 'seq'=>$sequence, 'entity_type'=>$response['type'], 'entity_id'=>$response['id'],
                    'event_type'=>$scope, 'entity_version'=>'1', 'operation_id'=>$operationId,
                    'payload_json'=>json_encode(['id'=>$response['id']], JSON_THROW_ON_ERROR),
                ]);
                Sql::insert($this->pdo, 'audit_events', [
                    'tenant_id'=>$context->tenantId, 'id'=>Uuid::create(), 'actor_user_id'=>$context->userId, 'actor_realm'=>'tenant',
                    'action'=>$scope, 'target_type'=>$response['type'], 'target_id'=>$response['id'], 'request_id'=>$operationId,
                    'metadata_json'=>json_encode(['sequence'=>$sequence], JSON_THROW_ON_ERROR),
                ]);
                $this->pdo->commit();
                return $response;
            } catch (Throwable $error) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                if ($error instanceof PDOException && in_array((int) ($error->errorInfo[1] ?? 0), [1205,1213], true) && $attempt < 2) {
                    usleep(10000 * ($attempt + 1));
                    continue;
                }
                throw $error;
            }
        }
        throw new Problem('RETRY_EXHAUSTED', 503, 'Please retry the operation with the same operation ID.');
    }

    private static function canonical(mixed $value): mixed
    {
        if (is_float($value) || is_object($value) || is_resource($value)) {
            throw new Problem('INVALID_INPUT', 422, 'Use exact integer/decimal strings.');
        }
        if (!is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        return array_map(self::canonical(...), $value);
    }
}
