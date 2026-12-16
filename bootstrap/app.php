<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['role' => \App\Http\Middleware\ExigeRole::class]);
        // Messages d'erreur dans la langue de l'écran (français ou arabe)
        $middleware->api(prepend: [\App\Http\Middleware\LangueRequete::class]);
        // Derrière le proxy HTTPS de l'hébergeur (Render, Nginx...) : garder https dans les URL
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(fn (\App\Exceptions\RegleMetier $e) => response()->json(['message' => $e->getMessage()], 422));
    })->create();
