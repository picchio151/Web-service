<?php
declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

use MeteoService\Middleware\AuthMiddleware;
use MeteoService\Middleware\RateLimitMiddleware;
use MeteoService\Controller\WeatherController;
use MeteoService\Controller\HealthController;
use MeteoService\Controller\AuthController;
use MeteoService\Logger\RequestLogger;

// Carica variabili d'ambiente da .env
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();

// Header CORS e JSON di default
header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri    = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$uri    = rtrim($uri, '/');

$start = microtime(true);

try {
    // Routing
    switch (true) {

        // ---- Endpoint pubblico ----
        case $method === 'GET' && $uri === '/health':
            $controller = new HealthController();
            $response   = $controller->handle();
            break;

        // ---- Generazione API key ----
        case $method === 'POST' && $uri === '/auth/key':
            $controller = new AuthController();
            $response   = $controller->handle();
            break;

        // ---- Endpoint protetti ----
        case $method === 'GET' && $uri === '/weather/current':
            AuthMiddleware::check();
            RateLimitMiddleware::check();
            $controller = new WeatherController();
            $response   = $controller->current();
            break;

        case $method === 'GET' && $uri === '/weather/forecast':
            AuthMiddleware::check();
            RateLimitMiddleware::check();
            $controller = new WeatherController();
            $response   = $controller->forecast();
            break;

        default:
            http_response_code(404);
            $response = ['status' => 'error', 'code' => 404, 'message' => 'Endpoint non trovato.'];
    }

} catch (\MeteoService\Exception\AuthException $e) {
    http_response_code(401);
    $response = ['status' => 'error', 'code' => 401, 'message' => $e->getMessage()];

} catch (\MeteoService\Exception\ValidationException $e) {
    http_response_code(400);
    $response = ['status' => 'error', 'code' => 400, 'message' => $e->getMessage()];

} catch (\MeteoService\Exception\NotFoundException $e) {
    http_response_code(404);
    $response = ['status' => 'error', 'code' => 404, 'message' => $e->getMessage()];

} catch (\MeteoService\Exception\RateLimitException $e) {
    http_response_code(429);
    $response = ['status' => 'error', 'code' => 429, 'message' => $e->getMessage()];

} catch (\MeteoService\Exception\ServiceUnavailableException $e) {
    http_response_code(503);
    $response = ['status' => 'error', 'code' => 503, 'message' => $e->getMessage()];

} catch (\Throwable $e) {
    http_response_code(500);
    $response = ['status' => 'error', 'code' => 500, 'message' => 'Errore interno del server.'];
    error_log($e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
}

// Logging della richiesta
$duration = (int) round((microtime(true) - $start) * 1000);
RequestLogger::log(
    ip:       $_SERVER['REMOTE_ADDR'] ?? 'unknown',
    endpoint: $uri,
    method:   $method,
    status:   http_response_code(),
    duration: $duration
);

echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
