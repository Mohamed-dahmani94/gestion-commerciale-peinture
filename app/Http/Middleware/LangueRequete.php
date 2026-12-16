<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Langue des messages d'erreur : celle de l'écran (en-tête Accept-Language envoyé par l'app), français par défaut. */
class LangueRequete
{
    public function handle(Request $request, Closure $next): Response
    {
        $langue = strtolower(substr((string) $request->header('Accept-Language'), 0, 2));
        app()->setLocale($langue === 'ar' ? 'ar' : 'fr');

        return $next($request);
    }
}
