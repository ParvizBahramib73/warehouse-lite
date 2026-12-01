<?php
/**
 * TEMPORARY, authenticated staging use only. Never include in a public release.
 * Copy this file to a separately protected staging document root, then replace
 * ONLY the path below with the absolute path of the private JSON configuration.
 * No token, credential, report path or collector source belongs in this file.
 * PHP 7.4-compatible syntax allows reporting an older-than-target PHP runtime.
 */
const ANBAR_STAGING_PROBE_CONFIG_FILE = '/REPLACE_WITH_PRIVATE_CONFIG_FILE';

$anbarProbeOriginalErrorSettings = array(
    'display_errors' => ini_get('display_errors'),
    'display_startup_errors' => ini_get('display_startup_errors')
);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
set_error_handler(function () { return true; });
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('Referrer-Policy: no-referrer');

final class AnbarStagingProbeTemplate
{
    public static function run(array $originalErrorSettings)
    {
        // PHP_AUTH_USER, HTTP_AUTHORIZATION and forwarded headers are NOT proof
        // of webserver authentication or HTTPS and are deliberately ignored.
        $remoteUser = isset($_SERVER['REMOTE_USER']) ? $_SERVER['REMOTE_USER'] : null;
        $https = isset($_SERVER['HTTPS']) ? $_SERVER['HTTPS'] : null;
        $token = isset($_SERVER['HTTP_X_ANBAR_PROBE_TOKEN']) ? $_SERVER['HTTP_X_ANBAR_PROBE_TOKEN'] : null;
        if (PHP_SAPI === 'cli' || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !in_array($https, array('on', '1'), true)
            || !is_string($remoteUser) || trim($remoteUser) === ''
            || !is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
            throw new RuntimeException('Probe unavailable.');
        }
        $contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
        $contentLength = $_SERVER['CONTENT_LENGTH'] ?? '0';
        if ($contentType !== 'application/json' || !preg_match('/^[0-9]{1,8}$/D', (string) $contentLength) || (int) $contentLength > 4096) {
            throw new RuntimeException('Probe unavailable.');
        }
        // Request bodies and query parameters have no influence on options,
        // paths, the collector or the report. There is no uploaded-file input.
        $documentRoot = self::directory($_SERVER['DOCUMENT_ROOT'] ?? '');
        $configFile = self::privateFile(ANBAR_STAGING_PROBE_CONFIG_FILE);
        if (self::inside($configFile, $documentRoot)) {
            throw new RuntimeException('Probe unavailable.');
        }
        if (filesize($configFile) === false || filesize($configFile) > 16384) {
            throw new RuntimeException('Probe unavailable.');
        }
        $raw = file_get_contents($configFile);
        if ($raw === false) {
            throw new RuntimeException('Probe unavailable.');
        }
        $config = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        $required = array('schema', 'token_sha256', 'issued_at', 'expires_at', 'remote_user', 'private_directory', 'public_roots', 'collector_file');
        if (!is_array($config) || count($config) !== count($required) || array_diff($required, array_keys($config)) !== array()
            || $config['schema'] !== 1 || !is_string($config['token_sha256'])
            || !preg_match('/^[a-f0-9]{64}$/D', $config['token_sha256'])
            || !is_string($config['remote_user']) || $config['remote_user'] === ''
            || !hash_equals($config['remote_user'], $remoteUser)
            || !hash_equals($config['token_sha256'], hash('sha256', $token))) {
            throw new RuntimeException('Probe unavailable.');
        }
        $now = time();
        if (!is_int($config['issued_at']) || !is_int($config['expires_at'])
            || $config['issued_at'] < 1 || $config['issued_at'] > $now
            || $config['expires_at'] <= $now || $config['expires_at'] <= $config['issued_at']
            || $config['expires_at'] - $config['issued_at'] > 900) {
            throw new RuntimeException('Probe unavailable.');
        }
        $declaredRoots = $config['public_roots'];
        if (!is_array($declaredRoots) || count($declaredRoots) < 1 || count($declaredRoots) > 32
            || array_keys($declaredRoots) !== range(0, count($declaredRoots) - 1)) {
            throw new RuntimeException('Probe unavailable.');
        }
        $roots = array($documentRoot);
        foreach ($declaredRoots as $root) {
            $roots[] = self::directory($root);
        }
        $private = self::directory($config['private_directory']);
        if (is_link($config['private_directory']) || (fileperms($private) & 07777) !== 0700) {
            throw new RuntimeException('Probe unavailable.');
        }
        $collector = self::sourceFile($config['collector_file']);
        foreach ($roots as $root) {
            foreach (array($private, $configFile, $collector) as $candidate) {
                if (self::inside($candidate, $root)) {
                    throw new RuntimeException('Probe unavailable.');
                }
            }
        }

        // All guards and real-path checks precede loading the collector and any
        // marker/report write. Nothing from GET/POST/COOKIE is read or executed.
        require $collector;
        $report = \Anbar\Ops\RuntimeProbe::collect(array(
            'probe_private_path' => true,
            'private_dir' => $private,
            'public_roots' => array_values(array_unique($roots))
        ));
        // Distinguish original host settings from this wrapper's mandatory
        // error-output suppression; do not claim the host default was secure.
        $report['wrapper_error_settings_before'] = $originalErrorSettings;
        $report['wrapper_error_settings_applied'] = array('display_errors' => '0', 'display_startup_errors' => '0');
        $runId = bin2hex(random_bytes(16));
        $encoded = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        self::writeReport($private, $runId, $encoded);
        return array(
            'run_id' => $runId,
            'pass' => $report['runtime_checks_passed'] === true && $report['private_path_probe']['status'] === 'PASSED'
        );
    }

    private static function inside($path, $root)
    {
        $root = rtrim($root, DIRECTORY_SEPARATOR);
        return $path === $root || strpos($path, $root . DIRECTORY_SEPARATOR) === 0;
    }

    private static function absolute($path)
    {
        // The staging target is Linux/cPanel. Other OS paths are rejected.
        return is_string($path) && $path !== '' && $path[0] === '/';
    }

    private static function directory($path)
    {
        if (!self::absolute($path)) {
            throw new RuntimeException('Probe unavailable.');
        }
        $real = realpath($path);
        if ($real === false || !is_dir($real)) {
            throw new RuntimeException('Probe unavailable.');
        }
        return $real;
    }

    private static function sourceFile($path)
    {
        if (!self::absolute($path) || is_link($path)) {
            throw new RuntimeException('Probe unavailable.');
        }
        $real = realpath($path);
        if ($real === false || !is_file($real) || !is_readable($real)) {
            throw new RuntimeException('Probe unavailable.');
        }
        return $real;
    }

    private static function privateFile($path)
    {
        $real = self::sourceFile($path);
        if ((fileperms($real) & 07777) !== 0600) {
            throw new RuntimeException('Probe unavailable.');
        }
        return $real;
    }

    private static function writeReport($directory, $runId, $contents)
    {
        $path = $directory . '/anbar-g0-web-report-' . $runId . '.json';
        $oldUmask = umask(0077);
        $handle = null;
        $created = false;
        $complete = false;
        try {
            $handle = fopen($path, 'x+b');
            if ($handle === false) {
                $handle = null;
                throw new RuntimeException('Probe unavailable.');
            }
            $created = true;
            $stat = fstat($handle);
            if ($stat === false || ($stat['mode'] & 07777) !== 0600
                || fwrite($handle, $contents) !== strlen($contents) || !fflush($handle)) {
                throw new RuntimeException('Probe unavailable.');
            }
            $complete = true;
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            if ($created && !$complete) {
                unlink($path);
            }
            umask($oldUmask);
        }
    }
}

try {
    $result = AnbarStagingProbeTemplate::run($anbarProbeOriginalErrorSettings);
    http_response_code(200);
    echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    // Uniform empty response: no secret, configuration path, warning or trace.
    http_response_code(404);
}
