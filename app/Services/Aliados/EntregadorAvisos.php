<?php

namespace App\Services\Aliados;

use App\Models\EventoAliado;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Entrega los avisos (webhooks) a las apps aliadas: POST firmado con HMAC-SHA256.
 * Si la app no responde 2xx, se reintenta a los 1 min, 5 min, 30 min, 2 h, 6 h y 24 h.
 */
class EntregadorAvisos
{
    /** Minutos de espera antes de cada reintento */
    public const ESPERAS = [1, 5, 30, 120, 360, 1440];

    public const TIEMPO_LIMITE = 10;

    /** @return array{entregados: int, reintentar: int, fallidos: int} */
    public function entregarPendientes(int $limite = 50): array
    {
        $resumen = ['entregados' => 0, 'reintentar' => 0, 'fallidos' => 0];

        $eventos = EventoAliado::with('app')
            ->where('estado', EventoAliado::PENDIENTE)
            ->where('proximo_intento_en', '<=', now())
            ->orderBy('id')
            ->limit($limite)
            ->get();

        foreach ($eventos as $evento) {
            // Reservar el aviso: si otro proceso lo tomó primero, no se envía dos veces
            $reservado = EventoAliado::whereKey($evento->id)
                ->where('estado', EventoAliado::PENDIENTE)
                ->where('proximo_intento_en', '<=', now())
                ->update(['proximo_intento_en' => now()->addMinutes(2)]);

            if (!$reservado) {
                continue;
            }

            $resultado = $this->entregar($evento);
            $resumen[$resultado]++;
        }

        return $resumen;
    }

    /** @return 'entregados'|'reintentar'|'fallidos' */
    public function entregar(EventoAliado $evento): string
    {
        $app = $evento->app;

        if (!$app || !$app->activo || !$app->webhook_url || !$app->webhook_secreto) {
            $evento->update([
                'estado' => EventoAliado::FALLIDO,
                'ultimo_error' => 'La app está desactivada o no tiene URL de avisos',
            ]);

            return 'fallidos';
        }

        $cuerpo = json_encode([
            'id' => $evento->uid,
            'evento' => $evento->evento,
            'enviado_en' => now()->toIso8601String(),
            'cuenta' => $evento->datos,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $t = time();
        $error = null;
        $codigo = null;

        try {
            $respuesta = Http::timeout(self::TIEMPO_LIMITE)
                ->withHeaders([
                    'X-Imaginatics-Firma' => self::firma($cuerpo, $app->webhook_secreto, $t),
                    'X-Imaginatics-Evento' => $evento->evento,
                    'User-Agent' => 'Imaginatics-Avisos/1',
                ])
                ->withBody($cuerpo, 'application/json')
                ->post($app->webhook_url);

            $codigo = $respuesta->status();
            if ($respuesta->successful()) {
                $evento->update([
                    'estado' => EventoAliado::ENTREGADO,
                    'intentos' => $evento->intentos + 1,
                    'entregado_en' => now(),
                    'ultima_respuesta' => $codigo,
                    'ultimo_error' => null,
                ]);

                return 'entregados';
            }

            $error = "La app respondió HTTP {$codigo}";
        } catch (Throwable $e) {
            $error = mb_substr('Sin respuesta: ' . $e->getMessage(), 0, 500);
        }

        $intentos = $evento->intentos + 1;
        $espera = self::ESPERAS[$intentos - 1] ?? null;

        $evento->update([
            'intentos' => $intentos,
            'ultima_respuesta' => $codigo,
            'ultimo_error' => $error,
            'estado' => $espera === null ? EventoAliado::FALLIDO : EventoAliado::PENDIENTE,
            'proximo_intento_en' => $espera === null ? null : now()->addMinutes($espera),
        ]);

        return $espera === null ? 'fallidos' : 'reintentar';
    }

    /** "t=<segundos unix>,v1=<HMAC-SHA256 hex de '<t>.<cuerpo>'>" */
    public static function firma(string $cuerpo, string $secreto, int $t): string
    {
        return "t={$t},v1=" . hash_hmac('sha256', "{$t}.{$cuerpo}", $secreto);
    }
}
