<?php

namespace App\Http\Middleware;

use App\Models\AppAliada;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Identifica a la app aliada por su llave (Authorization: Bearer <llave>) */
class AutenticarAppAliada
{
    public function handle(Request $request, Closure $next): Response
    {
        $app = AppAliada::porLlave($request->bearerToken());

        if (!$app) {
            return response()->json([
                'error' => 'no_autorizado',
                'mensaje' => 'Llave de API inválida o revocada.',
            ], 401, [], JSON_UNESCAPED_UNICODE);
        }

        $request->attributes->set('app_aliada', $app);

        return $next($request);
    }
}
