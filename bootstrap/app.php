<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Railway usa proxies con IP variable; en producción respeta X-Forwarded-Proto para detectar HTTPS.
        // En desarrollo local se conserva la confianza limitada a loopback.
        $middleware->trustProxies(
            at: env(
                'TRUSTED_PROXIES',
                env('APP_ENV') === 'production' ? '*' : '127.0.0.1,::1',
            ),
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
