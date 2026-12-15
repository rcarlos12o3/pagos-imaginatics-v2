@extends('layouts.app')

@section('title', 'Reportes')

@section('content')
<style>
    /* Roles de color de los gráficos (paleta validada: serie única azul, rampa ordinal azul) */
    .viz-root, .viz-scope {
        --viz-surface: #ffffff;
        --viz-ink: #191919;
        --viz-ink-2: #666666;
        --viz-grid: #e7e7e7;
        --viz-axis: #c2c2c2;
        --viz-series-1: #257de0;
        --viz-delta-up: #006c10;
        --viz-delta-down: #b42324;
    }
    .viz-ink { color: var(--viz-ink); }
    .viz-ink-2 { color: var(--viz-ink-2); }
    .viz-tick { fill: var(--viz-ink-2); font-size: 11px; font-variant-numeric: tabular-nums; }
    .viz-label { fill: var(--viz-ink); font-size: 11px; font-weight: 600; font-variant-numeric: tabular-nums; }
    .viz-tooltip {
        background: var(--viz-surface);
        border: 1px solid rgba(11, 11, 11, 0.10);
        border-radius: 6px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        padding: 6px 10px;
        white-space: nowrap;
    }
</style>

@php
    $fmt = fn ($v) => $simbolo . ' ' . number_format($v, 2);
    $periodos = ['mensual' => 'Mensuales', 'trimestral' => 'Trimestrales', 'semestral' => 'Semestrales', 'anual' => 'Anuales', 'trienal' => 'Trienales'];
    // Rampa ordinal (claro → oscuro = más antiguo), validada con --ordinal
    $rampaTramos = ['#84b9f3', '#338ced', '#2370cd', '#0f4a96'];
    $maxTramo = max(array_column($cartera['tramos'], 'total') ?: [0]) ?: 1;
@endphp

<div class="viz-scope space-y-6">
    <!-- Encabezado y filtro de moneda (una fila, arriba de todo lo que filtra) -->
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-gray-900">Reporte financiero</h1>
            <p class="text-sm text-gray-500">
                Pagos vigentes (sin anulados) y servicios activos. Montos en {{ $moneda === 'USD' ? 'dólares' : 'soles' }}; las monedas nunca se suman entre sí.
            </p>
        </div>
        @if(count($monedas) > 1)
            <div class="inline-flex rounded-lg border border-gray-200 bg-white p-0.5" role="group" aria-label="Moneda">
                @foreach($monedas as $m)
                    <a href="{{ route('reportes.index', ['moneda' => $m]) }}"
                       @if($m === $moneda) aria-current="true" @endif
                       class="px-3 py-1.5 text-sm rounded-md {{ $m === $moneda ? 'bg-gray-900 text-white font-medium' : 'text-gray-600 hover:bg-gray-50' }}">
                        {{ $m === 'USD' ? 'US$ Dólares' : 'S/ Soles' }}
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    @if($clienteInactivo['servicios'] > 0)
        <div class="rounded-lg border border-yellow-300 bg-yellow-50 px-4 py-3 text-sm text-yellow-800 flex gap-2">
            <svg class="w-5 h-5 flex-shrink-0 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
            </svg>
            <div>
                <strong>Nota:</strong> {{ $clienteInactivo['servicios'] }} servicios están activos pero su cliente está desactivado
                (equivalen a {{ $fmt($clienteInactivo['mensual']) }} al mes). No se cuentan en este reporte ni en Pagos Pendientes.
            </div>
        </div>
    @endif

    <!-- Indicadores -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        @php
            $deltas = [
                ['v' => $resumen['variacion_mes'], 'ref' => 'vs. mismo avance del mes anterior (' . $fmt($resumen['cobrado_mes_anterior']) . ')'],
                ['v' => $resumen['variacion_anio'], 'ref' => 'vs. mismo periodo de ' . ($resumen['anio'] - 1) . ' (' . $fmt($resumen['acumulado_anio_anterior']) . ')'],
            ];
        @endphp

        @foreach([
            ['titulo' => 'Cobrado en ' . $resumen['etiqueta_mes'], 'valor' => $fmt($resumen['cobrado_mes']), 'delta' => $deltas[0]],
            ['titulo' => 'Acumulado ' . $resumen['anio'], 'valor' => $fmt($resumen['acumulado_anio']), 'delta' => $deltas[1]],
        ] as $tile)
            <div class="bg-white rounded-lg shadow-sm p-5">
                <p class="text-sm text-gray-500 first-letter:uppercase">{{ $tile['titulo'] }}</p>
                <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $tile['valor'] }}</p>
                <p class="mt-1 text-xs text-gray-500">
                    @if($tile['delta']['v'] === null)
                        Sin datos para comparar
                    @else
                        @php $sube = $tile['delta']['v'] >= 0; @endphp
                        <span class="font-semibold" style="color: var({{ $sube ? '--viz-delta-up' : '--viz-delta-down' }})">
                            {{ $sube ? '▲' : '▼' }} {{ $sube ? '+' : '' }}{{ number_format($tile['delta']['v'], 1) }}%
                        </span>
                    @endif
                    {{ $tile['delta']['ref'] }}
                </p>
            </div>
        @endforeach

        <div class="bg-white rounded-lg shadow-sm p-5">
            <p class="text-sm text-gray-500">Ingreso recurrente mensual</p>
            <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $fmt($recurrente['mensual']) }}</p>
            <p class="mt-1 text-xs text-gray-500">
                {{ $recurrente['servicios'] }} servicios activos · {{ $fmt($recurrente['anual']) }} al año
            </p>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-5">
            <p class="text-sm text-gray-500">Cartera vencida</p>
            <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $fmt($cartera['total']) }}</p>
            <p class="mt-1 text-xs text-gray-500">
                {{ $cartera['servicios'] }} servicios de {{ $cartera['clientes'] }} clientes
            </p>
        </div>
    </div>

    <!-- 1. Por mes de vencimiento: lo que correspondía cobrar y cuánto se cobró -->
    <div class="bg-white rounded-lg shadow-sm p-5">
        <x-reportes.vencimientos
            :datos="$vencimientos"
            :simbolo="$simbolo"
            titulo="Previsto frente a cobrado, por mes de vencimiento"
            descripcion="Cada vencimiento cuenta en el mes en que vence, aunque se haya pagado después. Seguimiento desde {{ $inicioVencimientos }}; los meses anteriores no tienen este dato."
            :ancho="1240" />
    </div>

    <!-- Lista de cobranza: quién falta pagar los vencimientos de un mes -->
    @if($mesCobranza)
        @php
            $totalPorCobrar = array_sum(array_column($porCobrar, 'pendiente'));
            $totalVencido = array_sum(array_column(array_filter($porCobrar, fn ($c) => $c['vencido']), 'pendiente'));
            $nombreMes = \Carbon\Carbon::parse($mesCobranza . '-01')->locale('es')->isoFormat('MMMM YYYY');
        @endphp
        <div id="cobranza" class="bg-white rounded-lg shadow-sm p-5 scroll-mt-20">
            <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">Por cobrar de los vencimientos de {{ $nombreMes }}</h2>
                    <p class="text-xs text-gray-500 mt-0.5">
                        @if(count($porCobrar))
                            {{ count($porCobrar) }} {{ count($porCobrar) === 1 ? 'vencimiento' : 'vencimientos' }} ·
                            {{ $fmt($totalPorCobrar) }} en total
                            @if($totalVencido > 0)
                                · <span class="font-medium text-gray-800">{{ $fmt($totalVencido) }} ya vencido</span>
                            @endif
                        @else
                            Todo lo que vencía este mes está cobrado.
                        @endif
                    </p>
                </div>
                <div class="inline-flex flex-wrap rounded-lg border border-gray-200 bg-white p-0.5" role="group" aria-label="Mes de vencimiento">
                    @foreach($mesesCobranza as $clave => $etiqueta)
                        <a href="{{ route('reportes.index', ['moneda' => $moneda, 'mes_cobranza' => $clave]) }}#cobranza"
                           @if($clave === $mesCobranza) aria-current="true" @endif
                           class="px-3 py-1 text-sm rounded-md {{ $clave === $mesCobranza ? 'bg-gray-900 text-white font-medium' : 'text-gray-600 hover:bg-gray-50' }}">
                            {{ $etiqueta }}
                        </a>
                    @endforeach
                </div>
            </div>

            @if(count($porCobrar))
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs text-gray-500 border-b border-gray-200">
                                <th class="py-2 pr-4 font-medium">Cliente</th>
                                <th class="py-2 pr-4 font-medium">Servicio</th>
                                <th class="py-2 pr-4 font-medium">Vence</th>
                                <th class="py-2 pr-4 font-medium text-right">Por cobrar</th>
                                <th class="py-2 pr-4 font-medium">Estado</th>
                                <th class="py-2 font-medium text-right"><span class="sr-only">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($porCobrar as $c)
                                <tr>
                                    <td class="py-2 pr-4">
                                        <div class="font-medium text-gray-900">{{ $c['cliente'] }}</div>
                                        <div class="text-xs text-gray-500">{{ $c['ruc'] }}@if($c['whatsapp']) · {{ $c['whatsapp'] }}@endif</div>
                                    </td>
                                    <td class="py-2 pr-4 text-gray-700">
                                        <a href="{{ route('servicios.show', $c['servicio_id']) }}" class="hover:underline">{{ $c['servicio'] }}</a>
                                    </td>
                                    <td class="py-2 pr-4 text-gray-700 tabular-nums whitespace-nowrap">{{ \Carbon\Carbon::parse($c['fecha'])->format('d/m/Y') }}</td>
                                    <td class="py-2 pr-4 text-right tabular-nums whitespace-nowrap">
                                        <div class="font-medium text-gray-900">{{ $fmt($c['pendiente']) }}</div>
                                        @if($c['abonado'] > 0)
                                            <div class="text-xs text-gray-500">abonó {{ $fmt($c['abonado']) }}</div>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-4 whitespace-nowrap">
                                        @if($c['vencido'])
                                            <span class="inline-flex items-center gap-1 text-xs font-medium text-orange-800">
                                                <svg class="w-3.5 h-3.5 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                Atrasado {{ $c['dias'] }} {{ $c['dias'] === 1 ? 'día' : 'días' }}
                                            </span>
                                            @if($c['debe_desde'])
                                                <div class="text-xs text-gray-500">debe desde {{ \Carbon\Carbon::parse($c['debe_desde'])->format('d/m/Y') }}</div>
                                            @endif
                                        @elseif($c['dias'] === 0)
                                            <span class="text-xs font-medium text-gray-800">Vence hoy</span>
                                        @else
                                            <span class="text-xs text-gray-500">Vence en {{ -$c['dias'] }} {{ $c['dias'] === -1 ? 'día' : 'días' }}</span>
                                        @endif
                                    </td>
                                    <td class="py-2 text-right whitespace-nowrap">
                                        <a href="{{ route('pagos.create', ['cliente_id' => $c['cliente_id'], 'servicio_id' => $c['servicio_id']]) }}"
                                           class="text-xs font-medium text-blue-700 hover:underline">Registrar pago</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif

    <!-- 2. Por fecha de cobro: cuándo entró el dinero -->
    <div class="bg-white rounded-lg shadow-sm p-5">
        <x-reportes.barras
            :datos="$ingresos"
            :simbolo="$simbolo"
            titulo="Ingresos por fecha de cobro"
            descripcion="Cuándo entró el dinero, sin importar qué vencimiento pagó. Últimos 12 meses; el mes en curso está incompleto."
            unidad-cantidad="pagos"
            :ancho="1240" />
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <!-- Proyección -->
        <div class="bg-white rounded-lg shadow-sm p-5 xl:col-span-2">
            <x-reportes.barras
                :datos="$proyeccion"
                :simbolo="$simbolo"
                titulo="Vencimientos esperados por mes"
                descripcion="Próximos 12 meses desde hoy, según vencimiento y periodo de cada servicio activo. No incluye la deuda ya vencida."
                unidad-cantidad="vencimientos"
                :destacar-ultimo="false"
                :ancho="820" />
        </div>

        <!-- Composición del ingreso recurrente -->
        <div class="bg-white rounded-lg shadow-sm p-5">
            <div class="text-sm font-semibold viz-ink">Ingreso recurrente por tipo de periodo</div>
            <div class="text-xs viz-ink-2 mt-0.5 mb-3">Precio llevado a su equivalente mensual (trienal ÷ 36, anual ÷ 12, semestral ÷ 6, trimestral ÷ 3).</div>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs viz-ink-2">
                        <th class="py-1.5 font-medium">Periodo</th>
                        <th class="py-1.5 font-medium text-right">Servicios</th>
                        <th class="py-1.5 font-medium text-right">Al mes</th>
                    </tr>
                </thead>
                <tbody class="tabular-nums viz-ink">
                    @forelse($recurrente['por_periodo'] as $fila)
                        <tr class="border-t border-gray-100">
                            <td class="py-1.5">{{ $periodos[$fila['periodo']] ?? ucfirst($fila['periodo']) }}</td>
                            <td class="py-1.5 text-right">{{ $fila['servicios'] }}</td>
                            <td class="py-1.5 text-right">{{ $fmt($fila['mensual']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-3 text-center viz-ink-2">Sin servicios activos</td></tr>
                    @endforelse
                </tbody>
                @if($recurrente['por_periodo'])
                    <tfoot>
                        <tr class="border-t border-gray-300 font-semibold tabular-nums">
                            <td class="py-1.5">Total</td>
                            <td class="py-1.5 text-right">{{ $recurrente['servicios'] }}</td>
                            <td class="py-1.5 text-right">{{ $fmt($recurrente['mensual']) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>

    <!-- Cartera vencida -->
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <div class="bg-white rounded-lg shadow-sm p-5">
            <div class="text-sm font-semibold viz-ink">Cartera vencida por antigüedad</div>
            <div class="text-xs viz-ink-2 mt-0.5 mb-4">Saldo pendiente del periodo vencido, por días de atraso.</div>

            <div class="space-y-3" role="list">
                @foreach($cartera['tramos'] as $i => $tramo)
                    <div role="listitem" tabindex="0"
                         aria-label="{{ $tramo['etiqueta'] }}: {{ $fmt($tramo['total']) }}, {{ $tramo['servicios'] }} servicios"
                         class="focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 rounded">
                        <div class="flex items-baseline justify-between text-xs mb-1">
                            <span class="viz-ink-2">{{ $tramo['etiqueta'] }}</span>
                            <span class="viz-ink font-semibold tabular-nums">
                                {{ $fmt($tramo['total']) }}
                                <span class="font-normal viz-ink-2">· {{ $tramo['servicios'] }} {{ $tramo['servicios'] === 1 ? 'servicio' : 'servicios' }}</span>
                            </span>
                        </div>
                        <div class="h-2 rounded-full" style="background: var(--viz-grid)">
                            @if($tramo['total'] > 0)
                                <div class="h-2 rounded-full"
                                     style="width: {{ max(1.5, $tramo['total'] / $maxTramo * 100) }}%; background: {{ $rampaTramos[$i] }}"></div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <p class="mt-4 text-xs viz-ink-2">
                Mismo criterio que Pagos Pendientes: por cada servicio vencido se cuenta el saldo de un periodo.
                Los periodos posteriores no facturados no se acumulan.
            </p>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-5 xl:col-span-2">
            <div class="flex items-baseline justify-between mb-3">
                <div>
                    <div class="text-sm font-semibold viz-ink">Clientes con mayor deuda vencida</div>
                    <div class="text-xs viz-ink-2 mt-0.5">Top {{ count($cartera['top_clientes']) }} de {{ $cartera['clientes'] }}</div>
                </div>
                <a href="{{ route('pagos-pendientes.index') }}" class="text-xs text-blue-600 hover:text-blue-800">Ir a Pagos Pendientes →</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs viz-ink-2">
                            <th class="py-1.5 font-medium">Cliente</th>
                            <th class="py-1.5 font-medium text-right">Servicios</th>
                            <th class="py-1.5 font-medium text-right">Mayor atraso</th>
                            <th class="py-1.5 font-medium text-right">Deuda</th>
                        </tr>
                    </thead>
                    <tbody class="viz-ink tabular-nums">
                        @forelse($cartera['top_clientes'] as $c)
                            <tr class="border-t border-gray-100">
                                <td class="py-1.5 pr-3">
                                    <div class="truncate max-w-xs" title="{{ $c['razon_social'] }}">{{ $c['razon_social'] }}</div>
                                    <div class="text-xs viz-ink-2">RUC {{ $c['ruc'] }}</div>
                                </td>
                                <td class="py-1.5 text-right">{{ $c['servicios'] }}</td>
                                <td class="py-1.5 text-right">{{ $c['dias_max'] }} días</td>
                                <td class="py-1.5 text-right font-semibold">{{ $fmt($c['total']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-6 text-center viz-ink-2">No hay deuda vencida en esta moneda</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Bajas: pérdidas y no renovaciones -->
    <div class="bg-white rounded-lg shadow-sm p-5">
        <div class="text-sm font-semibold viz-ink">Bajas de los últimos 12 meses</div>
        <div class="text-xs viz-ink-2 mt-0.5 mb-4">
            Lo que quedó sin pagar al dar de baja un servicio. <strong>Se fue debiendo</strong> es pérdida: el servicio se usó y no se pagó.
            <strong>No renovó</strong> no es pérdida: un adelantado que no pagó el periodo siguiente. Lo cobrado después de la baja es <strong>recuperado</strong>.
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4">
            <div class="rounded-lg border border-gray-200 p-3">
                <div class="text-xs viz-ink-2">Se fueron debiendo (pérdida)</div>
                <div class="text-xl font-semibold tabular-nums {{ $bajas['perdida'] > 0 ? 'text-red-600' : 'viz-ink' }}">{{ $fmt($bajas['perdida']) }}</div>
                <div class="text-xs viz-ink-2">{{ $bajas['con_perdida'] }} {{ $bajas['con_perdida'] === 1 ? 'servicio' : 'servicios' }}</div>
            </div>
            <div class="rounded-lg border border-gray-200 p-3">
                <div class="text-xs viz-ink-2">No renovaron</div>
                <div class="text-xl font-semibold tabular-nums viz-ink">{{ $fmt($bajas['no_renovado']) }}</div>
                <div class="text-xs viz-ink-2">{{ $bajas['no_renovaron'] }} {{ $bajas['no_renovaron'] === 1 ? 'servicio' : 'servicios' }}</div>
            </div>
            <div class="rounded-lg border border-gray-200 p-3">
                <div class="text-xs viz-ink-2">Recuperado después de la baja</div>
                <div class="text-xl font-semibold tabular-nums {{ $bajas['recuperado'] > 0 ? 'text-green-600' : 'viz-ink' }}">{{ $fmt($bajas['recuperado']) }}</div>
            </div>
        </div>

        @php($mesesConBajas = collect($bajas['meses'])->filter(fn ($m) => $m['perdida'] > 0 || $m['no_renovado'] > 0 || $m['recuperado'] > 0))
        @if($mesesConBajas->isNotEmpty())
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs viz-ink-2">
                                <th class="py-1.5 font-medium">Mes</th>
                                <th class="py-1.5 font-medium text-right">Pérdida</th>
                                <th class="py-1.5 font-medium text-right">No renovado</th>
                                <th class="py-1.5 font-medium text-right">Recuperado</th>
                            </tr>
                        </thead>
                        <tbody class="viz-ink tabular-nums">
                            @foreach($mesesConBajas as $m)
                                <tr class="border-t border-gray-100">
                                    <td class="py-1.5 capitalize">{{ $m['etiqueta'] }}</td>
                                    <td class="py-1.5 text-right {{ $m['perdida'] > 0 ? 'text-red-600 font-semibold' : '' }}">{{ $fmt($m['perdida']) }}</td>
                                    <td class="py-1.5 text-right">{{ $fmt($m['no_renovado']) }}</td>
                                    <td class="py-1.5 text-right {{ $m['recuperado'] > 0 ? 'text-green-600' : '' }}">{{ $fmt($m['recuperado']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs viz-ink-2">
                                <th class="py-1.5 font-medium">Cliente</th>
                                <th class="py-1.5 font-medium">Baja</th>
                                <th class="py-1.5 font-medium text-right">Monto</th>
                            </tr>
                        </thead>
                        <tbody class="viz-ink tabular-nums">
                            @foreach($bajas['detalle'] as $d)
                                <tr class="border-t border-gray-100">
                                    <td class="py-1.5 pr-3">
                                        <a href="{{ route('servicios.show', $d['servicio_id']) }}" class="truncate max-w-xs block hover:text-blue-600" title="{{ $d['razon_social'] }}">{{ $d['razon_social'] }}</a>
                                        <div class="text-xs viz-ink-2">{{ $d['servicio'] }}{{ $d['modalidad'] === 'adelantado' ? ' · Adelantado' : '' }}</div>
                                    </td>
                                    <td class="py-1.5 pr-3 whitespace-nowrap">{{ $d['fecha'] }}</td>
                                    <td class="py-1.5 text-right whitespace-nowrap">
                                        @if($d['perdida'] > 0)
                                            <div class="text-red-600 font-semibold">{{ $fmt($d['perdida']) }} <span class="font-normal text-xs">pérdida</span></div>
                                        @endif
                                        @if($d['no_renovado'] > 0)
                                            <div>{{ $fmt($d['no_renovado']) }} <span class="text-xs viz-ink-2">no renovó</span></div>
                                        @endif
                                        @if($d['recuperado'] > 0)
                                            <div class="text-green-600 text-xs">recuperado {{ $fmt($d['recuperado']) }}</div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @else
            <p class="py-4 text-center text-sm viz-ink-2">Sin bajas con pagos pendientes en este periodo. Se registran al usar "Dar de baja" en un servicio.</p>
        @endif
    </div>
</div>
@endsection
