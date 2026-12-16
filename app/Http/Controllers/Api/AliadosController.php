<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Services\Aliados\SincronizadorCuentas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API para apps aliadas: contrato "Integración con apps aliadas", versión 1 */
class AliadosController extends Controller
{
    public function cuenta(Request $request, string $ruc, SincronizadorCuentas $sincronizador): JsonResponse
    {
        $app = $request->attributes->get('app_aliada');
        $cliente = preg_match('/^\d{8,11}$/', $ruc) ? Cliente::where('ruc', $ruc)->first() : null;

        $datos = $cliente ? $sincronizador->sincronizar($app, $cliente) : null;
        SincronizadorCuentas::entregarSiHayAvisos();

        if ($datos === null) {
            return response()->json([
                'error' => 'cuenta_no_encontrada',
                'mensaje' => 'El RUC no tiene servicios conectados a esta app.',
            ], 404, [], JSON_UNESCAPED_UNICODE);
        }

        return response()->json($datos, 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
