<?php

use App\Autoloader;
use App\Request;
use App\Response;

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require __DIR__ . '/../src/Autoloader.php';
(new Autoloader(__DIR__ . '/../src'))->register();

$request = Request::capture();

try {
    $router = require __DIR__ . '/../src/bootstrap.php';
    $response = $router->dispatch($request);
} catch (Throwable $e) {
    error_log('[askonaTest] ' . $e);
    $response = Response::json(['error' => ['code' => 'internal_error', 'message' => 'Внутренняя ошибка сервера']], 500);
}

$response->send();
