<?php

use App\Core\Cache\PageCacheServer;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

require __DIR__.'/../app/Core/Cache/PageCacheServer.php';

if (PageCacheServer::serve(dirname(__DIR__))) {
    return;
}

require __DIR__.'/../vendor/autoload.php';

/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$request = Request::capture();

if (PageCacheServer::$refreshing) {
    $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
    $kernel->terminate($request, $kernel->handle($request));

    return;
}

$app->handleRequest($request);
