<?php

namespace App\Console\Commands;

use App\Models\AppAliada;
use App\Models\Cliente;
use App\Models\ServicioContratado;
use App\Services\Aliados\EntregadorAvisos;
use App\Services\Aliados\SincronizadorCuentas;
use Illuminate\Console\Command;
use Throwable;

/**
 * Revisa todas las cuentas conectadas: los cambios que dependen solo del paso del tiempo
 * (por vencer, vencido, corte a las 10:00) se detectan aquí y se avisan a las apps.
 */
class SincronizarAliados extends Command
{
    protected $signature = 'aliados:sincronizar';

    protected $description = 'Recalcula el estado de las cuentas conectadas a apps aliadas y crea los avisos de los cambios';

    public function handle(SincronizadorCuentas $sincronizador, EntregadorAvisos $entregador): int
    {
        $revisadas = 0;
        $errores = 0;

        foreach (AppAliada::where('activo', true)->get() as $app) {
            $clientes = ServicioContratado::where('app_aliada_id', $app->id)->distinct()->pluck('cliente_id');

            foreach (Cliente::whereIn('id', $clientes)->get() as $cliente) {
                try {
                    $sincronizador->sincronizar($app, $cliente);
                    $revisadas++;
                } catch (Throwable $e) {
                    $errores++;
                    $this->error("{$app->nombre} / {$cliente->ruc}: {$e->getMessage()}");
                    report($e);
                }
            }
        }

        $entregas = $entregador->entregarPendientes();
        $this->info("Cuentas revisadas: {$revisadas}. Errores: {$errores}. Avisos entregados: {$entregas['entregados']}, por reintentar: {$entregas['reintentar']}, fallidos: {$entregas['fallidos']}.");

        return $errores ? self::FAILURE : self::SUCCESS;
    }
}
