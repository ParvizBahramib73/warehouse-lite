<?php
declare(strict_types=1);

ini_set('display_errors', '0');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (!is_string($path) || !str_starts_with($path, '/api/v1/')) {
    http_response_code(404);
    exit;
}

$backendPath = getenv('ANBAR_BACKEND_DIR');
$backend = $backendPath !== false && $backendPath !== '' ? realpath($backendPath) : false;
$config = getenv('ANBAR_CONFIG_FILE');
$roots = json_decode(getenv('ANBAR_PUBLIC_ROOTS') ?: 'null', true);
$documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
$valid = $backend !== false && is_dir($backend) && $config !== false && $config !== ''
    && is_array($roots) && array_is_list($roots) && $roots !== [] && $documentRoot !== '';

if ($valid) {
    foreach ([...$roots, $documentRoot] as $declared) {
        $root = is_string($declared) && $declared !== '' ? realpath($declared) : false;
        if ($root === false || !is_dir($root) || $backend === $root
            || str_starts_with($backend, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
            $valid = false;
            break;
        }
    }
}

if (!$valid || !is_readable($backend.'/public/index.php')) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo '{"error":{"code":"UNAVAILABLE","message":"The staging API is unavailable."}}';
    exit;
}

require $backend.'/public/index.php';
