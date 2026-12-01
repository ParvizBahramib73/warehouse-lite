<?php
declare(strict_types=1);

use Anbar\Http\Application;

require dirname(__DIR__).'/bootstrap.php';

ini_set('display_errors', '0');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$body = $method === 'POST' ? file_get_contents('php://input', false, null, 0, Application::MAX_BODY + 1) : '';
$response = (new Application())->handle($method, is_string($path) ? $path : '', $_SERVER, $_COOKIE, $body ?: '');

http_response_code($response['status']);
foreach ($response['headers'] as $name => $value) {
    header($name.': '.$value);
}
if ($response['body'] !== null) {
    echo json_encode($response['body'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
}
