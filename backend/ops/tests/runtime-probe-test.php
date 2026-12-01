<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/RuntimeProbe.php';

function checkProbe($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$report = \Anbar\Ops\RuntimeProbe::collect();
checkProbe($report['private_path_probe']['status'] === 'NOT_RUN', 'A read-only report must not run a private file test.');
checkProbe(isset($report['extensions']['bcmath']), 'Exact-arithmetic capability must be reported.');
checkProbe($report['extensions']['sodium'] === extension_loaded('sodium'), 'Report optional sodium availability.');
checkProbe($report['checks']['openssl_aes_256_gcm'] === true, 'OpenSSL must pass authenticated encryption and tamper rejection.');
checkProbe($report['checks']['php_8_4'] === (PHP_VERSION_ID >= 80400 && PHP_VERSION_ID < 80500), 'Report the actual running version.');
checkProbe(!isset($report['environment']) && !isset($report['server']), 'No environment or server dumps.');
$encoded = json_encode($report);
checkProbe(strpos($encoded, __DIR__) === false, 'Report must not disclose the source path.');

$base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'anbar-ops-test-' . bin2hex(random_bytes(8));
$private = $base . DIRECTORY_SEPARATOR . 'private';
$public = $base . DIRECTORY_SEPARATOR . 'public';
$nested = $public . DIRECTORY_SEPARATOR . 'private';
$symlink = $base . DIRECTORY_SEPARATOR . 'private-link';
$oldMask = umask(0077);
try {
    checkProbe(mkdir($base, 0700), 'Create synthetic test directory.');
    checkProbe(mkdir($private, 0700), 'Create private synthetic directory.');
    checkProbe(mkdir($public, 0700), 'Create synthetic docroot.');
    checkProbe(mkdir($nested, 0700), 'Create synthetic nested directory.');
    $options = array('probe_private_path' => true, 'private_dir' => $private, 'public_roots' => array($public));
    $valid = \Anbar\Ops\RuntimeProbe::collect($options);
    checkProbe($valid['private_path_probe']['status'] === 'PASSED', 'Private marker and lock roundtrip must pass.');
    checkProbe($valid['private_path_probe']['cleanup_passed'] === true, 'Marker must be removed.');
    checkProbe(count(scandir($private)) === 2, 'No marker or user file should remain in the synthetic directory.');
    checkProbe(strpos(json_encode($valid), $base) === false, 'Private paths must not be emitted.');
    $options['private_dir'] = $nested;
    $inPublic = \Anbar\Ops\RuntimeProbe::collect($options);
    checkProbe($inPublic['private_path_probe']['reason'] === 'private_directory_is_public', 'Refuse a private path inside docroot.');
    checkProbe(count(scandir($nested)) === 2, 'Rejected public path must not be written.');
    $options['private_dir'] = $private;
    $options['public_roots'] = array();
    $noRoots = \Anbar\Ops\RuntimeProbe::collect($options);
    checkProbe($noRoots['private_path_probe']['status'] === 'FAILED', 'Refuse missing declared docroots.');
    $options['public_roots'] = array($base . DIRECTORY_SEPARATOR . 'does-not-exist');
    $badRoot = \Anbar\Ops\RuntimeProbe::collect($options);
    checkProbe($badRoot['private_path_probe']['reason'] === 'public_root_invalid', 'Refuse an unresolved docroot.');
    $options['public_roots'] = array($public);
    $options['private_dir'] = 'relative-private-path';
    $relative = \Anbar\Ops\RuntimeProbe::collect($options);
    checkProbe($relative['private_path_probe']['status'] === 'FAILED', 'Refuse a relative private path.');
    $options['private_dir'] = $private;
    chmod($private, 0755);
    $badMode = \Anbar\Ops\RuntimeProbe::collect($options);
    checkProbe($badMode['private_path_probe']['reason'] === 'private_directory_requires_mode_0700', 'Refuse an insufficiently private directory.');
    chmod($private, 0700);
    if (DIRECTORY_SEPARATOR === '/' && function_exists('symlink')) {
        checkProbe(symlink($private, $symlink), 'Create synthetic symlink.');
        $options['private_dir'] = $symlink;
        $linked = \Anbar\Ops\RuntimeProbe::collect($options);
        checkProbe($linked['private_path_probe']['reason'] === 'private_directory_invalid', 'Refuse a symlink as the private directory.');
    }
    fwrite(STDOUT, "PASS runtime probe privacy, explicit opt-in, path boundaries, private modes, lock and cleanup\n");
} finally {
    if (is_link($symlink)) {
        unlink($symlink);
    }
    foreach (array($nested, $public, $private, $base) as $path) {
        if (is_dir($path)) {
            rmdir($path);
        }
    }
    umask($oldMask);
}
