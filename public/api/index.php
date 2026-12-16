<?php

declare(strict_types=1);

use App\Config\Database;
use App\Config\Env;
use App\Controllers\AssetController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\TicketController;
use App\Controllers\UserController;
use App\Utils\Response;

$baseDir = dirname(__DIR__, 2);
require_once $baseDir . '/vendor/autoload.php';

Env::load($baseDir);
ini_set('display_errors', '0');

// Captura global de excepciones para asegurar respuesta JSON limpia sin exponer trazas sensibles
set_exception_handler(static function (Throwable $e): never {
    $debug = Env::bool('APP_DEBUG', false);
    $message = $debug ? $e->getMessage() : 'Error interno del servidor.';
    Response::error($message, 500);
});

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// Normaliza el prefijo /api sin importar si esta en subcarpeta de XAMPP o en raiz
$apiPos = strpos($uriPath, '/api');
$route = $apiPos !== false ? substr($uriPath, $apiPos + 4) : $uriPath;
$route = '/' . trim($route, '/');

// Permite ?route=... como respaldo si mod_rewrite no estuviera activo
if ($route === '/' && !empty($_GET['route'])) {
    $route = '/' . trim((string)$_GET['route'], '/');
}

// Health check
if ($route === '/health' && $method === 'GET') {
    $mongoOk = Database::ping();
    Response::success([
        'api'     => 'ok',
        'mongodb' => $mongoOk ? 'connected' : 'disconnected',
        'php'     => PHP_VERSION,
    ], $mongoOk ? 'Sistema operativo' : 'API activa, MongoDB desconectado', $mongoOk ? 200 : 500);
}

// Auth
if ($route === '/auth/login' && $method === 'POST') {
    AuthController::login();
}
if ($route === '/auth/logout' && $method === 'POST') {
    AuthController::logout();
}
if ($route === '/auth/me' && $method === 'GET') {
    AuthController::me();
}

// Usuarios y Tecnicos
if ($route === '/usuarios' && $method === 'GET') {
    UserController::index();
}
if ($route === '/usuarios' && $method === 'POST') {
    UserController::store();
}
if (preg_match('#^/usuarios/([^/]+)$#', $route, $m) && in_array($method, ['PUT', 'PATCH'], true)) {
    UserController::update($m[1]);
}
if (preg_match('#^/usuarios/([^/]+)/estado$#', $route, $m) && $method === 'PATCH') {
    UserController::toggleActive($m[1]);
}

// Activos y QR
if ($route === '/activos' && $method === 'GET') {
    AssetController::index($baseDir);
}
if ($route === '/activos' && $method === 'POST') {
    AssetController::store($baseDir);
}
if (preg_match('#^/activos/([^/]+)/qr$#', $route, $m) && $method === 'GET') {
    AssetController::downloadQr($m[1], $baseDir);
}
if (preg_match('#^/activos/([^/]+)$#', $route, $m)) {
    if ($method === 'GET') {
        AssetController::show($m[1]);
    }
    if (in_array($method, ['PUT', 'PATCH'], true)) {
        AssetController::update($m[1], $baseDir);
    }
    if ($method === 'DELETE') {
        AssetController::destroy($m[1], $baseDir);
    }
}

// Tickets, SLA, Comentarios y PDF
if ($route === '/tickets' && $method === 'GET') {
    TicketController::index();
}
if ($route === '/tickets' && $method === 'POST') {
    TicketController::store();
}
if (preg_match('#^/tickets/([^/]+)/asignar$#', $route, $m) && in_array($method, ['PATCH', 'PUT'], true)) {
    TicketController::assign($m[1]);
}
if (preg_match('#^/tickets/([^/]+)/estado$#', $route, $m) && in_array($method, ['PATCH', 'PUT'], true)) {
    TicketController::changeStatus($m[1]);
}
if (preg_match('#^/tickets/([^/]+)/comentarios$#', $route, $m) && $method === 'POST') {
    TicketController::addComment($m[1]);
}
if (preg_match('#^/tickets/([^/]+)/pdf$#', $route, $m) && $method === 'GET') {
    TicketController::downloadPdf($m[1], $baseDir);
}
if (preg_match('#^/tickets/([^/]+)$#', $route, $m) && $method === 'GET') {
    TicketController::show($m[1]);
}

// Dashboard Analitico
if ($route === '/dashboard' && $method === 'GET') {
    DashboardController::index();
}

Response::error('Endpoint no encontrado.', 404, ['method' => $method, 'route' => $route]);
