<?php
declare(strict_types=1);

namespace Anbar\Config;

use RuntimeException;

final readonly class Settings
{
    public function __construct(
        public string $environment,
        public array $database,
        public ?array $identityDatabase = null,
        public ?string $origin = null,
        #[\SensitiveParameter] public ?string $mailKey = null,
        #[\SensitiveParameter] public ?array $smtp = null,
    )
    {
        if (!in_array($environment, ['development', 'test', 'staging'], true)) {
            throw new RuntimeException('This foundation is not enabled for production.');
        }
        self::validateDatabase($database);
        if ($identityDatabase !== null) {
            self::validateDatabase($identityDatabase);
            if ($identityDatabase['name'] !== $database['name'] || $identityDatabase['user'] === $database['user']) {
                throw new RuntimeException('Identity requires a separate database identity on the application schema.');
            }
        }
        if ($origin !== null && !preg_match('~^https://[a-z0-9.-]+(?::[0-9]{1,5})?$~D', $origin)) {
            throw new RuntimeException('A canonical HTTPS origin is required.');
        }
        if ($mailKey !== null && !preg_match('/^[a-f0-9]{64}$/D', $mailKey)) {
            throw new RuntimeException('A private 32-byte mail encryption key is required.');
        }
    }

    private static function validateDatabase(array $database): void
    {
        foreach (['name', 'user', 'password'] as $key) {
            if (!array_key_exists($key, $database) || !is_string($database[$key])) {
                throw new RuntimeException('Incomplete database configuration.');
            }
        }
        if (!preg_match('/^[A-Za-z0-9_]+$/D', $database['name']) || $database['user'] === '') {
            throw new RuntimeException('Invalid database configuration.');
        }
    }

    public static function load(): self
    {
        $file = getenv('ANBAR_CONFIG_FILE');
        if ($file !== false && $file !== '') {
            $real = realpath($file);
            $project = realpath(dirname(__DIR__, 3));
            if ($real === false || !is_file($real) || !is_readable($real)
                || ($project !== false && str_starts_with($real, $project.DIRECTORY_SEPARATOR))
                || (fileperms($real) & 0077) !== 0) {
                throw new RuntimeException('Configuration must be a private file outside the project.');
            }
            $roots = json_decode(getenv('ANBAR_PUBLIC_ROOTS') ?: 'null', true);
            if (!is_array($roots) || !array_is_list($roots) || $roots === []) {
                throw new RuntimeException('Explicit public document roots are required for a configuration file.');
            }
            if (isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '') {
                $roots[] = $_SERVER['DOCUMENT_ROOT'];
            }
            foreach ($roots as $root) {
                $resolvedRoot = is_string($root) ? realpath($root) : false;
                if ($resolvedRoot === false || !is_dir($resolvedRoot) || $real === $resolvedRoot
                    || str_starts_with($real, rtrim($resolvedRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
                    throw new RuntimeException('Configuration is not verified outside every public document root.');
                }
            }
            $values = require $real;
            if (!is_array($values)) {
                throw new RuntimeException('Invalid configuration file.');
            }
            return new self($values['environment'] ?? '', $values['database'] ?? [], $values['identity_database'] ?? null,
                $values['origin'] ?? null, $values['mail_key_hex'] ?? null, $values['smtp'] ?? null);
        }

        // Environment injection is for isolated CI/local execution, never web input.
        return new self(getenv('ANBAR_ENV') ?: '', [
            'host' => getenv('ANBAR_DB_HOST') ?: '127.0.0.1',
            'port' => (int) (getenv('ANBAR_DB_PORT') ?: '3306'),
            'name' => getenv('ANBAR_DB_NAME') ?: '',
            'user' => getenv('ANBAR_DB_USER') ?: '',
            'password' => getenv('ANBAR_DB_PASSWORD') !== false ? getenv('ANBAR_DB_PASSWORD') : '',
            'socket' => getenv('ANBAR_DB_SOCKET') ?: null,
        ]);
    }
}
