<?php

use App\Http\Middleware\RequestActivityLogger;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            SecurityHeadersMiddleware::class,
            RequestActivityLogger::class,
        ]);

        $middleware->alias([
            'role' => RoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->reportable(function (Throwable $exception): void {
            try {
                Log::channel('redis')->error('app.unhandled_exception', [
                    'exception' => get_class($exception),
                    'message' => $exception->getMessage(),
                    'file' => basename($exception->getFile()),
                    'line' => $exception->getLine(),
                ]);
            } catch (Throwable) {
                // Never break exception handling if logger fails
            }
        });
    })->create();
