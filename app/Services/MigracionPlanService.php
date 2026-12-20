<?php

namespace App\Services;

use App\Models\CatalogoServicio;
use App\Models\PagoAplicacion;
use App\Models\ServicioContratado;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cambio de plan (p. ej. de mensual a anual): cierra el contrato actual y abre uno nuevo.
 *
 * El plan nuevo empieza donde termina lo ya cubierto, sin prorrateo:
 *  - Adelantado: lo cubierto llega hasta su vencimiento. Si ya pasó, el plan nuevo cuenta desde
 *    ahí, así que no queda ningún periodo sin cobrar.
 *  - Al vencer: el vencimiento es el cobro del periodo en uso. Si ese periodo aún no se paga hay
 *    que cobrarlo antes o confirmar que no se cobrará; con cobros ya vencidos no se migra.
 */
class MigracionPlanService
{
    /** Nada que cobrar antes de migrar */
    public const LIBRE = 'libre';

    /** El periodo en uso (al vencer) no figura pagado: requiere confirmación */
    public const POR_CONFIRMAR = 'por_confirmar';

    /** Tiene cobros vencidos: primero se pagan */
    public const CON_DEUDA = 'con_deuda';

    /**
     * Situación del servicio y fecha de vencimiento sugerida por modalidad y periodo.
     *
     * @return array{situacion: string, cubierto_hasta: string, inicio: string, saldo: string, abono: string, fechas: array<string, array<string, string>>}
     */
    public function preparar(ServicioContratado $servicio): array
    {
        $hoy = Carbon::now('America/Lima')->format('Y-m-d');
        $vence = $servicio->fecha_vencimiento?->format('Y-m-d') ?? $hoy;
        $situacion = self::LIBRE;
        $cubierto = $vence;

        if (!$servicio->esAdelantado() && $servicio->fecha_vencimiento && (float) $servicio->precio > 0) {
            if (!$servicio->auto_renovacion) {
                // Al pagarse no avanza de fecha: no se puede saber si ya está cobrado
                $situacion = self::POR_CONFIRMAR;
            } elseif ($vence < $hoy) {
                $situacion = self::CON_DEUDA;
            } else {
                $pagadoHasta = $this->vencimientoPrevio($servicio, $vence);
                if ($pagadoHasta >= $hoy) {
                    $cubierto = $pagadoHasta; // el periodo en uso ya se pagó
                } else {
                    $situacion = self::POR_CONFIRMAR;
                }
            }
        }

        // Adelantado que nunca pagó: su vencimiento es el primer día, no el último cubierto
        $sinEmpezar = $servicio->esperaPrimerPago();
        $inicio = $sinEmpezar ? $vence : Carbon::parse($cubierto)->addDay()->format('Y-m-d');

        $fechas = [];
        foreach (array_keys(ReporteFinancieroService::MESES_POR_PERIODO) as $periodo) {
            $fechas[ServicioContratado::MODALIDAD_ADELANTADO][$periodo] = $cubierto;
            $fechas[ServicioContratado::MODALIDAD_VENCIDO][$periodo] = $sinEmpezar
                ? PagoService::finPrimerPeriodo($vence, $periodo)
                : PagoService::siguienteVencimiento($cubierto, $periodo);
        }

        $abono = PagoService::aCentimos($servicio->monto_abonado);

        return [
            'situacion' => $situacion,
            'cubierto_hasta' => $cubierto,
            'inicio' => $inicio,
            'saldo' => PagoService::aDecimal(max(0, PagoService::aCentimos($servicio->precio) - $abono)),
            'abono' => PagoService::aDecimal($abono),
            'fechas' => $fechas,
        ];
    }

    /**
     * @param  array  $datos  nuevo_servicio_id, precio, moneda, periodo_facturacion, modalidad_cobro,
     *                        fecha_vencimiento, motivo_migracion, generar_orden_inmediata, sin_cobrar_periodo
     */
    public function migrar(ServicioContratado $servicio, array $datos, string $nombreUsuario, string $usuario): ServicioContratado
    {
        return DB::transaction(function () use ($servicio, $datos, $nombreUsuario, $usuario) {
            // Bloqueado para que un pago simultáneo no quede en el contrato que se cierra
            $servicio = ServicioContratado::with('catalogoServicio')->whereKey($servicio->id)->lockForUpdate()->firstOrFail();
            $previa = $this->preparar($servicio);
            $this->validar($servicio, $datos, $previa);

            $plan = CatalogoServicio::findOrFail($datos['nuevo_servicio_id']);
            $planAnterior = $servicio->catalogoServicio->nombre ?? 'Servicio';
            $motivo = $datos['motivo_migracion'] ?? null;
            $fecha = Carbon::parse($datos['fecha_vencimiento'])->format('Y-m-d');

            // En un adelantado, inicio = vencimiento significa "aún no empieza". En los demás casos
            // el periodo que se va a pagar empieza al día siguiente del último cubierto.
            $inicio = $previa['inicio'];
            if ($datos['modalidad_cobro'] === ServicioContratado::MODALIDAD_ADELANTADO && $fecha !== $inicio) {
                $inicio = Carbon::parse($fecha)->addDay()->format('Y-m-d');
            }

            $configuracion = [
                'migrado_desde' => [
                    'servicio_contratado_id' => $servicio->id,
                    'servicio_nombre' => $planAnterior,
                    'fecha_migracion' => now()->format('Y-m-d H:i:s'),
                    'usuario' => $nombreUsuario,
                    'motivo' => $motivo ?: 'Cambio de plan',
                    'abono_trasladado' => $previa['abono'],
                    'periodo_sin_cobrar' => $previa['situacion'] === self::POR_CONFIRMAR,
                ],
            ];
            if (!empty($datos['generar_orden_inmediata'])) {
                $configuracion['envio_inmediato'] = true;
                $configuracion['fecha_solicitud_envio'] = now()->format('Y-m-d H:i:s');
            }

            // La prórroga por abono sigue valiendo si el vencimiento es el mismo
            $conservaProrroga = $servicio->prorroga_vencimiento?->format('Y-m-d') === $fecha;

            $nuevo = ServicioContratado::create([
                'cliente_id' => $servicio->cliente_id,
                'servicio_id' => $plan->id,
                'precio' => $datos['precio'],
                'monto_abonado' => $previa['abono'],
                'moneda' => $datos['moneda'],
                'periodo_facturacion' => $datos['periodo_facturacion'],
                'modalidad_cobro' => $datos['modalidad_cobro'],
                'app_aliada_id' => $servicio->app_aliada_id,
                'prorroga_hasta' => $conservaProrroga ? $servicio->prorroga_hasta : null,
                'prorroga_vencimiento' => $conservaProrroga ? $servicio->prorroga_vencimiento : null,
                'prorroga_pago_id' => $conservaProrroga ? $servicio->prorroga_pago_id : null,
                'fecha_inicio' => $inicio,
                'fecha_vencimiento' => $fecha,
                'fecha_proximo_pago' => $fecha,
                'estado' => 'activo',
                'auto_renovacion' => $servicio->auto_renovacion,
                'notas' => "Migrado desde: {$planAnterior} (ID: {$servicio->id})",
                'usuario_creacion' => $usuario,
                'configuracion' => $configuracion,
            ]);

            // El abono pasa al contrato nuevo: en el anterior queda en cero para no contarlo dos veces
            $servicio->update([
                'estado' => 'suspendido',
                'motivo_suspension' => "Migrado a: {$plan->nombre}" . ($motivo ? " - {$motivo}" : '') . ' (' . now()->format('d/m/Y') . ')',
                'monto_abonado' => '0.00',
            ]);

            return $nuevo;
        });
    }

    private function validar(ServicioContratado $servicio, array $datos, array $previa): void
    {
        $error = fn (string $mensaje) => throw ValidationException::withMessages(['migracion' => $mensaje]);

        if ($servicio->estado !== 'activo') {
            $error('Solo se pueden migrar servicios activos');
        }
        if ($previa['situacion'] === self::CON_DEUDA) {
            $error('El servicio tiene cobros vencidos sin pagar. Registre primero esos pagos y luego cambie el plan.');
        }
        if ($previa['situacion'] === self::POR_CONFIRMAR && empty($datos['sin_cobrar_periodo'])) {
            $error('El periodo en uso no figura pagado. Registre primero ese pago o confirme que no queda nada por cobrar.');
        }

        $abono = PagoService::aCentimos($previa['abono']);
        if ($abono > 0 && $datos['moneda'] !== $servicio->moneda) {
            $error("El servicio tiene un abono de {$servicio->moneda} {$previa['abono']}: el plan nuevo debe quedar en la misma moneda.");
        }
        if ($abono > 0 && $abono >= PagoService::aCentimos($datos['precio'])) {
            $error("El abono de {$servicio->moneda} {$previa['abono']} cubre todo el precio del plan nuevo. Revise el precio o el abono antes de migrar.");
        }
    }

    /** Vencimiento anterior al actual: el del último pago si lo generó; si no, un periodo menos */
    private function vencimientoPrevio(ServicioContratado $servicio, string $vence): string
    {
        $ultima = PagoAplicacion::where('servicio_contratado_id', $servicio->id)
            ->whereHas('pago', fn ($q) => $q->vigentes())
            ->orderByDesc('id')
            ->first();

        if ($ultima && (int) $ultima->periodos_renovados === 1 && $ultima->fecha_vencimiento_anterior
            && $ultima->fecha_vencimiento_nueva?->format('Y-m-d') === $vence) {
            return Carbon::parse($ultima->fecha_vencimiento_anterior)->format('Y-m-d');
        }

        return PagoService::vencimientoAnterior($vence, $servicio->periodo_facturacion);
    }
}
