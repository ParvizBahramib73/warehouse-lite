<?php
declare(strict_types=1);

namespace Anbar\Http;

use Anbar\Security\Uuid;
use InvalidArgumentException;
use JsonException;

final class IdentityInput
{
    public static function json(array $server, #[\SensitiveParameter] string $body, array $mandatory, array $optional = []): array
    {
        if (strtolower(trim(explode(';', $server['CONTENT_TYPE'] ?? '', 2)[0])) !== 'application/json') {
            throw new Problem('BAD_REQUEST', 400, 'A JSON request is required.');
        }
        try {
            $json = json_decode($body, false, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new Problem('BAD_REQUEST', 400, 'Malformed JSON request.');
        }
        if (!$json instanceof \stdClass) {
            throw self::invalid();
        }
        $values = get_object_vars($json);
        if (array_diff($mandatory, array_keys($values)) || array_diff(array_keys($values), [...$mandatory,...$optional])) {
            throw self::invalid();
        }
        return $values;
    }

    public static function email(mixed $value): string
    {
        if (!is_string($value) || strlen($value)>254 || !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw self::invalid();
        }
        return strtolower($value);
    }

    public static function password(#[\SensitiveParameter] mixed $value, int $min = 12): string
    {
        if (!is_string($value) || str_contains($value, "\0") || mb_strlen($value) < $min || mb_strlen($value)>128) {
            throw self::invalid();
        }
        return $value;
    }

    public static function name(mixed $value): string
    {
        if (!is_string($value) || ($value = trim($value))==='' || mb_strlen($value)>100 || preg_match('/[\p{Cc}<>]/u', $value)) {
            throw self::invalid();
        }
        return $value;
    }

    public static function token(#[\SensitiveParameter] mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[a-f0-9]{64}$/D', $value)) {
            throw new Problem('DOMAIN_VALIDATION_FAILED', 422, 'Invalid or expired proof.');
        }
        return $value;
    }

    public static function uuid(mixed $value): string
    {
        try {
            if (is_string($value)) {
                return Uuid::check($value);
            }
        } catch (InvalidArgumentException) {
            throw self::invalid();
        }
        throw self::invalid();
    }

    public static function bool(mixed $value): bool
    {
        if (!is_bool($value)) {
            throw self::invalid();
        }
        return $value;
    }

    public static function page(array $server): array
    {
        parse_str($server['QUERY_STRING'] ?? '', $query);
        $limit = $query['limit'] ?? '50';
        if (array_diff(array_keys($query), ['limit','cursor']) || !is_string($limit)
            || !preg_match('/^(?:[1-9][0-9]?|100)$/D', $limit)) {
            throw new Problem('BAD_REQUEST', 400, 'Invalid pagination.');
        }
        if (!isset($query['cursor'])) {
            return [null, (int) $limit];
        }
        try {
            return [self::uuid($query['cursor']), (int) $limit];
        } catch (Problem) {
            throw new Problem('BAD_REQUEST', 400, 'Invalid cursor.');
        }
    }

    private static function invalid(): Problem
    {
        return new Problem('DOMAIN_VALIDATION_FAILED', 422, 'Invalid request fields.');
    }
}
