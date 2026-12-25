<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use BillMaster\Core\App;
use BillMaster\Core\Env;
use BillMaster\Core\Request;

Env::load();

// Security & CORS headers
$allowedOrigins = array_map('trim', explode(',', Env::get('CORS_ALLOWED_ORIGINS', '*') ?? '*'));
$origin = $_SERVER['HTTP_ORIGIN'] ?? '*';
if (in_array('*', $allowedOrigins, true) || in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . ($origin !== '' ? $origin : '*'));
}
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Business-Id, X-Requested-With');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

$request = Request::capture();
$router = App::buildRouter();
$response = $router->dispatch($request);
$response->send();
