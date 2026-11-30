<?php
declare(strict_types=1);

namespace Anbar\Database;

use PDO;
use Throwable;

/**
 * Additive, CLI-only MySQL 8 migrations. A DDL statement is never described as
 * transactional with its bookkeeping: MySQL implicitly commits DDL.
 */
final class MigrationRunner
{
    private const METADATA_TABLES = ['schema_migrations', 'schema_migration_steps'];

    public function __construct(private PDO $pdo, private string $directory)
    {
        $this->directory = rtrim($directory, DIRECTORY_SEPARATOR);
    }

    /**
     * @param null|callable(string,string):void $afterCheckpoint Test fault hook,
     *        invoked only after a step and its schema fingerprint are durable.
     * @return list<array{version:string,state:string,tables:int}>
     */
    public function migrate(?callable $afterCheckpoint = null): array
    {
        $this->preflight();
        $migrations = $this->loadMigrations();
        $lock = $this->lockName();
        $statement = $this->pdo->prepare('SELECT GET_LOCK(?, 0)');
        $statement->execute([$lock]);
        if ((int) $statement->fetchColumn() !== 1) {
            throw new MigrationException('Another migration process holds the database migration lock.');
        }

        try {
            $this->assertKnownTables($migrations);
            $this->createMetadataTables();
            $this->assertMetadataShape();
            $this->assertKnownVersions($migrations);
            // Validate the entire recorded history before creating the next table.
            $this->validateExistingHistory($migrations);
            $results = [];
            foreach ($migrations as $migration) {
                $this->applyMigration($migration, $afterCheckpoint);
                $results[] = [
                    'version' => $migration['version'],
                    'state' => 'applied',
                    'tables' => count($migration['steps']),
                ];
            }
            $this->assertInnoDB();
            return $results;
        } finally {
            $statement = $this->pdo->prepare('SELECT RELEASE_LOCK(?)');
            $statement->execute([$lock]);
        }
    }

    /** Read-only. Calling status never creates the metadata tables. */
    public function status(): array
    {
        $this->preflight();
        $migrations = $this->loadMigrations();
        $this->assertKnownTables($migrations);
        if (!$this->tableExists('schema_migrations')) {
            return array_map(static fn (array $m): array => [
                'version' => $m['version'], 'state' => 'pending', 'checksum' => $m['checksum'],
            ], $migrations);
        }
        $this->assertMetadataShape();
        $this->assertKnownVersions($migrations);
        $results = [];
        foreach ($migrations as $migration) {
            $stored = $this->migrationRecord($migration['version']);
            if ($stored !== null && !hash_equals($stored['checksum'], $migration['checksum'])) {
                throw new MigrationException('Migration checksum changed: ' . $migration['version']);
            }
            foreach ($migration['steps'] as $step) {
                $checkpoint = $this->stepRecord($migration['version'], $step['table']);
                if ($checkpoint !== null) {
                    $this->validateCheckpoint($migration['version'], $step, $checkpoint);
                } elseif ($this->tableExists($step['table'])) {
                    throw new MigrationException('Uncheckpointed existing table requires inspection: ' . $step['table']);
                } elseif (($stored['state'] ?? null) === 'applied') {
                    throw new MigrationException('Applied migration is missing a table/checkpoint: ' . $step['table']);
                }
            }
            $results[] = [
                'version' => $migration['version'],
                'state' => $stored['state'] ?? 'pending',
                'checksum' => $migration['checksum'],
            ];
        }
        $this->assertInnoDB();
        return $results;
    }

    private function preflight(): void
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            throw new MigrationException('Migrations require the MySQL PDO driver; SQLite is not equivalent.');
        }
        if ($this->pdo->inTransaction()) {
            throw new MigrationException('Do not run migrations inside a transaction: MySQL DDL implicitly commits.');
        }
        $version = (string) $this->pdo->query('SELECT VERSION()')->fetchColumn();
        if (stripos($version, 'mariadb') !== false || !preg_match('/^(8\.0\.\d+)/', $version, $match)
            || version_compare($match[1], '8.0.22', '<')) {
            throw new MigrationException('MySQL 8.0.22 or later in the 8.0 series is required (CHECK constraints and read-only locking privileges).');
        }
        if ($this->pdo->query('SELECT DATABASE()')->fetchColumn() === null) {
            throw new MigrationException('A dedicated, explicitly selected database is required.');
        }
        $engines = $this->pdo->query('SHOW ENGINES')->fetchAll(PDO::FETCH_ASSOC);
        $supported = false;
        foreach ($engines as $engine) {
            if ($engine['Engine'] === 'InnoDB' && in_array($engine['Support'], ['YES', 'DEFAULT'], true)) {
                $supported = true;
            }
        }
        if (!$supported) {
            throw new MigrationException('InnoDB is unavailable.');
        }
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        $this->pdo->exec("SET SESSION time_zone = '+00:00'");
        $this->pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ZERO_DATE,NO_ZERO_IN_DATE,NO_ENGINE_SUBSTITUTION'");
    }

    private function lockName(): string
    {
        $database = (string) $this->pdo->query('SELECT DATABASE()')->fetchColumn();
        return 'anbar-migrate-' . substr(hash('sha256', $database), 0, 48);
    }

    private function loadMigrations(): array
    {
        $files = glob($this->directory . '/*.sql');
        if ($files === false || $files === []) {
            throw new MigrationException('No migration files were found.');
        }
        sort($files, SORT_STRING);
        $migrations = [];
        $tables = [];
        foreach ($files as $file) {
            $version = basename($file, '.sql');
            if (!preg_match('/^\d{3}_[a-z0-9_]+$/D', $version)) {
                throw new MigrationException('Invalid migration filename.');
            }
            $text = file_get_contents($file);
            if ($text === false) {
                throw new MigrationException('Cannot read migration: ' . $version);
            }
            // The deliberately restricted format contains only CREATE TABLE,
            // one statement per block; no triggers, procedural SQL or comments.
            $statements = preg_split('/;\s*(?:\r?\n|$)/', $text);
            $steps = [];
            foreach ($statements ?: [] as $sql) {
                $sql = trim($sql);
                if ($sql === '') {
                    continue;
                }
                if (!preg_match('/^CREATE TABLE `([a-z][a-z0-9_]*)`\s*\(/D', $sql, $match)
                    || str_contains($sql, ';')
                    || !preg_match('/\) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci$/D', $sql)) {
                    throw new MigrationException('Unsupported or unsafe migration statement: ' . $version);
                }
                $table = $match[1];
                if (isset($tables[$table]) || in_array($table, self::METADATA_TABLES, true)) {
                    throw new MigrationException('Duplicate or reserved migration table: ' . $table);
                }
                $tables[$table] = true;
                $steps[] = ['table' => $table, 'sql' => $sql, 'checksum' => hash('sha256', $sql)];
            }
            if ($steps === []) {
                throw new MigrationException('Empty migration: ' . $version);
            }
            $migrations[] = ['version' => $version, 'checksum' => hash('sha256', $text), 'steps' => $steps];
        }
        return $migrations;
    }

    private function createMetadataTables(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS `schema_migrations` (
            `version` VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            `checksum` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            `state` ENUM('in_progress','applied') NOT NULL,
            `started_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
            `applied_at` DATETIME(6) NULL,
            PRIMARY KEY (`version`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS `schema_migration_steps` (
            `version` VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            `table_name` VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            `statement_checksum` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            `schema_checksum` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            `applied_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
            PRIMARY KEY (`version`,`table_name`),
            UNIQUE KEY `uq_migration_table` (`table_name`),
            CONSTRAINT `fk_migration_steps_version` FOREIGN KEY (`version`) REFERENCES `schema_migrations` (`version`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
    }

    private function assertMetadataShape(): void
    {
        $expected = [
            'schema_migrations' => [
                ['version', 'varchar(100)', 'NO', 'ascii_bin'],
                ['checksum', 'char(64)', 'NO', 'ascii_bin'],
                ['state', "enum('in_progress','applied')", 'NO', 'utf8mb4_0900_ai_ci'],
                ['started_at', 'datetime(6)', 'NO', null],
                ['applied_at', 'datetime(6)', 'YES', null],
            ],
            'schema_migration_steps' => [
                ['version', 'varchar(100)', 'NO', 'ascii_bin'],
                ['table_name', 'varchar(64)', 'NO', 'ascii_bin'],
                ['statement_checksum', 'char(64)', 'NO', 'ascii_bin'],
                ['schema_checksum', 'char(64)', 'NO', 'ascii_bin'],
                ['applied_at', 'datetime(6)', 'NO', null],
            ],
        ];
        foreach ($expected as $table => $columns) {
            if (!$this->tableExists($table)) {
                throw new MigrationException('Incomplete migration metadata: ' . $table);
            }
            $statement = $this->pdo->prepare('SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLLATION_NAME FROM information_schema.columns WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION');
            $statement->execute([$table]);
            if ($statement->fetchAll(PDO::FETCH_NUM) !== $columns) {
                throw new MigrationException('Migration metadata has an unexpected structure: ' . $table);
            }
            $statement = $this->pdo->prepare("SELECT COLUMN_NAME FROM information_schema.statistics WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX");
            $statement->execute([$table]);
            $key = $table === 'schema_migrations' ? ['version'] : ['version', 'table_name'];
            if ($statement->fetchAll(PDO::FETCH_COLUMN) !== $key) {
                throw new MigrationException('Migration metadata primary key changed: ' . $table);
            }
        }
        $this->assertInnoDB();
    }

    private function assertKnownTables(array $migrations): void
    {
        $known = array_fill_keys(self::METADATA_TABLES, true);
        foreach ($migrations as $migration) {
            foreach ($migration['steps'] as $step) {
                $known[$step['table']] = true;
            }
        }
        $tables = $this->pdo->query('SELECT TABLE_NAME FROM information_schema.tables WHERE TABLE_SCHEMA = DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            if (!isset($known[$table])) {
                throw new MigrationException('Unexpected table in the dedicated database: ' . $table);
            }
        }
    }

    private function assertKnownVersions(array $migrations): void
    {
        $known = array_column($migrations, 'version');
        $applied = $this->pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($applied as $version) {
            if (!in_array($version, $known, true)) {
                throw new MigrationException('Database has an unknown migration; use the matching application release.');
            }
        }
    }

    private function validateExistingHistory(array $migrations): void
    {
        $expectedSteps = [];
        foreach ($migrations as $migration) {
            $record = $this->migrationRecord($migration['version']);
            if ($record !== null && !hash_equals($record['checksum'], $migration['checksum'])) {
                throw new MigrationException('Migration checksum changed: ' . $migration['version']);
            }
            foreach ($migration['steps'] as $step) {
                $expectedSteps[$migration['version'] . '/' . $step['table']] = true;
                $checkpoint = $this->stepRecord($migration['version'], $step['table']);
                if ($checkpoint !== null) {
                    $this->validateCheckpoint($migration['version'], $step, $checkpoint);
                } elseif ($this->tableExists($step['table'])) {
                    throw new MigrationException('Uncheckpointed existing table requires inspection: ' . $step['table']);
                } elseif (($record['state'] ?? null) === 'applied') {
                    throw new MigrationException('Applied migration is missing a table/checkpoint: ' . $step['table']);
                }
            }
        }
        foreach ($this->pdo->query('SELECT version,table_name FROM schema_migration_steps')->fetchAll(PDO::FETCH_ASSOC) as $step) {
            if (!isset($expectedSteps[$step['version'] . '/' . $step['table_name']])) {
                throw new MigrationException('Unknown migration step recorded; use the matching application release.');
            }
        }
    }

    private function applyMigration(array $migration, ?callable $afterCheckpoint): void
    {
        $version = $migration['version'];
        $record = $this->migrationRecord($version);
        if ($record === null) {
            $statement = $this->pdo->prepare("INSERT INTO schema_migrations (version,checksum,state) VALUES (?,?,'in_progress')");
            $statement->execute([$version, $migration['checksum']]);
        } elseif (!hash_equals($record['checksum'], $migration['checksum'])) {
            throw new MigrationException('Migration checksum changed: ' . $version);
        }

        foreach ($migration['steps'] as $step) {
            $checkpoint = $this->stepRecord($version, $step['table']);
            if ($checkpoint !== null) {
                $this->validateCheckpoint($version, $step, $checkpoint);
                continue;
            }
            if ($this->tableExists($step['table'])) {
                // Crash after CREATE but before its checkpoint is deliberately
                // ambiguous. Never bless an arbitrary table with IF NOT EXISTS.
                throw new MigrationException('Uncheckpointed existing table requires inspection: ' . $step['table']
                    . '. Preserve the database; compare SHOW CREATE TABLE with the release before an explicit recovery.');
            }
            if ($record !== null && $record['state'] === 'applied') {
                throw new MigrationException('Applied migration is missing a step checkpoint: ' . $version);
            }
            try {
                $this->pdo->exec($step['sql']);
            } catch (Throwable $error) {
                throw new MigrationException('DDL failed at ' . $version . '/' . $step['table']
                    . '; earlier checkpoints remain. Inspect the private CLI error before retrying.', 0, $error);
            }
            $fingerprint = $this->tableFingerprint($step['table']);
            $statement = $this->pdo->prepare('INSERT INTO schema_migration_steps (version,table_name,statement_checksum,schema_checksum) VALUES (?,?,?,?)');
            $statement->execute([$version, $step['table'], $step['checksum'], $fingerprint]);
            if ($afterCheckpoint !== null) {
                $afterCheckpoint($version, $step['table']);
            }
        }
        $this->assertInnoDB();
        $statement = $this->pdo->prepare("UPDATE schema_migrations SET state='applied', applied_at=COALESCE(applied_at,UTC_TIMESTAMP(6)) WHERE version=?");
        $statement->execute([$version]);
    }

    private function validateCheckpoint(string $version, array $step, array $checkpoint): void
    {
        if (!hash_equals($checkpoint['statement_checksum'], $step['checksum'])) {
            throw new MigrationException('Statement checksum changed: ' . $version . '/' . $step['table']);
        }
        if (!$this->tableExists($step['table'])
            || !hash_equals($checkpoint['schema_checksum'], $this->tableFingerprint($step['table']))) {
            throw new MigrationException('Database schema drift detected: ' . $step['table']);
        }
    }

    private function migrationRecord(string $version): ?array
    {
        $statement = $this->pdo->prepare('SELECT checksum,state FROM schema_migrations WHERE version=?');
        $statement->execute([$version]);
        $record = $statement->fetch(PDO::FETCH_ASSOC);
        return $record === false ? null : $record;
    }

    private function stepRecord(string $version, string $table): ?array
    {
        $statement = $this->pdo->prepare('SELECT statement_checksum,schema_checksum FROM schema_migration_steps WHERE version=? AND table_name=?');
        $statement->execute([$version, $table]);
        $record = $statement->fetch(PDO::FETCH_ASSOC);
        return $record === false ? null : $record;
    }

    private function tableExists(string $table): bool
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND TABLE_TYPE=\'BASE TABLE\'');
        $statement->execute([$table]);
        return (int) $statement->fetchColumn() === 1;
    }

    private function tableFingerprint(string $table): string
    {
        // Table names originate exclusively in locally shipped, validated SQL.
        if (!preg_match('/^[a-z][a-z0-9_]*$/D', $table)) {
            throw new MigrationException('Invalid migration table identifier.');
        }
        $row = $this->pdo->query('SHOW CREATE TABLE `' . $table . '`')->fetch(PDO::FETCH_NUM);
        if ($row === false || !isset($row[1])) {
            throw new MigrationException('Cannot inspect created table.');
        }
        return hash('sha256', str_replace("\r\n", "\n", (string) $row[1]));
    }

    private function assertInnoDB(): void
    {
        $statement = $this->pdo->query("SELECT TABLE_NAME FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND (TABLE_TYPE <> 'BASE TABLE' OR ENGINE <> 'InnoDB' OR ENGINE IS NULL)");
        $wrong = $statement->fetchAll(PDO::FETCH_COLUMN);
        if ($wrong !== []) {
            throw new MigrationException('Non-InnoDB objects found: ' . implode(', ', $wrong));
        }
    }
}
