<?php

declare(strict_types=1);

/**
 * Router para el servidor embebido de PHP:
 * php -S 0.0.0.0:8000 -t public public/router.php
 */
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$publicFile = __DIR__ . $uriPath;

if ($uriPath !== '/' && is_file($publicFile)) {
    return false;
}

if (str_starts_with($uriPath, '/api')) {
    require __DIR__ . '/api/index.php';
    return true;
}

require __DIR__ . '/index.php';
return true;
