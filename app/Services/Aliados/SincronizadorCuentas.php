<?php

namespace App\Services\Aliados;

use App\Models\AppAliada;
use App\Models\Cliente;
use App\Models\CuentaAliada;
use App\Models\EventoAliado;
use App\Models\ServicioContratado;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Calcula el estado de la cuenta de un RUC en una app aliada, lo compara con el último
 * informado y, si cambió, sube la versión y deja un aviso (webhook) para entregar.
 */
class SincronizadorCuentas
{
    /** Pares app/cliente que esperan a que termine la transacción en curso */
    private static array $pendientes = [];

    /** Avisos creados desde la última entrega */
    private static bool $hayAvisos = false;

    /**
     * Estado actual para la app, con su versión. null si el cliente no tiene servicios conectados a ella.
     */
    public function sincronizar(AppAliada $app, Cliente $cliente, ?CarbonInterface $ahora = null): ?array
    {
        $servicios = ServicioContratado::with('catalogoServicio')
            ->where('app_aliada_id', $app->id)
            ->where('cliente_id', $cliente->id)
            ->orderBy('id')
            ->get();

        $estado = EstadoAcceso::deCuenta($servicios, $ahora);
        if ($estado === null) {
            return null;
        }

        $datos = PresentadorCuenta::datos($cliente, $estado);
        $huella = PresentadorCuenta::huella($datos);

        return DB::transaction(function () use ($app, $cliente, $datos, $huella) {
            $cuenta = CuentaAliada::where('app_aliada_id', $app->id)
                ->where('cliente_id', $cliente->id)
                ->lockForUpdate()
                ->first();

            $evento = null;

            if (!$cuenta) {
                $cuenta = new CuentaAliada(['app_aliada_id' => $app->id, 'cliente_id' => $cliente->id, 'version' => 1]);
                $evento = self::eventoPara(null, $datos);
            } elseif ($cuenta->huella !== $huella) {
                $evento = self::eventoPara($cuenta, $datos);
                $cuenta->version++;
            }

            if ($evento) {
                $cuenta->fill([
                    'estado' => $datos['estado'],
                    'acceso' => $datos['acceso'],
                    'huella' => $huella,
                    'datos' => $datos,
                ]);
                $cuenta->actualizado_en = now();
                $cuenta->save();
            }

            $datos['version'] = $cuenta->version;
            $datos['actualizado_en'] = $cuenta->actualizado_en?->toIso8601String();

            if ($evento && $app->activo && $app->webhook_url) {
                EventoAliado::create([
                    'uid' => 'evt_' . strtolower((string) Str::ulid()),
                    'app_aliada_id' => $app->id,
                    'cuenta_aliada_id' => $cuenta->id,
                    'evento' => $evento,
                    'datos' => $datos,
                    'estado' => EventoAliado::PENDIENTE,
                    'proximo_intento_en' => now(),
                ]);
                self::$hayAvisos = true;
            }

            return $datos;
        });
    }

    /** Qué pasó con la cuenta, para el nombre del aviso */
    public static function eventoPara(?CuentaAliada $anterior, array $datos): string
    {
        if ($anterior && $anterior->acceso === EstadoAcceso::BLOQUEADO && $datos['acceso'] === EstadoAcceso::PERMITIDO) {
            return 'cuenta.reactivada';
        }

        if ($anterior && $anterior->estado === $datos['estado']) {
            return 'cuenta.actualizada';
        }

        return match ($datos['estado']) {
            EstadoAcceso::POR_VENCER => 'cuenta.por_vencer',
            EstadoAcceso::VENCIDO => 'cuenta.vencida',
            EstadoAcceso::CORTADO => 'cuenta.cortada',
            EstadoAcceso::BAJA => 'cuenta.baja',
            default => 'cuenta.al_dia',
        };
    }

    /**
     * Pide sincronizar una cuenta cuando termine la transacción en curso (al registrar un pago,
     * editar o dar de baja un servicio). Si algo falla, se registra y lo corrige la sincronización
     * programada: nunca interrumpe la operación que lo pidió.
     */
    public static function programar(?int $appId, ?int $clienteId): void
    {
        if (!$appId || !$clienteId) {
            return;
        }

        $vacio = self::$pendientes === [];
        self::$pendientes["{$appId}:{$clienteId}"] = [$appId, $clienteId];

        if ($vacio) {
            DB::afterCommit(fn () => self::ejecutarPendientes());
        }
    }

    public static function ejecutarPendientes(): void
    {
        $pares = self::$pendientes;
        self::$pendientes = [];
        $sincronizador = app(self::class);

        foreach ($pares as [$appId, $clienteId]) {
            try {
                $app = AppAliada::find($appId);
                $cliente = Cliente::find($clienteId);
                if ($app && $cliente) {
                    $sincronizador->sincronizar($app, $cliente);
                }
            } catch (Throwable $e) {
                Log::error('No se pudo sincronizar la cuenta con la app aliada', [
                    'app_aliada_id' => $appId, 'cliente_id' => $clienteId, 'error' => $e->getMessage(),
                ]);
            }
        }

        self::entregarSiHayAvisos();
    }

    /** Entrega los avisos nuevos al terminar la petición, sin esperar a la tarea programada */
    public static function entregarSiHayAvisos(): void
    {
        if (!self::$hayAvisos) {
            return;
        }
        self::$hayAvisos = false;

        dispatch(function () {
            try {
                app(EntregadorAvisos::class)->entregarPendientes();
            } catch (Throwable $e) {
                Log::error('No se pudieron entregar los avisos a las apps aliadas', ['error' => $e->getMessage()]);
            }
        })->afterResponse();
    }
}
