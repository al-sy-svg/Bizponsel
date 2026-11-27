<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Maintenance mode...
if (file_exists($maintenance = __DIR__ . '/catalog-be/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Composer autoloader + bootstrap Laravel (pola api/index.php, keputusan F2 #2 opsi i)...
require __DIR__ . '/catalog-be/vendor/autoload.php';

/** @var Application $app */
$app = require_once __DIR__ . '/catalog-be/bootstrap/app.php';

$app->handleRequest(Request::capture());
