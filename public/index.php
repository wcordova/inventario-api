<?php

use Illuminate\Http\Request;

// Evita que notices/warnings/deprecations de PHP se impriman en el body de la
// respuesta (rompe JSON responses bajo `php artisan serve`, cuyo SAPI cli-server
// no soporta el valor "STDOUT" de display_errors y cae a comportamiento inline).
ini_set('display_errors', '0');
ini_set('log_errors', '1');

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
(require_once __DIR__.'/../bootstrap/app.php')
    ->handleRequest(Request::capture());
