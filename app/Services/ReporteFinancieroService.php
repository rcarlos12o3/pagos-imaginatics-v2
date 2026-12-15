<?php

namespace App\Services;

use App\Models\BajaServicio;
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
        'trienal' => 36,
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
     * Cada vencimiento cuenta en el mes en que vence, se haya pagado cuando sea. Lo no cobrado se
     * separa en "vencido" (la fecha ya pasó) y "por vencer" (todavía no llega), y el % se mide
     * sobre lo ya vencido: así el mes en curso no parece atrasado solo porque aún no termina.
     * Meses anteriores al inicio del seguimiento: sin datos.
     *
     * @return array<int, array{mes: string, etiqueta: string, sin_datos: bool, cerrado: bool,
     *     previsto: float, cobrado: float, pendiente: float, vencido: float, por_vencer: float,
     *     previsto_vencido: float, porcentaje_vencido: ?int, cantidad: int}>
     */
    public function vencimientosPorMes(string $moneda, int $meses = 12): array
    {
        $inicio = $this->hoy->startOfMonth()->subMonths($meses - 1);
        $porMes = collect($this->cuotas($moneda, $this->hoy->endOfMonth()))->groupBy(fn ($c) => substr($c['fecha'], 0, 7));
        $hoy = $this->hoy->format('Y-m-d');

        $resultado = [];
        for ($i = 0; $i < $meses; $i++) {
            $mes = $inicio->addMonths($i);
            $sinDatos = $mes->lt($this->inicioSeguimiento);
            $cuotasMes = $sinDatos ? collect() : $porMes->get($mes->format('Y-m'), collect());

            [$vencidas, $porVencer] = $cuotasMes->partition(fn ($c) => $c['fecha'] < $hoy);
            $previsto = $cuotasMes->sum('precio');
            $cobrado = $cuotasMes->sum('cobrado');
            $previstoVencido = $vencidas->sum('precio');
            $vencido = $previstoVencido - $vencidas->sum('cobrado');

            $resultado[] = [
                'mes' => $mes->format('Y-m'),
                'etiqueta' => $this->etiquetaMes($mes),
                'sin_datos' => $sinDatos,
                'cerrado' => $mes->endOfMonth()->lt($this->hoy), // ya vencieron todos sus vencimientos
                'previsto' => $previsto / 100,
                'cobrado' => $cobrado / 100,
                'pendiente' => ($previsto - $cobrado) / 100,
                'vencido' => $vencido / 100,
                'por_vencer' => ($porVencer->sum('precio') - $porVencer->sum('cobrado')) / 100,
                'previsto_vencido' => $previstoVencido / 100,
                // De lo que ya venció, cuánto se cobró (null si aún no venció nada)
                'porcentaje_vencido' => $previstoVencido > 0 ? (int) floor(($previstoVencido - $vencido) / $previstoVencido * 100) : null,
                'cantidad' => $cuotasMes->count(),
            ];
        }

        return $resultado;
    }

    /**
     * Vencimientos de un mes que faltan cobrar, con su cliente: la lista para cerrar la cobranza.
     * Primero los más atrasados.
     *
     * @return array<int, array{servicio_id: int, cliente_id: int, cliente: string, ruc: ?string,
     *     whatsapp: ?string, servicio: string, fecha: string, previsto: float, abonado: float,
     *     pendiente: float, dias: int, vencido: bool, debe_desde: ?string}>
     */
    public function porCobrarDelMes(string $moneda, string $mes): array
    {
        $mesInicio = CarbonImmutable::parse("{$mes}-01");
        if ($mesInicio->lt($this->inicioSeguimiento)) {
            return [];
        }

        return collect($this->cuotas($moneda, $mesInicio->endOfMonth()))
            ->filter(fn ($c) => str_starts_with($c['fecha'], $mes) && $c['cobrado'] < $c['precio'] && isset($c['servicio']))
            ->map(function ($c) {
                $servicio = $c['servicio'];
                $fecha = CarbonImmutable::parse($c['fecha']);

                return [
                    'servicio_id' => $servicio->id,
                    'cliente_id' => $servicio->cliente_id,
                    'cliente' => $servicio->cliente->razon_social ?? "Cliente #{$servicio->cliente_id}",
                    'ruc' => $servicio->cliente->ruc ?? null,
                    'whatsapp' => $servicio->cliente->whatsapp ?? null,
                    'servicio' => $servicio->catalogoServicio->nombre ?? "Servicio #{$servicio->id}",
                    'fecha' => $c['fecha'],
                    'previsto' => $c['precio'] / 100,
                    'abonado' => $c['cobrado'] / 100,
                    'pendiente' => ($c['precio'] - $c['cobrado']) / 100,
                    // Positivo: días de atraso; negativo: días que faltan para que venza
                    'dias' => (int) $fecha->diffInDays($this->hoy, false),
                    'vencido' => $fecha->lt($this->hoy),
                    // Vencimiento impago más antiguo del servicio, si es anterior a este
                    'debe_desde' => $servicio->fecha_vencimiento->format('Y-m-d') < $c['fecha'] ? $servicio->fecha_vencimiento->format('Y-m-d') : null,
                ];
            })
            ->sortBy([['fecha', 'asc'], ['cliente', 'asc']])
            ->values()
            ->all();
    }

    /**
     * Un registro por servicio y fecha de vencimiento hasta $hasta, en céntimos:
     * ['servicio_id', 'fecha', 'precio', 'cobrado' (nunca mayor que precio), 'saldada',
     *  'servicio' (solo en los pendientes de servicios activos)].
     *
     *  - Lo cobrado sale de pago_aplicaciones: qué vencimiento cubrió cada pago, incluidos pagos
     *    de varios periodos y abonos parciales.
     *  - Lo pendiente: el vencimiento actual de cada servicio activo (solo avanza al pagarse) y
     *    los siguientes, si el servicio se renueva solo.
     */
    private function cuotas(string $moneda, CarbonImmutable $hasta): array
    {
        $cuotas = [];
        $agregar = function (int $servicioId, string $fecha, int $precio, int $cobrado, bool $saldada) use (&$cuotas) {
            $clave = "{$servicioId}|{$fecha}";
            $cuotas[$clave] ??= ['servicio_id' => $servicioId, 'fecha' => $fecha, 'precio' => $precio, 'cobrado' => 0, 'saldada' => false];
            $cuotas[$clave]['cobrado'] += $cobrado;
            $cuotas[$clave]['saldada'] = $cuotas[$clave]['saldada'] || $saldada;
            if ($saldada) {
                $cuotas[$clave]['precio'] = $precio;
            }
        };

        // 1. Lo cobrado, repartido entre los vencimientos que cubrió cada pago
        $aplicaciones = PagoAplicacion::with(['servicio:id,periodo_facturacion,precio,modalidad_cobro,fecha_inicio', 'pago:id,fecha_pago'])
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
                    $fecha = $a->servicio
                        ? PagoService::siguienteCobro($a->servicio, $fecha)
                        : PagoService::siguienteVencimiento($fecha, $periodo);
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

        // 2. Lo pendiente: vencimiento actual de cada servicio activo y los siguientes hasta $hasta
        foreach ($this->serviciosActivos($moneda) as $servicio) {
            if (!$servicio->fecha_vencimiento) {
                continue;
            }

            $precio = PagoService::aCentimos($servicio->precio);
            $fecha = $servicio->fecha_vencimiento->format('Y-m-d');
            $esActual = true;

            while ($fecha <= $hasta->format('Y-m-d')) {
                $clave = "{$servicio->id}|{$fecha}";
                if (!($cuotas[$clave]['saldada'] ?? false)) {
                    // Del vencimiento actual ya se abonó monto_abonado (pudo pagarse antes del seguimiento)
                    $yaCobrado = $cuotas[$clave]['cobrado'] ?? 0;
                    $abonado = $esActual ? max($yaCobrado, PagoService::aCentimos($servicio->monto_abonado)) : $yaCobrado;
                    $cuotas[$clave] = [
                        'servicio_id' => $servicio->id, 'fecha' => $fecha, 'precio' => $precio,
                        'cobrado' => $abonado, 'saldada' => false, 'servicio' => $servicio,
                    ];
                }

                if (!$servicio->auto_renovacion) {
                    break;
                }
                $fecha = PagoService::siguienteCobro($servicio, $fecha);
                $esActual = false;
            }
        }

        // Lo cobrado de un vencimiento saldado es su precio; de uno parcial, nunca más que el precio
        foreach ($cuotas as &$c) {
            $c['cobrado'] = $c['saldada'] ? $c['precio'] : min($c['cobrado'], $c['precio']);
        }
        unset($c);

        return array_values($cuotas);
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
                $fecha = CarbonImmutable::parse(PagoService::siguienteCobro($servicio, $fecha->format('Y-m-d')));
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
                $fecha = CarbonImmutable::parse(PagoService::siguienteCobro($servicio, $fecha->format('Y-m-d')));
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
     * Bajas de servicios de los últimos N meses: lo que se perdió (servicio usado sin pagar)
     * y lo que no se renovó (adelantado que no pagó), en el mes de la baja. Lo que se cobra
     * después de una baja es recuperación y cuenta en el mes en que se pagó.
     */
    public function bajas(string $moneda, int $meses = 12): array
    {
        $inicio = $this->hoy->startOfMonth()->subMonths($meses - 1);
        $fin = $this->hoy->endOfMonth();

        $porMes = [];
        for ($i = 0; $i < $meses; $i++) {
            $mes = $inicio->addMonths($i);
            $porMes[$mes->format('Y-m')] = [
                'mes' => $mes->format('Y-m'),
                'etiqueta' => $this->etiquetaMes($mes),
                'perdida' => 0.0, 'con_perdida' => 0,
                'no_renovado' => 0.0, 'no_renovaron' => 0,
                'recuperado' => 0.0,
            ];
        }

        $bajas = BajaServicio::with(['cliente:id,razon_social,ruc', 'servicio:id,servicio_id', 'servicio.catalogoServicio:id,nombre'])
            ->where('moneda', $moneda)
            ->whereBetween('fecha_baja', [$inicio->format('Y-m-d'), $fin->format('Y-m-d')])
            ->orderByDesc('fecha_baja')
            ->orderByDesc('id')
            ->get();

        foreach ($bajas as $b) {
            $clave = $b->fecha_baja->format('Y-m');
            if ((float) $b->monto_perdida > 0) {
                $porMes[$clave]['perdida'] = round($porMes[$clave]['perdida'] + (float) $b->monto_perdida, 2);
                $porMes[$clave]['con_perdida']++;
            }
            if ((float) $b->monto_no_renovado > 0) {
                $porMes[$clave]['no_renovado'] = round($porMes[$clave]['no_renovado'] + (float) $b->monto_no_renovado, 2);
                $porMes[$clave]['no_renovaron']++;
            }
        }

        // Recuperado: pagos vigentes aplicados a un servicio después de su baja (cualquier baja)
        $recuperaciones = PagoAplicacion::query()
            ->join('historial_pagos', 'historial_pagos.id', '=', 'pago_aplicaciones.pago_id')
            ->join('bajas_servicio', 'bajas_servicio.servicio_contratado_id', '=', 'pago_aplicaciones.servicio_contratado_id')
            ->where('historial_pagos.estado', HistorialPago::ESTADO_REGISTRADO)
            ->where('historial_pagos.moneda', $moneda)
            ->whereColumn('historial_pagos.fecha_pago', '>=', 'bajas_servicio.fecha_baja')
            ->get(['pago_aplicaciones.servicio_contratado_id', 'pago_aplicaciones.monto', 'historial_pagos.fecha_pago']);

        $recuperadoPorServicio = [];
        foreach ($recuperaciones as $r) {
            $recuperadoPorServicio[$r->servicio_contratado_id] = round(($recuperadoPorServicio[$r->servicio_contratado_id] ?? 0) + (float) $r->monto, 2);
            $clave = Carbon::parse($r->fecha_pago)->format('Y-m');
            if (isset($porMes[$clave])) {
                $porMes[$clave]['recuperado'] = round($porMes[$clave]['recuperado'] + (float) $r->monto, 2);
            }
        }

        $meses = array_values($porMes);

        return [
            'perdida' => round(array_sum(array_column($meses, 'perdida')), 2),
            'con_perdida' => array_sum(array_column($meses, 'con_perdida')),
            'no_renovado' => round(array_sum(array_column($meses, 'no_renovado')), 2),
            'no_renovaron' => array_sum(array_column($meses, 'no_renovaron')),
            'recuperado' => round(array_sum(array_column($meses, 'recuperado')), 2),
            'meses' => $meses,
            'detalle' => $bajas->filter(fn ($b) => (float) $b->monto_perdida > 0 || (float) $b->monto_no_renovado > 0)
                ->map(fn ($b) => [
                    'servicio_id' => $b->servicio_contratado_id,
                    'fecha' => $b->fecha_baja->format('d/m/Y'),
                    'razon_social' => $b->cliente->razon_social ?? '—',
                    'ruc' => $b->cliente->ruc ?? '',
                    'servicio' => $b->servicio?->catalogoServicio?->nombre ?? 'Servicio',
                    'modalidad' => $b->modalidad_cobro,
                    'perdida' => (float) $b->monto_perdida,
                    'no_renovado' => (float) $b->monto_no_renovado,
                    'recuperado' => $recuperadoPorServicio[$b->servicio_contratado_id] ?? 0.0,
                ])->values()->all(),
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
        return ServicioContratado::with(['cliente:id,razon_social,ruc,whatsapp,activo', 'catalogoServicio:id,nombre'])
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
