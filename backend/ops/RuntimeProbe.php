<?php
/**
 * A bounded environment report, deliberately independent of the application.
 * Keep PHP 7.4-compatible syntax: an older host must report a failed version
 * check instead of failing to parse before we can inspect it.
 */
namespace Anbar\Ops;

final class RuntimeProbe
{
    public static function collect(array $options = array())
    {
        $required = array('PDO', 'pdo_mysql', 'openssl', 'mbstring', 'intl', 'curl', 'fileinfo', 'session', 'bcmath');
        $extensions = array();
        foreach ($required as $extension) {
            $extensions[$extension] = extension_loaded($extension);
        }
        $checks = array();
        $checks['php_8_4'] = PHP_VERSION_ID >= 80400 && PHP_VERSION_ID < 80500;
        $checks['integer_64_bit'] = PHP_INT_SIZE === 8;
        $checks['required_extensions'] = !in_array(false, $extensions, true);
        $extensions['sodium'] = extension_loaded('sodium');
        $checks['openssl_aes_256_gcm'] = self::checkOpenSsl();
        $checks['pdo_mysql_driver'] = class_exists('PDO', false) && in_array('mysql', \PDO::getAvailableDrivers(), true);
        $checks['argon2id_available'] = function_exists('password_algos') && in_array('argon2id', password_algos(), true);
        $checks['secure_random_available'] = function_exists('random_bytes');
        $checks['bcmath_exact_arithmetic'] = self::checkBcmath();

        // These values are configuration observations, not assertions that the
        // application's session/error policy has already been applied.
        $iniNames = array(
            'memory_limit', 'max_execution_time', 'max_input_time',
            'post_max_size', 'upload_max_filesize', 'max_input_vars',
            'display_errors', 'log_errors', 'date.timezone',
            'session.gc_maxlifetime', 'session.use_strict_mode',
            'session.use_cookies', 'session.use_only_cookies',
            'session.cookie_secure', 'session.cookie_httponly',
            'session.cookie_samesite'
        );
        $configuration = array();
        foreach ($iniNames as $name) {
            $value = ini_get($name);
            $configuration[$name] = $value === false ? null : $value;
        }
        $configuration['open_basedir_configured'] = (string) ini_get('open_basedir') !== '';
        $configuration['session_save_path_configured'] = (string) ini_get('session.save_path') !== '';
        $configuration['ini_file_loaded'] = php_ini_loaded_file() !== false;
        // Do not emit actual paths, environment variables, DSNs, server headers,
        // phpinfo(), $_SERVER, $_ENV, session values, cookies or credentials.

        $probeRequested = isset($options['probe_private_path']) && $options['probe_private_path'] === true;
        $privateResult = array('status' => 'NOT_RUN', 'reason' => 'explicit_probe_flag_required');
        if ($probeRequested) {
            $privateResult = self::probePrivatePath(
                isset($options['private_dir']) ? $options['private_dir'] : '',
                isset($options['public_roots']) ? $options['public_roots'] : array()
            );
        }
        return array(
            'report_schema' => 1,
            'observed_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'scope' => 'current_process_runtime_only',
            'runtime' => array(
                'php_version' => PHP_VERSION,
                'php_version_id' => PHP_VERSION_ID,
                'sapi' => PHP_SAPI,
                'integer_bytes' => PHP_INT_SIZE,
                'os_family' => defined('PHP_OS_FAMILY') ? PHP_OS_FAMILY : 'unknown'
            ),
            'extensions' => $extensions,
            'checks' => $checks,
            'runtime_checks_passed' => !in_array(false, $checks, true),
            'configuration_observations' => $configuration,
            'private_path_probe' => $privateResult,
            'not_proven_by_this_report' => array(
                'the_other_web_or_cli_runtime', 'webserver_authentication',
                'database_connection_or_transactions', 'tenant_isolation',
                'cron_execution_or_scheduling', 'dns_or_https_egress',
                'smtp_authentication_or_mail_delivery', 'backup_or_restore',
                'effective_host_resource_capacity', 'production_readiness'
            )
        );
    }

    private static function checkBcmath()
    {
        if (!function_exists('bcadd') || !function_exists('bcmul') || !function_exists('bcdiv')) {
            return false;
        }
        return bcadd('9007199254740991', '1', 0) === '9007199254740992'
            && bcmul('9007199254740991', '9007199254740991', 0) === '81129638414606663681390495662081'
            && bcdiv('90071992547409925', '10', 0) === '9007199254740992';
    }

    private static function checkOpenSsl()
    {
        if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')
            || !function_exists('openssl_get_cipher_methods') || !function_exists('openssl_cipher_iv_length')
            || !function_exists('random_bytes') || !in_array('aes-256-gcm', openssl_get_cipher_methods(), true)
            || openssl_cipher_iv_length('aes-256-gcm') !== 12) {
            return false;
        }
        try {
            $key = random_bytes(32);
            $iv = random_bytes(12);
            $tag = '';
            $encrypted = openssl_encrypt('runtime-probe', 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'probe', 16);
            return $encrypted !== false && strlen($tag) === 16
                && openssl_decrypt($encrypted, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'probe') === 'runtime-probe'
                && openssl_decrypt($encrypted, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'changed') === false;
        } catch (\Throwable $failure) {
            return false;
        }
    }

    private static function within($path, $root)
    {
        $root = rtrim($root, DIRECTORY_SEPARATOR);
        return $path === $root || strpos($path, $root . DIRECTORY_SEPARATOR) === 0;
    }

    private static function absolutePath($path)
    {
        if (!is_string($path) || $path === '') {
            return false;
        }
        $windowsDrive = strlen($path) > 2 && $path[1] === ':'
            && (($path[0] >= 'A' && $path[0] <= 'Z') || ($path[0] >= 'a' && $path[0] <= 'z'))
            && ($path[2] === '/' || $path[2] === '\\');
        return $path[0] === '/' || $windowsDrive;
    }

    private static function probePrivatePath($directory, array $publicRoots)
    {
        $failure = function ($reason) {
            return array('status' => 'FAILED', 'reason' => $reason);
        };
        if (!self::absolutePath($directory) || count($publicRoots) === 0) {
            return $failure('private_directory_and_all_public_roots_required');
        }
        // Filesystem warnings contain account paths. They must not escape the
        // bounded report. A failure is recorded using a fixed reason code.
        set_error_handler(function () { return true; });
        $marker = null;
        $handle = null;
        $secondHandle = null;
        $oldUmask = null;
        $result = $failure('private_path_probe_failed');
        try {
            $private = realpath($directory);
            if ($private === false || !is_dir($private) || is_link($directory)) {
                return $failure('private_directory_invalid');
            }
            foreach ($publicRoots as $root) {
                if (!self::absolutePath($root)) {
                    return $failure('public_root_invalid');
                }
                $resolved = realpath($root);
                if ($resolved === false || !is_dir($resolved)) {
                    return $failure('public_root_invalid');
                }
                if (self::within($private, $resolved)) {
                    return $failure('private_directory_is_public');
                }
            }
            $mode = fileperms($private);
            if ($mode === false || ($mode & 0777) !== 0700) {
                return $failure('private_directory_requires_mode_0700');
            }
            if (!function_exists('random_bytes')) {
                return $failure('secure_random_unavailable');
            }
            $oldUmask = umask(0077);
            $marker = $private . DIRECTORY_SEPARATOR . '.anbar-g0-probe-' . bin2hex(random_bytes(16));
            $handle = fopen($marker, 'x+b');
            if ($handle === false) {
                $handle = null;
                $marker = null; // The exclusive open did not create our file.
                return $failure('private_marker_create_failed');
            }
            $payload = 'anbar-synthetic-g0-marker';
            $written = fwrite($handle, $payload);
            $flushed = fflush($handle);
            rewind($handle);
            $read = fread($handle, strlen($payload) + 1);
            $stat = fstat($handle);
            $privateMode = $stat !== false && ($stat['mode'] & 0777) === 0600;
            $roundtrip = $written === strlen($payload) && $flushed && $read === $payload;
            $ownerMatches = null;
            if (function_exists('posix_geteuid') && $stat !== false) {
                $ownerMatches = $stat['uid'] === posix_geteuid();
            }
            $lockWorks = false;
            if (function_exists('flock') && flock($handle, LOCK_EX | LOCK_NB)) {
                $secondHandle = fopen($marker, 'r+b');
                if ($secondHandle !== false) {
                    $wouldBlock = 0;
                    $secondLocked = flock($secondHandle, LOCK_EX | LOCK_NB, $wouldBlock);
                    $lockWorks = !$secondLocked && $wouldBlock === 1;
                    if ($secondLocked) {
                        flock($secondHandle, LOCK_UN);
                    }
                } else {
                    $secondHandle = null;
                }
                flock($handle, LOCK_UN);
            }
            $passed = $roundtrip && $privateMode && $lockWorks && $ownerMatches !== false;
            $result = array(
                'status' => $passed ? 'PASSED' : 'FAILED',
                'reason' => $passed ? 'synthetic_marker_roundtrip_passed' : 'private_marker_checks_failed',
                'outside_declared_public_roots' => true,
                'directory_mode_0700' => true,
                'file_mode_0600' => $privateMode,
                'read_write_roundtrip' => $roundtrip,
                'exclusive_file_lock' => $lockWorks,
                'owner_matches_effective_uid' => $ownerMatches,
                'cleanup_passed' => false
            );
        } catch (\Throwable $error) {
            // Exception messages and traces may contain private account paths.
            $result = $failure('private_path_probe_failed');
        } finally {
            if (is_resource($secondHandle)) {
                fclose($secondHandle);
            }
            if (is_resource($handle)) {
                fclose($handle);
            }
            if ($marker !== null) {
                $removed = unlink($marker);
                $result['cleanup_passed'] = $removed;
                if (!$removed) {
                    $result['status'] = 'FAILED';
                    $result['reason'] = 'private_marker_cleanup_failed';
                }
            }
            if ($oldUmask !== null) {
                umask($oldUmask);
            }
            restore_error_handler();
        }
        return $result;
    }
}
