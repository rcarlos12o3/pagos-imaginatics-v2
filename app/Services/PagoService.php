<?php

namespace App\Services;

use App\Models\HistorialPago;
use App\Models\PagoAplicacion;
use App\Models\ServicioContratado;
use App\Services\Aliados\EstadoAcceso;
use App\Support\Bitacora;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registro y anulación de pagos.
 *
 * Todos los cálculos de dinero se hacen en céntimos (enteros) para evitar
 * errores de redondeo de punto flotante.
 */
class PagoService
{
    /** Máximo de periodos que un solo pago puede adelantar en un servicio. */
    public const MAX_PERIODOS = 24;

    /**
     * Registra un pago y lo aplica a los servicios indicados.
     *
     * @param  array  $datos  Campos del pago (cliente_id, monto_pagado, fecha_pago, metodo_pago, ...)
     * @param  array<int|string, string|float>  $asignaciones  servicio_contratado_id => monto aplicado
     */
    public function registrar(array $datos, array $asignaciones, string $registradoPor): HistorialPago
    {
        return DB::transaction(function () use ($datos, $asignaciones, $registradoPor) {
            // Bloquear las filas de los servicios para que dos pagos simultáneos
            // no se pisen el abono acumulado.
            $servicios = ServicioContratado::with('catalogoServicio')
                ->whereIn('id', array_keys($asignaciones))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $this->validarAsignaciones($datos, $asignaciones, $servicios);

            // La moneda del pago es la de los servicios a los que se aplica
            // (validado: todos iguales). Sin servicios, la que se indicó en el formulario.
            $moneda = $servicios->isNotEmpty()
                ? $servicios->first()->moneda
                : ($datos['moneda'] ?? 'PEN');

            $pago = HistorialPago::create([
                'cliente_id' => $datos['cliente_id'],
                'monto_pagado' => $datos['monto_pagado'],
                'moneda' => $moneda,
                'fecha_pago' => $datos['fecha_pago'],
                'metodo_pago' => $datos['metodo_pago'],
                'numero_operacion' => $datos['numero_operacion'] ?? null,
                'banco' => $datos['banco'] ?? null,
                'observaciones' => $datos['observaciones'] ?? null,
                'registrado_por' => $registradoPor,
                'servicios_pagados' => array_map('intval', array_keys($asignaciones)),
                'estado' => HistorialPago::ESTADO_REGISTRADO,
                'idempotency_key' => $datos['idempotency_key'] ?? null,
            ]);

            Bitacora::conContexto("Por el pago #{$pago->id}", function () use ($asignaciones, $pago, $servicios, $datos) {
                foreach ($asignaciones as $servicioId => $monto) {
                    $this->aplicarAServicio($pago, $servicios[$servicioId], self::aCentimos($monto), $datos['fecha_pago']);
                }
            });

            return $pago;
        });
    }

    /**
     * Anula un pago y revierte exactamente su efecto sobre los servicios.
     *
     * @return string[] Advertencias para el usuario (p. ej. pagos antiguos sin detalle de aplicación).
     */
    public function anular(HistorialPago $pago, string $motivo, string $anuladoPor): array
    {
        return DB::transaction(function () use ($pago, $motivo, $anuladoPor) {
            $pago = HistorialPago::whereKey($pago->id)->lockForUpdate()->firstOrFail();

            if ($pago->estaAnulado()) {
                throw ValidationException::withMessages([
                    'pago' => "El pago #{$pago->id} ya está anulado.",
                ]);
            }

            $advertencias = [];
            $aplicaciones = $pago->aplicaciones()->orderByDesc('id')->get();

            // Aplicaciones reconstruidas (pagos del sistema anterior): son una deducción, no un
            // registro exacto del estado previo; no se revierte automáticamente con ellas.
            if ($aplicaciones->contains('reconstruida', true)) {
                $advertencias[] = "El pago #{$pago->id} se registró con el sistema anterior: revise manualmente el saldo y vencimiento de los servicios asociados (IDs: "
                    . $aplicaciones->pluck('servicio_contratado_id')->unique()->implode(', ') . ').';
                $aplicaciones = collect();
            }

            foreach ($aplicaciones as $aplicacion) {
                $servicio = ServicioContratado::with('catalogoServicio')
                    ->whereKey($aplicacion->servicio_contratado_id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $nombre = $this->nombreServicio($servicio);

                // Solo se puede revertir si este pago es el último aplicado al servicio
                $posterior = PagoAplicacion::where('servicio_contratado_id', $servicio->id)
                    ->where('id', '>', $aplicacion->id)
                    ->whereHas('pago', fn ($q) => $q->vigentes())
                    ->orderBy('id')
                    ->first();

                if ($posterior) {
                    throw ValidationException::withMessages([
                        'pago' => "No se puede anular: el servicio {$nombre} tiene un pago posterior (#{$posterior->pago_id}). Anule primero ese pago.",
                    ]);
                }

                // Si el servicio se editó a mano después del pago, revertir pisaría ese cambio
                $abonoCoincide = self::aCentimos($servicio->monto_abonado) === self::aCentimos($aplicacion->monto_abonado_nuevo);
                $fechaCoincide = $servicio->fecha_vencimiento?->format('Y-m-d') === $aplicacion->fecha_vencimiento_nueva?->format('Y-m-d');

                if (!$abonoCoincide || !$fechaCoincide) {
                    throw ValidationException::withMessages([
                        'pago' => "No se puede anular automáticamente: el servicio {$nombre} fue modificado después de este pago (vencimiento o abono). Ajuste el servicio manualmente y vuelva a intentar.",
                    ]);
                }

                $servicio->monto_abonado = $aplicacion->monto_abonado_anterior;
                $servicio->fecha_vencimiento = $aplicacion->fecha_vencimiento_anterior;
                $servicio->fecha_ultima_factura = $aplicacion->fecha_ultima_factura_anterior;
                if ((int) $servicio->prorroga_pago_id === (int) $pago->id) {
                    // La prórroga la dio este abono: se va con él
                    $servicio->prorroga_hasta = null;
                    $servicio->prorroga_vencimiento = null;
                    $servicio->prorroga_pago_id = null;
                }
                Bitacora::conContexto("Por la anulación del pago #{$pago->id}", fn () => $servicio->save());
            }

            if ($aplicaciones->isEmpty() && !$advertencias && !empty($pago->servicios_pagados)) {
                $advertencias[] = "El pago #{$pago->id} es anterior al control de aplicaciones: revise manualmente el saldo y vencimiento de los servicios asociados (IDs: "
                    . implode(', ', $pago->servicios_pagados) . ').';
            }

            $pago->update([
                'estado' => HistorialPago::ESTADO_ANULADO,
                'anulado_por' => $anuladoPor,
                'anulado_en' => now(),
                'motivo_anulacion' => $motivo,
            ]);

            return $advertencias;
        });
    }

    /**
     * Calcula la fecha de vencimiento siguiente según el periodo de facturación.
     */
    public static function siguienteVencimiento(string $fecha, ?string $periodo): string
    {
        $f = Carbon::parse($fecha);

        return (match ($periodo) {
            'trimestral' => $f->addMonthsNoOverflow(3),
            'semestral' => $f->addMonthsNoOverflow(6),
            'anual' => $f->addYearNoOverflow(),
            'trienal' => $f->addYearsNoOverflow(3),
            default => $f->addMonthNoOverflow(),
        })->format('Y-m-d');
    }

    /**
     * Fecha del cobro siguiente de un servicio.
     *
     * Un servicio adelantado que aún no paga su primer periodo tiene el cobro el día que
     * empieza (fecha_inicio); al pagarlo queda cubierto hasta el fin de ese primer periodo
     * (inicia 12/12 → cubierto hasta 11/01), igual que la fecha que sugiere el formulario.
     * Desde ahí, y en los servicios al vencer, cada periodo suma su duración.
     */
    public static function siguienteCobro(ServicioContratado $servicio, string $fecha): string
    {
        $inicio = $servicio->fecha_inicio?->format('Y-m-d');

        if ($servicio->esAdelantado() && $inicio === Carbon::parse($fecha)->format('Y-m-d')) {
            return self::finPrimerPeriodo($inicio, $servicio->periodo_facturacion);
        }

        return self::siguienteVencimiento($fecha, $servicio->periodo_facturacion);
    }

    /**
     * Último día del primer periodo: el día anterior al mismo día del mes destino
     * (06/10 → 05/11). Si ese día no existe en el mes destino se usa su último día;
     * si inicia el día 1, el último día del mes anterior al destino.
     */
    public static function finPrimerPeriodo(string $inicio, ?string $periodo): string
    {
        $f = Carbon::parse($inicio);
        $meses = ReporteFinancieroService::MESES_POR_PERIODO[$periodo] ?? 1;
        $destino = $f->copy()->startOfMonth()->addMonths($meses);

        if ($f->day === 1) {
            return $destino->subDay()->format('Y-m-d');
        }

        return $destino->day(min($f->day - 1, $destino->daysInMonth))->format('Y-m-d');
    }

    /** Inverso de siguienteVencimiento: el vencimiento un periodo antes */
    public static function vencimientoAnterior(string $fecha, ?string $periodo): string
    {
        $f = Carbon::parse($fecha);

        return (match ($periodo) {
            'trimestral' => $f->subMonthsNoOverflow(3),
            'semestral' => $f->subMonthsNoOverflow(6),
            'anual' => $f->subYearNoOverflow(),
            'trienal' => $f->subYearsNoOverflow(3),
            default => $f->subMonthNoOverflow(),
        })->format('Y-m-d');
    }

    public static function aCentimos(string|int|float|null $monto): int
    {
        return (int) round(((float) $monto) * 100);
    }

    public static function aDecimal(int $centimos): string
    {
        return number_format($centimos / 100, 2, '.', '');
    }

    private function validarAsignaciones(array $datos, array $asignaciones, $servicios): void
    {
        $errores = [];
        $monedas = [];
        $total = 0;

        foreach ($asignaciones as $servicioId => $monto) {
            $servicio = $servicios[$servicioId] ?? null;

            if (!$servicio || (int) $servicio->cliente_id !== (int) $datos['cliente_id']) {
                $errores[] = "El servicio #{$servicioId} no pertenece al cliente del pago.";
                continue;
            }

            $centimos = self::aCentimos($monto);
            $total += $centimos;
            $monedas[$servicio->moneda] = true;

            if ($centimos <= 0) {
                $errores[] = "El monto aplicado a {$this->nombreServicio($servicio)} debe ser mayor a 0.";
                continue;
            }

            $precio = self::aCentimos($servicio->precio);
            $saldo = max(0, $precio - self::aCentimos($servicio->monto_abonado));

            if ($precio <= 0 || !$servicio->auto_renovacion) {
                // Sin renovación automática no hay periodos futuros a los que llevar un excedente
                if ($centimos > $saldo) {
                    $errores[] = "El monto aplicado a {$this->nombreServicio($servicio)} ({$servicio->moneda} "
                        . self::aDecimal($centimos) . ") supera su saldo pendiente ({$servicio->moneda} "
                        . self::aDecimal($saldo) . ') y el servicio no tiene renovación automática.';
                }
            } elseif (intdiv(self::aCentimos($servicio->monto_abonado) + $centimos, $precio) > self::MAX_PERIODOS) {
                $errores[] = "El monto aplicado a {$this->nombreServicio($servicio)} cubre más de " . self::MAX_PERIODOS . ' periodos.';
            }
        }

        if (count($monedas) > 1) {
            $errores[] = 'No se puede registrar un solo pago para servicios en monedas distintas.';
        }

        if ($asignaciones && $total !== self::aCentimos($datos['monto_pagado'])) {
            $errores[] = 'La suma aplicada a los servicios (' . self::aDecimal($total)
                . ') debe ser igual al monto pagado (' . self::aDecimal(self::aCentimos($datos['monto_pagado'])) . ').';
        }

        if ($errores) {
            throw ValidationException::withMessages(['asignaciones' => $errores]);
        }
    }

    private function aplicarAServicio(HistorialPago $pago, ServicioContratado $servicio, int $monto, string $fechaPago): void
    {
        $precio = self::aCentimos($servicio->precio);
        $abonoAnterior = self::aCentimos($servicio->monto_abonado);
        $fechaAnterior = $servicio->fecha_vencimiento?->format('Y-m-d');
        $ultimaFacturaAnterior = $servicio->fecha_ultima_factura?->format('Y-m-d');

        $abono = $abonoAnterior + $monto;
        $fecha = $fechaAnterior;
        $periodos = 0;

        if ($precio > 0 && $abono >= $precio) {
            if ($servicio->auto_renovacion) {
                // Cada precio completo cubierto adelanta un periodo; el resto queda como abono
                $fecha ??= $fechaPago;
                while ($abono >= $precio) {
                    $fecha = self::siguienteCobro($servicio, $fecha);
                    $abono -= $precio;
                    $periodos++;
                }
            } else {
                // Sin renovación automática: periodo saldado (la validación impide excedentes)
                $abono = 0;
            }
        }

        $servicio->monto_abonado = self::aDecimal($abono);
        $servicio->fecha_vencimiento = $fecha;
        $servicio->fecha_ultima_factura = $fechaPago;
        $this->darProrrogaPorAbono($pago, $servicio, $periodos, $abono, $fechaAnterior, $fechaPago);
        $servicio->save();

        PagoAplicacion::create([
            'pago_id' => $pago->id,
            'servicio_contratado_id' => $servicio->id,
            'monto' => self::aDecimal($monto),
            'monto_abonado_anterior' => self::aDecimal($abonoAnterior),
            'monto_abonado_nuevo' => self::aDecimal($abono),
            'fecha_vencimiento_anterior' => $fechaAnterior,
            'fecha_vencimiento_nueva' => $fecha,
            'fecha_ultima_factura_anterior' => $ultimaFacturaAnterior,
            'periodos_renovados' => $periodos,
        ]);
    }

    /**
     * Pago parcial de un servicio ya vencido: el saldo recibe una fecha límite nueva (fecha del abono
     * + los días de gracia), lo que reactiva el acceso en la app aliada. Una sola vez por vencimiento.
     * Se cuenta desde el día en que se registra si es posterior, para no perjudicar un registro tardío.
     */
    private function darProrrogaPorAbono(HistorialPago $pago, ServicioContratado $servicio, int $periodos, int $abono, ?string $vencimiento, string $fechaPago): void
    {
        if ($periodos > 0 || $abono <= 0 || $vencimiento === null || $vencimiento >= $fechaPago) {
            return;
        }

        if ($servicio->prorroga_vencimiento?->format('Y-m-d') === $vencimiento) {
            return; // ya usó la prórroga de este periodo
        }

        $desde = max($fechaPago, now(EstadoAcceso::ZONA)->format('Y-m-d'));

        $servicio->prorroga_hasta = Carbon::parse($desde)->addDays(EstadoAcceso::diasGracia($servicio))->format('Y-m-d');
        $servicio->prorroga_vencimiento = $vencimiento;
        $servicio->prorroga_pago_id = $pago->id;
    }

    private function nombreServicio(ServicioContratado $servicio): string
    {
        return ($servicio->catalogoServicio->nombre ?? 'Servicio') . " (#{$servicio->id})";
    }
}
