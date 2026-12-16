<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/login');

        // Detrás de un proxy (Nginx/Cloudflare con el dominio): confiar en X-Forwarded-*
        // para que Laravel sepa que la petición original llegó por HTTPS y con qué host.
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'app.aliada' => \App\Http\Middleware\AutenticarAppAliada::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // La API de apps aliadas siempre responde JSON, aunque no pidan Accept: application/json
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/v1/*') || $request->expectsJson());
    })->create();
