<?php

declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

use App\Controllers\AuthController;
use App\Controllers\DeviceController;
use App\Controllers\FileController;
use App\Controllers\LogController;
use App\Controllers\SessionController;
use App\Controllers\SignallingController;
use App\Controllers\TicketController;
use App\Controllers\TwoFactorController;
use App\Controllers\PrivacyController;
use App\Routing\Router;
use App\Support\Helpers;

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Permissions-Policy: camera=(), microphone=(), geolocation=()");
header("Content-Security-Policy: default-src 'self' https://cdn.jsdelivr.net; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; connect-src 'self' https://cdn.jsdelivr.net wss: https: stun: turn:; img-src 'self' data:; font-src 'self' https://cdn.jsdelivr.net; frame-ancestors 'none';");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$router = new Router();

$router->add('GET', '/', static function (): void {
    require __DIR__ . '/views/dashboard.php';
});

$router->add('POST', '/api/register', [AuthController::class, 'register']);
$router->add('POST', '/api/login', [AuthController::class, 'login']);
$router->add('POST', '/api/logout', [AuthController::class, 'logout']);
$router->add('GET', '/api/profile', [AuthController::class, 'profile']);

$router->add('POST', '/api/2fa/setup', [TwoFactorController::class, 'setup']);
$router->add('POST', '/api/2fa/enable', [TwoFactorController::class, 'enable']);
$router->add('POST', '/api/2fa/disable', [TwoFactorController::class, 'disable']);

$router->add('POST', '/api/devices/register', [DeviceController::class, 'register']);
$router->add('GET', '/api/devices', [DeviceController::class, 'list']);
$router->add('POST', '/api/devices/heartbeat', [DeviceController::class, 'heartbeat']);

$router->add('GET', '/api/tickets', [TicketController::class, 'list']);
$router->add('POST', '/api/tickets', [TicketController::class, 'create']);
$router->add('POST', '/api/tickets/{id}/status', [TicketController::class, 'updateStatus']);

$router->add('POST', '/api/sessions/start', [SessionController::class, 'start']);
$router->add('POST', '/api/sessions/{id}/end', [SessionController::class, 'end']);
$router->add('GET', '/api/sessions', [SessionController::class, 'list']);

$router->add('POST', '/api/signalling', [SignallingController::class, 'publish']);
$router->add('GET', '/api/signalling/{id}', [SignallingController::class, 'fetch']);
$router->add('POST', '/api/signalling/token', [SignallingController::class, 'issueToken']);
$router->add('POST', '/internal/signalling/token/consume', [SignallingController::class, 'consumeToken']);

$router->add('GET', '/api/logs/session/{id}', [LogController::class, 'sessionLogs']);

$router->add('POST', '/api/file/upload', [FileController::class, 'upload']);
$router->add('GET', '/api/file/{id}', [FileController::class, 'download']);

$router->add('GET', '/api/privacy/export', [PrivacyController::class, 'export']);
$router->add('DELETE', '/api/privacy/delete', [PrivacyController::class, 'delete']);

$router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
