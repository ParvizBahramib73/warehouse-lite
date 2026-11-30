<?php
declare(strict_types=1);

// Foundation has no login, customer or admin routes. Do not deploy beside the PWA yet.
require dirname(__DIR__).'/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('Referrer-Policy: no-referrer');
$requestId = bin2hex(random_bytes(16));
header('X-Request-Id: '.$requestId);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($path === '/api/v1/health' && $method === 'GET') {
    // Liveness only: no credentials, runtime version, paths or DB dependency details.
    echo json_encode(['status'=>'ok', 'stage'=>'foundation', 'request_id'=>$requestId], JSON_THROW_ON_ERROR);
    exit;
}
http_response_code(404);
echo json_encode(['error'=>['code'=>'NOT_FOUND', 'message'=>'Endpoint is not available.', 'request_id'=>$requestId, 'details'=>[]]], JSON_THROW_ON_ERROR);
