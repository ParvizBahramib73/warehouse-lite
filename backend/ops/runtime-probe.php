<?php
// This file is a CLI entry point, not an HTTP diagnostic endpoint.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/RuntimeProbe.php';

$usage = "Usage: php backend/ops/runtime-probe.php [--probe-private-path --private-dir=ABSOLUTE_PATH --public-root=ABSOLUTE_PATH ...]\n"
    . "Without the explicit flag, the probe only reports the current runtime.\n"
    . "All public document roots must be supplied before the synthetic private-file test.\n"
    . "No database, network, email, session, application or production configuration is touched.\n";
$options = array('probe_private_path' => false, 'public_roots' => array());
$invalid = false;
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--help') {
        fwrite(STDOUT, $usage);
        exit(0);
    } elseif ($argument === '--probe-private-path') {
        if ($options['probe_private_path']) {
            $invalid = true;
        }
        $options['probe_private_path'] = true;
    } elseif (strpos($argument, '--private-dir=') === 0) {
        if (isset($options['private_dir'])) {
            $invalid = true;
        }
        $options['private_dir'] = substr($argument, strlen('--private-dir='));
    } elseif (strpos($argument, '--public-root=') === 0) {
        $options['public_roots'][] = substr($argument, strlen('--public-root='));
    } else {
        $invalid = true;
    }
}
if (!$options['probe_private_path'] && (isset($options['private_dir']) || count($options['public_roots']) > 0)) {
    $invalid = true;
}
if ($options['probe_private_path'] && (!isset($options['private_dir']) || count($options['public_roots']) === 0)) {
    $invalid = true;
}
if ($invalid) {
    fwrite(STDERR, "Invalid probe arguments. No private-file test was run.\n" . $usage);
    exit(64);
}
$report = \Anbar\Ops\RuntimeProbe::collect($options);
$encoded = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if ($encoded === false) {
    fwrite(STDERR, "Unable to encode the bounded runtime report.\n");
    exit(70);
}
fwrite(STDOUT, $encoded . "\n");
$privateFailed = $report['private_path_probe']['status'] === 'FAILED';
exit($report['runtime_checks_passed'] && !$privateFailed ? 0 : 1);
