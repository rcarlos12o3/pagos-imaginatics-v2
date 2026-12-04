<?php

namespace App\Services;

use App\Models\HistorialPago;
use App\Models\PagoAplicacion;
use App\Models\ServicioContratado;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Cifras para el reporte financiero. Todo se calcula por moneda: nunca se suman
 * soles con dólares. Solo cuentan pagos vigentes (no anulados).
 */
class ReporteFinancieroService
{
    public const MESES_POR_PERIODO = [
        'mensual' => 1,
        'trimestral' => 3,
        'semestral' => 6,
        'anual' => 12,
    ];

    /** Tramos de antigüedad de la deuda, en días de atraso (inclusive). */
    public const TRAMOS = [
        ['clave' => '1-30', 'etiqueta' => '1 a 30 días', 'desde' => 1, 'hasta' => 30],
        ['clave' => '31-60', 'etiqueta' => '31 a 60 días', 'desde' => 31, 'hasta' => 60],
        ['clave' => '61-90', 'etiqueta' => '61 a 90 días', 'desde' => 61, 'hasta' => 90],
        ['clave' => '90+', 'etiqueta' => 'Más de 90 días', 'desde' => 91, 'hasta' => null],
    ];

    /**
     * Desde este mes se sabe qué vencimiento cubrió cada pago (pago_aplicaciones; los pagos
     * del sistema anterior se reconstruyen con pagos:reconstruir-aplicaciones).
     * Antes no hay ese dato: esos meses se muestran "sin datos" en el reporte por vencimiento.
     */
    public const INICIO_SEGUIMIENTO_VENCIMIENTOS = '2026-11-01';

    private CarbonImmutable $hoy;
    private CarbonImmutable $inicioSeguimiento;

    public function __construct(?Carbon $hoy = null, ?string $inicioSeguimiento = null)
    {
        $this->hoy = CarbonImmutable::parse(($hoy ?? now())->format('Y-m-d'));
        $this->inicioSeguimiento = CarbonImmutable::parse($inicioSeguimiento ?? self::INICIO_SEGUIMIENTO_VENCIMIENTOS)->startOfMonth();
    }

    /**
     * Ingresos cobrados por mes (últimos N meses, incluido el actual).
     *
     * @return array<int, array{mes: string, etiqueta: string, total: float, cantidad: int}>
     */
    public function ingresosMensuales(string $moneda, int $meses = 12): array
    {
        $inicio = $this->hoy->startOfMonth()->subMonths($meses - 1);

        $porMes = HistorialPago::vigentes()
            ->where('moneda', $moneda)
            ->whereBetween('fecha_pago', [$inicio->format('Y-m-d'), $this->hoy->endOfMonth()->format('Y-m-d')])
            ->get(['fecha_pago', 'monto_pagado'])
            ->groupBy(fn ($p) => $p->fecha_pago->format('Y-m'));

        $resultado = [];
        for ($i = 0; $i < $meses; $i++) {
            $mes = $inicio->addMonths($i);
            $pagos = $porMes->get($mes->format('Y-m'), collect());
            $resultado[] = [
                'mes' => $mes->format('Y-m'),
                'etiqueta' => $this->etiquetaMes($mes),
                'total' => $this->sumar($pagos, 'monto_pagado'),
                'cantidad' => $pagos->count(),
            ];
        }

        return $resultado;
    }

    /**
     * Previsto frente a cobrado por mes de VENCIMIENTO (últimos N meses, incluido el actual).
     *
     * Cada vencimiento de cada servicio cuenta en el mes en que vence, se haya pagado cuando sea:
     *  - Vencimientos ya saldados: salen de pago_aplicaciones (qué vencimiento cubrió cada pago,
     *    incluidos pagos de varios periodos y abonos parciales).
     *  - Vencimientos pendientes: el vencimiento actual de cada servicio activo (solo avanza al
     *    pagarse) y los siguientes, si el servicio se renueva solo.
     * Meses anteriores al inicio del seguimiento: sin datos.
     *
     * @return array<int, array{mes: string, etiqueta: string, sin_datos: bool, cerrado: bool,
     *                          previsto: float, cobrado: float, pendiente: float, cantidad: int}>
     */
    public function vencimientosPorMes(string $moneda, int $meses = 12): array
    {
        $inicio = $this->hoy->startOfMonth()->subMonths($meses - 1);
        $fin = $this->hoy->endOfMonth();

        // Un registro por servicio y fecha de vencimiento, en céntimos
        $cuotas = [];
        $agregar = function (int $servicioId, string $fecha, int $precio, int $cobrado, bool $saldada) use (&$cuotas) {
            $clave = "{$servicioId}|{$fecha}";
            $cuotas[$clave] ??= ['fecha' => $fecha, 'precio' => $precio, 'cobrado' => 0, 'saldada' => false];
            $cuotas[$clave]['cobrado'] += $cobrado;
            $cuotas[$clave]['saldada'] = $cuotas[$clave]['saldada'] || $saldada;
            if ($saldada) {
                $cuotas[$clave]['precio'] = $precio;
            }
        };

        // 1. Lo cobrado, repartido entre los vencimientos que cubrió cada pago
        $aplicaciones = PagoAplicacion::with(['servicio:id,periodo_facturacion,precio', 'pago:id,fecha_pago'])
            ->whereHas('pago', fn ($q) => $q->vigentes()->where('moneda', $moneda))
            ->get();

        foreach ($aplicaciones as $a) {
            $periodo = $a->servicio?->periodo_facturacion;
            $monto = PagoService::aCentimos($a->monto);
            $anterior = PagoService::aCentimos($a->monto_abonado_anterior);
            $nuevo = PagoService::aCentimos($a->monto_abonado_nuevo);
            $n = (int) $a->periodos_renovados;
            $fecha = ($a->fecha_vencimiento_anterior ?? $a->pago->fecha_pago)->format('Y-m-d');

            if ($n > 0) {
                // Precio de cada periodo cubierto: lo que este pago saldó dividido entre los periodos
                $precioPeriodo = intdiv($monto + $anterior - $nuevo, $n);
                for ($k = 0; $k < $n; $k++) {
                    $agregar($a->servicio_contratado_id, $fecha, $precioPeriodo, $k === 0 ? $precioPeriodo - $anterior : $precioPeriodo, true);
                    $fecha = PagoService::siguienteVencimiento($fecha, $periodo);
                }
                if ($nuevo > 0) {
                    $agregar($a->servicio_contratado_id, $fecha, $precioPeriodo, $nuevo, false);
                }
            } elseif ($nuevo === 0 && $monto > 0) {
                // Servicio sin renovación automática: el pago saldó el periodo
                $agregar($a->servicio_contratado_id, $fecha, $anterior + $monto, $monto, true);
            } else {
                // Abono parcial al vencimiento en curso
                $agregar($a->servicio_contratado_id, $fecha, PagoService::aCentimos($a->servicio?->precio), $monto, false);
            }
        }

        // 2. Lo pendiente: vencimiento actual de cada servicio activo y los siguientes hasta fin de mes
        foreach ($this->serviciosActivos($moneda) as $servicio) {
            if (!$servicio->fecha_vencimiento) {
                continue;
            }

            $precio = PagoService::aCentimos($servicio->precio);
            $fecha = $servicio->fecha_vencimiento->format('Y-m-d');
            $esActual = true;

            while ($fecha <= $fin->format('Y-m-d')) {
                $clave = "{$servicio->id}|{$fecha}";
                if (!($cuotas[$clave]['saldada'] ?? false)) {
                    // Del vencimiento actual ya se abonó monto_abonado (pudo pagarse antes del seguimiento)
                    $yaCobrado = $cuotas[$clave]['cobrado'] ?? 0;
                    $abonado = $esActual ? max($yaCobrado, PagoService::aCentimos($servicio->monto_abonado)) : $yaCobrado;
                    $cuotas[$clave] = ['fecha' => $fecha, 'precio' => $precio, 'cobrado' => $abonado, 'saldada' => false];
                }

                if (!$servicio->auto_renovacion) {
                    break;
                }
                $fecha = PagoService::siguienteVencimiento($fecha, $servicio->periodo_facturacion);
                $esActual = false;
            }
        }

        // 3. Por mes de vencimiento
        $porMes = collect($cuotas)->groupBy(fn ($c) => substr($c['fecha'], 0, 7));

        $resultado = [];
        for ($i = 0; $i < $meses; $i++) {
            $mes = $inicio->addMonths($i);
            $sinDatos = $mes->lt($this->inicioSeguimiento);
            $cuotasMes = $sinDatos ? collect() : $porMes->get($mes->format('Y-m'), collect());

            $previsto = $cuotasMes->sum('precio');
            $cobrado = $cuotasMes->sum(fn ($c) => $c['saldada'] ? $c['precio'] : min($c['cobrado'], $c['precio']));

            $resultado[] = [
                'mes' => $mes->format('Y-m'),
                'etiqueta' => $this->etiquetaMes($mes),
                'sin_datos' => $sinDatos,
                'cerrado' => $mes->endOfMonth()->lt($this->hoy), // ya vencieron todos sus vencimientos
                'previsto' => $previsto / 100,
                'cobrado' => $cobrado / 100,
                'pendiente' => ($previsto - $cobrado) / 100,
                'cantidad' => $cuotasMes->count(),
            ];
        }

        return $resultado;
    }

    /**
     * Indicadores principales: cobrado en el mes, comparación con el mes anterior
     * a la misma fecha, acumulado del año y comparación con el año anterior a la misma fecha.
     */
    public function resumen(string $moneda): array
    {
        $inicioMes = $this->hoy->startOfMonth();
        $inicioMesAnterior = $inicioMes->subMonthNoOverflow();
        // Mismo avance de mes: del 1 al mismo día (o fin de mes si es más corto)
        $mismoDiaMesAnterior = $inicioMesAnterior->addDays(min($this->hoy->day, $inicioMesAnterior->daysInMonth) - 1);

        $inicioAnio = $this->hoy->startOfYear();
        $inicioAnioAnterior = $inicioAnio->subYear();
        $mismoDiaAnioAnterior = $this->hoy->subYearNoOverflow();

        $cobradoMes = $this->cobrado($moneda, $inicioMes, $this->hoy);
        $cobradoMesAnterior = $this->cobrado($moneda, $inicioMesAnterior, $mismoDiaMesAnterior);
        $acumuladoAnio = $this->cobrado($moneda, $inicioAnio, $this->hoy);
        $acumuladoAnioAnterior = $this->cobrado($moneda, $inicioAnioAnterior, $mismoDiaAnioAnterior);

        return [
            'cobrado_mes' => $cobradoMes,
            'cobrado_mes_anterior' => $cobradoMesAnterior,
            'variacion_mes' => $this->variacion($cobradoMes, $cobradoMesAnterior),
            'acumulado_anio' => $acumuladoAnio,
            'acumulado_anio_anterior' => $acumuladoAnioAnterior,
            'variacion_anio' => $this->variacion($acumuladoAnio, $acumuladoAnioAnterior),
            'etiqueta_mes' => $this->etiquetaMes($inicioMes, true),
            'dia' => $this->hoy->day,
            'anio' => $this->hoy->year,
        ];
    }

    /**
     * Ingreso recurrente mensual: cada servicio activo llevado a su equivalente por mes
     * (anual / 12, semestral / 6, ...).
     */
    public function ingresoRecurrente(string $moneda): array
    {
        $servicios = $this->serviciosActivos($moneda);

        $porPeriodo = $servicios->groupBy('periodo_facturacion')->map(fn ($grupo, $periodo) => [
            'periodo' => $periodo,
            'servicios' => $grupo->count(),
            'mensual' => round($grupo->sum(fn ($s) => (float) $s->precio / $this->mesesDe($s->periodo_facturacion)), 2),
        ])->sortByDesc('mensual')->values()->all();

        $mensual = round(collect($porPeriodo)->sum('mensual'), 2);

        return [
            'mensual' => $mensual,
            'anual' => round($mensual * 12, 2),
            'servicios' => $servicios->count(),
            'por_periodo' => $porPeriodo,
        ];
    }

    /**
     * Vencimientos esperados por mes desde hoy, según fecha de vencimiento y periodo
     * de cada servicio activo. La deuda ya vencida no se incluye (va en la cartera).
     *
     * @return array<int, array{mes: string, etiqueta: string, total: float, cantidad: int}>
     */
    public function proyeccion(string $moneda, int $meses = 12): array
    {
        $inicio = $this->hoy->startOfMonth();
        $fin = $inicio->addMonths($meses)->subDay();

        $porMes = [];
        for ($i = 0; $i < $meses; $i++) {
            $mes = $inicio->addMonths($i);
            $porMes[$mes->format('Y-m')] = [
                'mes' => $mes->format('Y-m'),
                'etiqueta' => $this->etiquetaMes($mes),
                'total' => 0.0,
                'cantidad' => 0,
            ];
        }

        foreach ($this->serviciosActivos($moneda) as $servicio) {
            if (!$servicio->fecha_vencimiento) {
                continue;
            }

            $precio = (float) $servicio->precio;
            $fecha = CarbonImmutable::parse($servicio->fecha_vencimiento->format('Y-m-d'));
            $esVencimientoActual = true;

            // Vencimientos ya pasados son deuda (cartera), no proyección: avanzar al próximo
            while ($fecha->lt($this->hoy)) {
                if (!$servicio->auto_renovacion) {
                    continue 2;
                }
                $fecha = CarbonImmutable::parse(PagoService::siguienteVencimiento($fecha->format('Y-m-d'), $servicio->periodo_facturacion));
                $esVencimientoActual = false;
            }

            while ($fecha->lte($fin)) {
                // Del vencimiento en curso se descuenta lo ya abonado
                $monto = $esVencimientoActual
                    ? max(0, $precio - (float) $servicio->monto_abonado)
                    : $precio;

                $clave = $fecha->format('Y-m');
                $porMes[$clave]['total'] = round($porMes[$clave]['total'] + $monto, 2);
                $porMes[$clave]['cantidad']++;

                if (!$servicio->auto_renovacion) {
                    break;
                }
                $fecha = CarbonImmutable::parse(PagoService::siguienteVencimiento($fecha->format('Y-m-d'), $servicio->periodo_facturacion));
                $esVencimientoActual = false;
            }
        }

        return array_values($porMes);
    }

    /**
     * Cartera vencida: saldo pendiente de servicios activos con vencimiento pasado,
     * por antigüedad y por cliente. Usa el mismo criterio que Pagos Pendientes
     * (saldo del periodo vencido = precio - abonado).
     */
    public function cartera(string $moneda, int $topClientes = 10): array
    {
        $vencidos = $this->serviciosActivos($moneda)
            ->filter(fn ($s) => $s->fecha_vencimiento && $s->fecha_vencimiento->lt($this->hoy))
            ->map(function ($s) {
                $s->saldo = max(0, round((float) $s->precio - (float) $s->monto_abonado, 2));
                $s->dias_atraso = (int) CarbonImmutable::parse($s->fecha_vencimiento->format('Y-m-d'))->diffInDays($this->hoy);
                return $s;
            })
            ->filter(fn ($s) => $s->saldo > 0);

        $tramos = collect(self::TRAMOS)->map(function ($tramo) use ($vencidos) {
            $grupo = $vencidos->filter(fn ($s) => $s->dias_atraso >= $tramo['desde']
                && ($tramo['hasta'] === null || $s->dias_atraso <= $tramo['hasta']));

            return $tramo + [
                'total' => round($grupo->sum('saldo'), 2),
                'servicios' => $grupo->count(),
            ];
        })->all();

        $clientes = $vencidos->groupBy('cliente_id')->map(fn ($grupo) => [
            'cliente_id' => $grupo->first()->cliente_id,
            'razon_social' => $grupo->first()->cliente->razon_social ?? '—',
            'ruc' => $grupo->first()->cliente->ruc ?? '',
            'total' => round($grupo->sum('saldo'), 2),
            'servicios' => $grupo->count(),
            'dias_max' => $grupo->max('dias_atraso'),
        ])->sortByDesc('total')->values();

        return [
            'total' => round($vencidos->sum('saldo'), 2),
            'servicios' => $vencidos->count(),
            'clientes' => $clientes->count(),
            'tramos' => $tramos,
            'top_clientes' => $clientes->take($topClientes)->all(),
        ];
    }

    /**
     * Servicios marcados como activos cuyo cliente está desactivado: no se cuentan en
     * ningún reporte (ni en Pagos Pendientes), así que se señalan para revisarlos.
     */
    public function serviciosConClienteInactivo(string $moneda): array
    {
        $servicios = ServicioContratado::where('estado', 'activo')
            ->where('moneda', $moneda)
            ->whereHas('cliente', fn ($q) => $q->where('activo', false))
            ->get(['id', 'precio', 'periodo_facturacion']);

        return [
            'servicios' => $servicios->count(),
            'mensual' => round($servicios->sum(fn ($s) => (float) $s->precio / $this->mesesDe($s->periodo_facturacion)), 2),
        ];
    }

    /** Monedas que tienen pagos o servicios activos (PEN siempre). */
    public function monedasDisponibles(): array
    {
        $conPagos = HistorialPago::vigentes()->distinct()->pluck('moneda');
        $conServicios = ServicioContratado::where('estado', 'activo')->distinct()->pluck('moneda');

        return collect(['PEN', 'USD'])
            ->filter(fn ($m) => $m === 'PEN' || $conPagos->contains($m) || $conServicios->contains($m))
            ->values()
            ->all();
    }

    private function serviciosActivos(string $moneda): Collection
    {
        return ServicioContratado::with('cliente:id,razon_social,ruc,activo')
            ->where('estado', 'activo')
            ->where('moneda', $moneda)
            ->whereHas('cliente', fn ($q) => $q->where('activo', true))
            ->get();
    }

    private function cobrado(string $moneda, CarbonImmutable $desde, CarbonImmutable $hasta): float
    {
        return round((float) HistorialPago::vigentes()
            ->where('moneda', $moneda)
            ->whereBetween('fecha_pago', [$desde->format('Y-m-d'), $hasta->format('Y-m-d')])
            ->sum('monto_pagado'), 2);
    }

    private function variacion(float $actual, float $anterior): ?float
    {
        if ($anterior <= 0) {
            return null;
        }

        return round(($actual - $anterior) / $anterior * 100, 1);
    }

    private function mesesDe(?string $periodo): int
    {
        return self::MESES_POR_PERIODO[$periodo] ?? 1;
    }

    private function sumar(Collection $items, string $campo): float
    {
        return round($items->sum(fn ($i) => (float) $i->{$campo}), 2);
    }

    private function etiquetaMes(CarbonImmutable $mes, bool $largo = false): string
    {
        return $mes->locale('es')->isoFormat($largo ? 'MMMM YYYY' : 'MMM YY');
    }
}
