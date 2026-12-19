<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

// Keep credentials outside OneDrive for Windows checkouts that opt in.
if (PHP_OS_FAMILY === 'Windows' && ($local = getenv('LOCALAPPDATA')) && ! is_file($app->basePath('.env'))) {
    $directory = $local.'/DirtCheapTrashCanLiners/'.substr(hash('sha256', $app->basePath()), 0, 16);

    if (is_file($directory.'/.env')) {
        $app->useEnvironmentPath($directory);
    }
}

return $app;
