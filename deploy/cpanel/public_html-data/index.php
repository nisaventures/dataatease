<?php

/*
 * Data At Ease: web entry point for jaymintransport.com/data.
 *
 * This folder (public_html/data) holds only the public files. The
 * application itself lives in dataatease-app, next to public_html in your
 * cPanel home folder:
 *
 *   /home/<account>/dataatease-app      the application (with .env)
 *   /home/<account>/public_html/data    this file, .htaccess and assets/
 */

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$appPath = dirname(__DIR__, 2).'/dataatease-app';

if (! is_file($appPath.'/vendor/autoload.php')) {
    http_response_code(500);
    exit('Data At Ease: the application folder was not found at '.htmlspecialchars($appPath).'. Upload dataatease-app next to public_html.');
}

// Maintenance mode (php artisan down).
if (file_exists($maintenance = $appPath.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $appPath.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $appPath.'/bootstrap/app.php';

// Public files (assets/) are served from this folder.
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
