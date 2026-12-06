<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Usage : ->middleware('role:ouvrier,livreur') ; l'admin passe toujours. */
class ExigeRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (! $user || $user->actif === false || ! $user->aRole(...$roles)) {
            return response()->json(['message' => 'Accès refusé pour votre rôle.'], 403);
        }

        return $next($request);
    }
}
