@extends('layouts.app')

@section('title', 'Detalle del Servicio')

@php
    $dinero = fn ($v) => \App\Models\HistorialPago::simbolo($servicio->moneda) . ' ' . number_format((float) $v, 2);
    $hoy = \Carbon\Carbon::now('America/Lima')->startOfDay();
    $dias = $servicio->fecha_vencimiento ? (int) $hoy->diffInDays($servicio->fecha_vencimiento, false) : null;
    $activo = $servicio->estado === 'activo';
    $saldo = max(0, (float) $servicio->precio - (float) $servicio->monto_abonado);
    $periodos = ['mensual' => 'Mensual', 'trimestral' => 'Trimestral', 'semestral' => 'Semestral', 'anual' => 'Anual', 'trienal' => 'Trienal'];
    $estados = [
        'activo' => ['Activo', 'bg-green-50 text-green-700 ring-green-600/20'],
        'suspendido' => ['Suspendido', 'bg-yellow-50 text-yellow-800 ring-yellow-600/20'],
        'cancelado' => ['Cancelado', 'bg-gray-50 text-gray-600 ring-gray-500/20'],
    ];
    [$estadoNombre, $estadoClase] = $estados[$servicio->estado] ?? [ucfirst($servicio->estado), $estados['cancelado'][1]];
    $abrir = fn ($id) => "document.getElementById('{$id}').classList.remove('hidden')";
@endphp

@section('actions')
    <div class="flex items-center gap-2">
        @if($servicio->estado !== 'cancelado')
            <a href="{{ route('pagos.create', ['cliente_id' => $servicio->cliente_id, 'servicio_id' => $servicio->id]) }}"
               class="inline-flex items-center px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 transition-colors">
                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                </svg>
                Registrar pago
            </a>
        @elseif($servicio->baja && ($servicio->baja->monto_perdida > 0 || $servicio->baja->monto_no_renovado > 0))
            <a href="{{ route('pagos.create', ['cliente_id' => $servicio->cliente_id, 'servicio_id' => $servicio->id]) }}"
               class="inline-flex items-center px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 transition-colors">
                Registrar pago recuperado
            </a>
        @endif

        <a href="{{ route('servicios.edit', $servicio) }}"
           class="hidden sm:inline-flex items-center px-3 py-2 border border-gray-300 bg-white text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-50">
            <svg class="w-4 h-4 mr-2 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
            </svg>
            Editar
        </a>

        <x-menu-acciones>
            <x-menu-acciones.item href="{{ route('servicios.edit', $servicio) }}" class="sm:hidden"
                icono="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                Editar
            </x-menu-acciones.item>
            @if($activo)
                <x-menu-acciones.item onclick="abrirModalMigrar()" color="text-blue-600"
                    icono="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4">
                    Migrar plan
                </x-menu-acciones.item>
                <x-menu-acciones.item onclick="{{ $abrir('suspender-form') }}" color="text-yellow-600"
                    icono="M10 9v6m4-6v6m7-3a9 9 0 11-18 0 9 9 0 0118 0z">
                    Suspender
                </x-menu-acciones.item>
            @endif
            @if($servicio->estado === 'suspendido')
                <x-menu-acciones.item onclick="{{ $abrir('reactivar-form') }}" color="text-green-600"
                    icono="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                    Reactivar
                </x-menu-acciones.item>
            @endif
            <x-menu-acciones.item href="{{ route('clientes.show', $servicio->cliente_id) }}"
                icono="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z">
                Ver cliente
            </x-menu-acciones.item>
            <x-menu-acciones.item href="{{ route('bitacora.index', ['entidad' => 'servicio', 'id' => $servicio->id]) }}"
                icono="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z">
                Historial de cambios
            </x-menu-acciones.item>
            @if($previaBaja)
                <div class="my-1 border-t border-gray-100"></div>
                <x-menu-acciones.item onclick="{{ $abrir('baja-form') }}" :peligro="true"
                    icono="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636">
                    Dar de baja
                </x-menu-acciones.item>
            @endif
        </x-menu-acciones>
    </div>
@endsection

@section('content')
<div class="space-y-6">
    <a href="{{ route('servicios.index') }}" class="inline-flex items-center text-sm text-gray-500 hover:text-gray-700">
        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
        </svg>
        Servicios
    </a>

    <!-- Encabezado -->
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <h1 class="text-xl font-semibold text-gray-900">{{ $servicio->catalogoServicio->nombre }}</h1>
            <p class="text-sm text-gray-500 truncate">
                <a href="{{ route('clientes.show', $servicio->cliente_id) }}" class="hover:text-blue-600">{{ $servicio->cliente->razon_social }}</a>
                · RUC {{ $servicio->cliente->ruc }}
            </p>
        </div>
        <div class="flex flex-wrap gap-1.5">
            <span class="inline-flex items-center px-2.5 py-0.5 text-xs font-medium rounded-full ring-1 ring-inset {{ $estadoClase }}">{{ $estadoNombre }}</span>
            <span class="inline-flex items-center px-2.5 py-0.5 text-xs font-medium rounded-full ring-1 ring-inset bg-gray-50 text-gray-700 ring-gray-500/20">{{ $periodos[$servicio->periodo_facturacion] ?? ucfirst($servicio->periodo_facturacion) }}</span>
            <span class="inline-flex items-center px-2.5 py-0.5 text-xs font-medium rounded-full ring-1 ring-inset {{ $servicio->esAdelantado() ? 'bg-blue-50 text-blue-700 ring-blue-600/20' : 'bg-gray-50 text-gray-700 ring-gray-500/20' }}">
                {{ $servicio->esAdelantado() ? 'Cobro adelantado' : 'Cobro al vencer' }}
            </span>
        </div>
    </div>

    @if($servicio->motivo_suspension && $servicio->estado !== 'activo')
        <div class="rounded-lg border {{ $servicio->estado === 'cancelado' ? 'border-gray-200 bg-gray-50 text-gray-700' : 'border-yellow-300 bg-yellow-50 text-yellow-800' }} px-4 py-3 text-sm">
            <strong>{{ $servicio->estado === 'cancelado' ? 'Motivo de la baja' : 'Motivo de la suspensión' }}:</strong> {{ $servicio->motivo_suspension }}
        </div>
    @endif

    <!-- Indicadores -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-white rounded-lg shadow-sm p-5">
            <p class="text-sm text-gray-500">Precio</p>
            <p class="mt-1 text-2xl font-semibold text-gray-900 tabular-nums">{{ $dinero($servicio->precio) }}</p>
            <p class="mt-1 text-xs text-gray-500">
                por periodo {{ strtolower($periodos[$servicio->periodo_facturacion] ?? $servicio->periodo_facturacion) }}
                · {{ $servicio->esAdelantado() ? 'paga al inicio' : 'paga al final' }}
            </p>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-5">
            <p class="text-sm text-gray-500">{{ $servicio->esperaPrimerPago() ? 'Primer pago' : 'Próximo cobro' }}</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums {{ $activo && $dias !== null && $dias < 0 ? 'text-red-700' : 'text-gray-900' }}">
                {{ $servicio->fecha_vencimiento?->format('d/m/Y') ?? '—' }}
            </p>
            <p class="mt-1 text-xs text-gray-500">
                @if(!$activo)
                    Servicio {{ strtolower($estadoNombre) }}: no se cobra
                @elseif($dias === null)
                    Sin fecha de vencimiento
                @elseif($dias < 0)
                    <span class="font-semibold" style="color: #b42324">Vencido hace {{ abs($dias) }} {{ abs($dias) === 1 ? 'día' : 'días' }}</span>
                @elseif($dias === 0)
                    Vence hoy
                @else
                    Vence en {{ $dias }} {{ $dias === 1 ? 'día' : 'días' }}
                @endif
                @if($servicio->esperaPrimerPago())
                    · al pagarlo, cubierto hasta el {{ \Carbon\Carbon::parse(\App\Services\PagoService::finPrimerPeriodo($servicio->fecha_inicio->format('Y-m-d'), $servicio->periodo_facturacion))->format('d/m/Y') }}
                @endif
            </p>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-5">
            <p class="text-sm text-gray-500">Saldo del periodo</p>
            <p class="mt-1 text-2xl font-semibold text-gray-900 tabular-nums">{{ $dinero($saldo) }}</p>
            <p class="mt-1 text-xs text-gray-500">
                {{ (float) $servicio->monto_abonado > 0 ? 'Abonado ' . $dinero($servicio->monto_abonado) . ' de ' . $dinero($servicio->precio) : 'Sin abonos parciales' }}
            </p>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-5">
            <p class="text-sm text-gray-500">Inicio del servicio</p>
            <p class="mt-1 text-2xl font-semibold text-gray-900 tabular-nums">{{ $servicio->fecha_inicio?->format('d/m/Y') ?? '—' }}</p>
            <p class="mt-1 text-xs text-gray-500">
                {{ $servicio->auto_renovacion ? 'Se renueva solo' : 'Sin renovación automática' }}
                @if($servicio->fecha_ultima_factura)
                    · último pago {{ $servicio->fecha_ultima_factura->format('d/m/Y') }}
                @endif
            </p>
        </div>
    </div>

    <!-- Acceso en la app aliada -->
    @if($acceso)
        @php
            $fechaTxt = fn ($f) => $f ? \Carbon\Carbon::parse($f)->format('d/m/Y') : '—';
            $hora = \App\Services\Aliados\EstadoAcceso::HORA_CORTE . ':00';
            $chip = [
                'al_dia' => 'bg-green-50 text-green-700 ring-green-600/20',
                'por_vencer' => 'bg-yellow-50 text-yellow-800 ring-yellow-600/20',
                'vencido' => 'bg-orange-50 text-orange-700 ring-orange-600/20',
                'cortado' => 'bg-red-50 text-red-700 ring-red-600/20',
                'baja' => 'bg-gray-50 text-gray-600 ring-gray-500/20',
            ][$acceso['estado']];
            $puedeProrroga = $servicio->estado === 'activo' && in_array($acceso['estado'], ['por_vencer', 'vencido', 'cortado'], true);
        @endphp
        <div class="bg-white rounded-lg shadow-sm p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-sm font-semibold text-gray-900">Acceso en {{ $acceso['app']->nombre }}</span>
                        <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full ring-1 ring-inset {{ $chip }}">{{ \App\Services\Aliados\EstadoAcceso::NOMBRES[$acceso['estado']] }}</span>
                        <span class="text-xs text-gray-500">{{ $acceso['acceso'] === 'permitido' ? 'Puede usar el servicio' : 'Acceso bloqueado' }}</span>
                    </div>
                    <p class="mt-1 text-sm text-gray-700">
                        @switch($acceso['estado'])
                            @case('al_dia')
                                La cinta de aviso aparece desde el {{ $fechaTxt($servicio->fecha_vencimiento?->copy()->subDays(\App\Services\Aliados\EstadoAcceso::DIAS_AVISO)) }}.
                                @break
                            @case('por_vencer')
                                {{ $acceso['dias_para_vencer'] === 0 ? 'Vence hoy' : 'Vence el ' . $fechaTxt($acceso['fecha_vencimiento']) }}; el cliente ya ve la cinta. Si no paga, se corta el {{ $fechaTxt($acceso['fecha_corte']) }} a las {{ $hora }}.
                                @break
                            @case('vencido')
                                Lleva {{ $acceso['dias_vencido'] }} {{ $acceso['dias_vencido'] === 1 ? 'día' : 'días' }} vencido. Se corta el <strong>{{ $fechaTxt($acceso['fecha_corte']) }} a las {{ $hora }}</strong>{{ $acceso['prorroga'] ? ($servicio->prorroga_pago_id ? ', por la prórroga del abono' : ', por la prórroga manual') : '' }}.
                                @break
                            @case('cortado')
                                @if($acceso['motivo'] === 'suspendido')
                                    Cortado porque el servicio está suspendido. Al reactivarlo vuelve a las reglas normales.
                                @else
                                    Cortado desde el {{ $fechaTxt($acceso['fecha_corte']) }} a las {{ $hora }} por falta de pago{{ $acceso['prorroga'] ? ' (ya se usó la prórroga de este periodo)' : '' }}. Se reactiva al registrar un pago o al dar una prórroga.
                                @endif
                                @break
                            @default
                                El servicio está dado de baja.
                        @endswitch
                    </p>
                    <p class="mt-1 text-xs text-gray-500">
                        Gracia de {{ \App\Services\Aliados\EstadoAcceso::diasGracia($servicio) }} días ({{ $servicio->esAdelantado() ? 'cobro adelantado' : 'cobro al vencer' }}). Un pago parcial reactiva y da una sola prórroga por periodo.
                    </p>
                </div>
                @if($puedeProrroga)
                    <button type="button" onclick="{{ $abrir('prorroga-form') }}"
                            class="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium rounded-lg border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                        <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        Dar prórroga
                    </button>
                @endif
            </div>
        </div>
    @endif

    <!-- Baja -->
    @if($servicio->baja)
        @php($b = $servicio->baja)
        <div class="bg-white rounded-lg shadow-sm p-5">
            <div class="text-sm font-semibold text-gray-900">Baja del {{ $b->fecha_baja->format('d/m/Y') }}</div>
            <div class="text-xs text-gray-500 mt-0.5 mb-4">
                Lo que quedó sin pagar al darlo de baja{{ $b->debe_desde ? ', debía desde el ' . $b->debe_desde->format('d/m/Y') : '' }}.
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="rounded-lg border border-gray-200 p-3">
                    <div class="text-xs text-gray-500">Se fue debiendo (pérdida)</div>
                    <div class="text-xl font-semibold tabular-nums {{ $b->monto_perdida > 0 ? 'text-red-700' : 'text-gray-900' }}">{{ $dinero($b->monto_perdida) }}</div>
                    <div class="text-xs text-gray-500">{{ $b->periodos_perdida }} {{ $b->periodos_perdida === 1 ? 'periodo usado' : 'periodos usados' }} sin pagar</div>
                </div>
                <div class="rounded-lg border border-gray-200 p-3">
                    <div class="text-xs text-gray-500">No renovó</div>
                    <div class="text-xl font-semibold tabular-nums text-gray-900">{{ $dinero($b->monto_no_renovado) }}</div>
                    <div class="text-xs text-gray-500">No es pérdida: el periodo no se usó</div>
                </div>
                <div class="rounded-lg border border-gray-200 p-3">
                    <div class="text-xs text-gray-500">Recuperado después de la baja</div>
                    <div class="text-xl font-semibold tabular-nums {{ $recuperado > 0 ? 'text-green-700' : 'text-gray-900' }}">{{ $dinero($recuperado) }}</div>
                </div>
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <!-- Pagos -->
        <div class="bg-white rounded-lg shadow-sm p-5 xl:col-span-2">
            <div class="flex items-baseline justify-between mb-3">
                <div>
                    <div class="text-sm font-semibold text-gray-900">Pagos de este servicio</div>
                    <div class="text-xs text-gray-500 mt-0.5">{{ $pagos->isEmpty() ? 'Desde que se registra el detalle de cada pago' : 'Últimos ' . $pagos->count() . ', con el vencimiento que movió cada uno' }}</div>
                </div>
                <a href="{{ route('pagos.index') }}" class="text-xs text-blue-600 hover:text-blue-800">Ir a Gestión de Pagos →</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs text-gray-500">
                            <th class="py-1.5 font-medium">Fecha</th>
                            <th class="py-1.5 font-medium">Pago</th>
                            <th class="py-1.5 font-medium text-right">Monto</th>
                            <th class="py-1.5 font-medium text-right">Vencimiento</th>
                        </tr>
                    </thead>
                    <tbody class="text-gray-900 tabular-nums">
                        @forelse($pagos as $a)
                            @php($anulado = $a->pago?->estaAnulado())
                            <tr class="border-t border-gray-100 {{ $anulado ? 'text-gray-400 line-through' : '' }}">
                                <td class="py-1.5 pr-3 whitespace-nowrap">{{ $a->pago?->fecha_pago?->format('d/m/Y') ?? '—' }}</td>
                                <td class="py-1.5 pr-3 whitespace-nowrap">
                                    #{{ $a->pago_id }} · {{ ucfirst($a->pago->metodo_pago ?? '') }}
                                    @if($anulado)
                                        <span class="no-underline text-xs text-red-600">(anulado)</span>
                                    @endif
                                </td>
                                <td class="py-1.5 text-right whitespace-nowrap">{{ $dinero($a->monto) }}</td>
                                <td class="py-1.5 text-right whitespace-nowrap text-xs text-gray-500">
                                    @if($a->periodos_renovados > 0)
                                        {{ $a->fecha_vencimiento_anterior?->format('d/m/Y') }} → {{ $a->fecha_vencimiento_nueva?->format('d/m/Y') }}
                                    @else
                                        Abono parcial
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-6 text-center text-gray-500">Aún no hay pagos registrados para este servicio</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Cliente y servicio -->
        <div class="bg-white rounded-lg shadow-sm p-5">
            <div class="text-sm font-semibold text-gray-900 mb-3">Datos</div>
            <dl class="space-y-3 text-sm">
                <div>
                    <dt class="text-xs text-gray-500">Cliente</dt>
                    <dd class="text-gray-900">
                        <a href="{{ route('clientes.show', $servicio->cliente_id) }}" class="hover:text-blue-600">{{ $servicio->cliente->razon_social }}</a>
                    </dd>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <dt class="text-xs text-gray-500">RUC</dt>
                        <dd class="text-gray-900 tabular-nums">{{ $servicio->cliente->ruc }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-500">WhatsApp</dt>
                        <dd class="text-gray-900 tabular-nums">{{ $servicio->cliente->whatsapp ?: '—' }}</dd>
                    </div>
                </div>
                <div class="border-t border-gray-100 pt-3">
                    <dt class="text-xs text-gray-500">Servicio</dt>
                    <dd class="text-gray-900">{{ $servicio->catalogoServicio->nombre }}</dd>
                    @if($servicio->catalogoServicio->categoria)
                        <dd class="text-xs text-gray-500">{{ $servicio->catalogoServicio->categoria }}</dd>
                    @endif
                </div>
                @if($servicio->catalogoServicio->descripcion)
                    <div>
                        <dt class="text-xs text-gray-500">Descripción</dt>
                        <dd class="text-gray-700">{{ $servicio->catalogoServicio->descripcion }}</dd>
                    </div>
                @endif
                @if($servicio->notas)
                    <div class="border-t border-gray-100 pt-3">
                        <dt class="text-xs text-gray-500">Notas</dt>
                        <dd class="text-gray-700 whitespace-pre-line">{{ $servicio->notas }}</dd>
                    </div>
                @endif
            </dl>
        </div>
    </div>

    <!-- Historial de envíos -->
    @if($servicio->envios->count() > 0)
        <div class="bg-white rounded-lg shadow-sm p-5">
            <div class="text-sm font-semibold text-gray-900">Órdenes de pago enviadas</div>
            <div class="text-xs text-gray-500 mt-0.5 mb-3">Últimos {{ min(10, $servicio->envios->count()) }} envíos por WhatsApp</div>
            <table class="w-full text-sm">
                <tbody class="text-gray-900">
                    @foreach($servicio->envios->sortByDesc('fecha_envio')->take(10) as $envio)
                        <tr class="border-t border-gray-100">
                            <td class="py-1.5 pr-3">{{ $envio->tipo_envio_nombre }}</td>
                            <td class="py-1.5 pr-3 text-gray-500 tabular-nums whitespace-nowrap">{{ $envio->fecha_envio?->format('d/m/Y H:i') }}</td>
                            <td class="py-1.5 text-right">
                                <span class="px-2 py-0.5 text-xs font-medium rounded-full {{ $envio->estado_badge_class }}">{{ $envio->estado_nombre }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>


@if($previaBaja)
@php($sim = \App\Models\HistorialPago::simbolo($servicio->moneda))
<!-- Formulario Dar de baja (oculto) -->
<div id="baja-form" class="hidden fixed inset-0 bg-gray-600/50 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-lg p-6 max-w-md w-full">
        <h3 class="text-lg font-medium text-gray-900 mb-2">Dar de baja el servicio</h3>
        <p class="text-sm text-gray-600 mb-4">El servicio queda cancelado y deja de cobrarse. Esto no se puede deshacer.</p>

        <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 mb-4 text-sm space-y-1">
            @if($previaBaja['periodos_perdida'] === 0 && $previaBaja['periodos_no_renovados'] === 0)
                <p class="text-gray-700">Está al día: no queda nada pendiente.</p>
            @endif
            @if($previaBaja['periodos_perdida'] > 0)
                <p class="text-red-700"><strong>Se va debiendo {{ $sim }} {{ number_format((float) $previaBaja['monto_perdida'], 2) }}</strong>
                    ({{ $previaBaja['periodos_perdida'] }} {{ $previaBaja['periodos_perdida'] === 1 ? 'periodo usado' : 'periodos usados' }} sin pagar): queda como pérdida.</p>
            @endif
            @if($previaBaja['periodos_no_renovados'] > 0)
                <p class="text-gray-700"><strong>No renovó {{ $sim }} {{ number_format((float) $previaBaja['monto_no_renovado'], 2) }}</strong>: no es pérdida, el periodo no se pagó por adelantado.</p>
            @endif
        </div>

        <form action="{{ route('servicios.destroy', $servicio) }}" method="POST">
            @csrf
            @method('DELETE')
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-2">Motivo</label>
                <textarea name="motivo" rows="3" placeholder="Ej: El cliente ya no renovó"
                          class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500"></textarea>
            </div>
            <div class="flex justify-end gap-3">
                <button type="button" onclick="document.getElementById('baja-form').classList.add('hidden')"
                        class="px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Volver
                </button>
                <button type="submit"
                        class="px-4 py-2 bg-red-600 text-white rounded-md text-sm font-medium hover:bg-red-700">
                    Dar de baja
                </button>
            </div>
        </form>
    </div>
</div>
@endif

<!-- Formulario Suspender (oculto) -->
<div id="suspender-form" class="hidden fixed inset-0 bg-gray-600/50 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-lg p-6 max-w-md w-full">
        <h3 class="text-lg font-medium text-gray-900 mb-4">Suspender Servicio</h3>
        <form action="{{ route('servicios.suspender', $servicio) }}" method="POST">
            @csrf
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-2">Motivo de Suspensión *</label>
                <textarea name="motivo" rows="3" required
                          class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500"></textarea>
            </div>
            <div class="flex justify-end gap-3">
                <button type="button" onclick="document.getElementById('suspender-form').classList.add('hidden')"
                        class="px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Cancelar
                </button>
                <button type="submit"
                        class="px-4 py-2 bg-gray-900 text-white rounded-md text-sm font-medium hover:bg-gray-700">
                    Suspender
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Formulario Prórroga (oculto) -->
@if($acceso)
<div id="prorroga-form" class="hidden fixed inset-0 bg-gray-600/50 flex items-center justify-center z-50 p-4" role="dialog" aria-modal="true" aria-labelledby="titulo-prorroga">
    <div class="bg-white rounded-lg p-6 max-w-md w-full">
        <h3 id="titulo-prorroga" class="text-lg font-medium text-gray-900 mb-1">Dar prórroga</h3>
        <p class="text-sm text-gray-500 mb-4">Mueve el corte en {{ $acceso['app']->nombre }} hasta la fecha que elijas, solo para este vencimiento. Si ya está cortado, se reactiva ahora.</p>
        <form action="{{ route('servicios.prorroga', $servicio) }}" method="POST">
            @csrf
            <div class="mb-4">
                <label for="prorroga_hasta" class="block text-sm font-medium text-gray-700 mb-2">Se corta el día *</label>
                <input type="date" id="prorroga_hasta" name="prorroga_hasta" required
                       min="{{ now()->addDay()->format('Y-m-d') }}" max="{{ now()->addDays(90)->format('Y-m-d') }}"
                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                <p class="mt-1 text-xs text-gray-500">A las {{ \App\Services\Aliados\EstadoAcceso::HORA_CORTE }}:00 de ese día, si no se registró el pago completo.</p>
            </div>
            <div class="flex justify-end gap-3">
                <button type="button" onclick="document.getElementById('prorroga-form').classList.add('hidden')"
                        class="px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Cancelar
                </button>
                <button type="submit"
                        class="px-4 py-2 bg-blue-600 text-white rounded-md text-sm font-medium hover:bg-blue-700">
                    Dar prórroga
                </button>
            </div>
        </form>
    </div>
</div>
@endif

<!-- Formulario Reactivar (oculto) -->
<div id="reactivar-form" class="hidden fixed inset-0 bg-gray-600/50 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-lg p-6 max-w-md w-full">
        <h3 class="text-lg font-medium text-gray-900 mb-4">Reactivar Servicio</h3>
        <form action="{{ route('servicios.reactivar', $servicio) }}" method="POST">
            @csrf
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-2">Nueva Fecha de Vencimiento *</label>
                <input type="date" name="nueva_fecha_vencimiento" required
                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
            </div>
            <div class="flex justify-end gap-3">
                <button type="button" onclick="document.getElementById('reactivar-form').classList.add('hidden')"
                        class="px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Cancelar
                </button>
                <button type="submit"
                        class="px-4 py-2 bg-blue-600 text-white rounded-md text-sm font-medium hover:bg-blue-700">
                    Reactivar
                </button>
            </div>
        </form>
    </div>
</div>

@if($migracion)
<!-- Modal Migrar Plan -->
<div id="migrar-form" class="hidden fixed inset-0 bg-gray-600/50 z-50 overflow-y-auto">
    <div class="flex min-h-full items-center justify-center p-4">
    <div class="bg-white rounded-lg w-full max-w-2xl my-8 p-6">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-medium text-gray-900">Migrar a Otro Plan</h3>
            <button type="button" onclick="cerrarModalMigrar()" class="text-gray-400 hover:text-gray-500">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
            <!-- Información del servicio actual -->
            <div class="bg-gray-50 border border-gray-200 rounded-lg p-4 mb-4">
                <h4 class="text-xs font-medium text-gray-500 mb-1">Servicio actual</h4>
                <p class="text-sm font-medium text-gray-900">{{ $servicio->catalogoServicio->nombre }}</p>
                <p class="text-xs text-gray-500 mt-1">{{ $servicio->moneda }} {{ number_format($servicio->precio, 2) }} - {{ ucfirst($servicio->periodo_facturacion) }} · {{ $servicio->modalidad_nombre }}</p>
            </div>

        @if($migracion['situacion'] === 'con_deuda')
            <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-4 text-sm text-red-800">
                Este servicio tiene cobros vencidos desde el {{ $servicio->fecha_vencimiento->format('d/m/Y') }}.
                Registra primero esos pagos y luego cambia el plan.
            </div>
            <div class="flex justify-end gap-3">
                <button type="button" onclick="cerrarModalMigrar()"
                        class="px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50">Cancelar</button>
                <a href="{{ route('pagos.create', ['cliente_id' => $servicio->cliente_id, 'servicio_id' => $servicio->id]) }}"
                   class="px-4 py-2 bg-blue-600 text-white rounded-md text-sm font-medium hover:bg-blue-700">Registrar pago</a>
            </div>
        @else

        <form action="{{ route('servicios.migrar-plan', $servicio) }}" method="POST" id="form-migrar">
            @csrf

            @if($migracion['situacion'] === 'por_confirmar')
                <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4 mb-4 text-sm text-yellow-900">
                    <p>
                        El periodo que vence el {{ $servicio->fecha_vencimiento->format('d/m/Y') }} no figura pagado
                        (saldo: {{ $dinero($migracion['saldo']) }}).
                        <a href="{{ route('pagos.create', ['cliente_id' => $servicio->cliente_id, 'servicio_id' => $servicio->id]) }}"
                           class="font-medium underline">Registra primero ese pago</a> y luego cambia el plan.
                    </p>
                    <label class="mt-3 flex items-start">
                        <input type="checkbox" name="sin_cobrar_periodo" value="1" required @checked(old('sin_cobrar_periodo'))
                               class="mt-0.5 rounded border-gray-300 text-blue-600 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        <span class="ml-2">Ya está cobrado o no se va a cobrar: continuar de todos modos</span>
                    </label>
                </div>
            @endif

            <!-- Selector de nuevo servicio -->
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-2">Nuevo Plan *</label>
                <div id="loading-servicios" class="text-sm text-gray-500">Cargando servicios disponibles...</div>
                <select name="nuevo_servicio_id" id="nuevo_servicio_id" required
                        class="hidden w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500"
                        onchange="actualizarPrecioSugerido()">
                    <option value="">Seleccione un plan</option>
                </select>
                <p class="mt-1 text-xs text-gray-500">Solo se muestran planes de la misma categoría</p>
            </div>

            <!-- Periodo y modalidad -->
            <div class="mb-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="migrar_periodo" class="block text-sm font-medium text-gray-700 mb-2">Periodo *</label>
                    <select name="periodo_facturacion" id="migrar_periodo" required onchange="sugerirFechaMigracion()"
                            class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        @foreach($periodos as $valor => $nombre)
                            <option value="{{ $valor }}" @selected(old('periodo_facturacion', 'anual') === $valor)>{{ $nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="migrar_modalidad" class="block text-sm font-medium text-gray-700 mb-2">Modalidad de cobro *</label>
                    <select name="modalidad_cobro" id="migrar_modalidad" required onchange="cambiarModalidadMigracion()"
                            class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        <option value="adelantado" @selected(old('modalidad_cobro', 'adelantado') === 'adelantado')>Adelantado (paga al inicio)</option>
                        <option value="vencido" @selected(old('modalidad_cobro') === 'vencido')>Al vencer (paga al final)</option>
                    </select>
                </div>
            </div>

            <!-- Precio -->
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-2">Precio *</label>
                <div class="flex gap-2">
                    <select name="moneda" required class="w-24 rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        <option value="PEN" {{ $servicio->moneda === 'PEN' ? 'selected' : '' }}>PEN</option>
                        <option value="USD" {{ $servicio->moneda === 'USD' ? 'selected' : '' }}>USD</option>
                    </select>
                    <input type="number" name="precio" id="precio" step="0.01" min="0" required
                           class="flex-1 rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500"
                           value="{{ old('precio') }}" placeholder="0.00">
                </div>
                @if((float) $migracion['abono'] > 0)
                    <p class="mt-1 text-xs text-gray-600">El abono de {{ $dinero($migracion['abono']) }} pasa al plan nuevo y se descuenta de este precio.</p>
                @endif
            </div>

            <!-- Fecha de vencimiento -->
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-2">Fecha del Primer Cobro *</label>
                <input type="date" name="fecha_vencimiento" id="fecha_vencimiento" required value="{{ old('fecha_vencimiento') }}"
                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                <p class="mt-1 text-xs text-gray-600" id="fecha-sugerencia"></p>
            </div>

            <!-- Generar orden de pago ahora -->
            <div class="mb-4">
                <label class="flex items-start">
                    <input type="checkbox" name="generar_orden_inmediata" id="generar_orden_inmediata" value="1" @checked(!$errors->any() || old('generar_orden_inmediata'))
                           class="mt-1 rounded border-gray-300 text-blue-600 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    <span class="ml-2">
                        <span class="text-sm font-medium text-gray-700">Generar orden de pago inmediatamente</span>
                        <span class="block text-xs text-gray-500 mt-1">
                            Si marcas esta opción, el servicio aparecerá automáticamente en "Órdenes de Pago" para que puedas enviar la orden al cliente de inmediato.
                            <strong>Recomendado cuando el cliente debe pagar ahora.</strong>
                        </span>
                    </span>
                </label>
            </div>

            <!-- Motivo (opcional) -->
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-2">Motivo de Migración (opcional)</label>
                <textarea name="motivo_migracion" rows="2"
                          class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500"
                          placeholder="Ej: Cliente solicitó cambio a plan anual para obtener descuento"></textarea>
            </div>

            <!-- Advertencia -->
            <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4 mb-4">
                <h4 class="text-sm font-medium text-yellow-900 mb-1">⚠️ Importante</h4>
                <ul class="text-xs text-yellow-800 space-y-1 list-disc list-inside">
                    <li>El servicio actual será suspendido</li>
                    <li>Se creará un nuevo contrato con el plan seleccionado</li>
                    <li>Se mantendrá trazabilidad completa de la migración</li>
                </ul>
            </div>

            <!-- Botones -->
            <div class="flex justify-end gap-3 mt-6">
                <button type="button" onclick="cerrarModalMigrar()"
                        class="px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Cancelar
                </button>
                <button type="submit"
                        class="px-4 py-2 bg-blue-600 text-white rounded-md text-sm font-medium hover:bg-blue-700">
                    Migrar Plan
                </button>
            </div>
        </form>
        @endif
    </div>
    </div>
</div>

<script>
const fechasMigracion = @js($migracion['fechas']);

function abrirModalMigrar() {
    document.getElementById('migrar-form').classList.remove('hidden');
    if (!document.getElementById('form-migrar')) return; // con deuda: solo se muestra el aviso
    cargarServiciosCompatibles();
    if (!document.getElementById('fecha_vencimiento').value) sugerirFechaMigracion();
}

function cerrarModalMigrar() {
    document.getElementById('migrar-form').classList.add('hidden');
}

async function cargarServiciosCompatibles() {
    const loadingEl = document.getElementById('loading-servicios');
    const selectEl = document.getElementById('nuevo_servicio_id');

    try {
        const response = await fetch(`{{ route('servicios.compatibles') }}?servicio_id={{ $servicio->id }}`);
        const data = await response.json();

        if (data.success) {
            // Limpiar y poblar el select
            selectEl.innerHTML = '<option value="">Seleccione un plan</option>';

            data.data.forEach(servicio => {
                const option = document.createElement('option');
                option.value = servicio.id;
                const esActual = servicio.id === {{ (int) $servicio->servicio_id }};
                option.textContent = servicio.nombre + (esActual ? ' (plan actual)' : '');
                // El precio de catálogo del plan actual es el de su periodo actual: no se sugiere
                option.dataset.precio = esActual ? '' : (servicio.precio_base ?? '');
                option.dataset.moneda = servicio.moneda;
                selectEl.appendChild(option);
            });

            // Mostrar select y ocultar loading
            selectEl.value = @js((string) old('nuevo_servicio_id', ''));
            loadingEl.classList.add('hidden');
            selectEl.classList.remove('hidden');
        } else {
            loadingEl.textContent = 'Error al cargar servicios: ' + data.error;
        }
    } catch (error) {
        console.error('Error:', error);
        loadingEl.textContent = 'Error al cargar servicios disponibles';
    }
}

function actualizarPrecioSugerido() {
    const opcion = document.getElementById('nuevo_servicio_id').selectedOptions[0];
    if (!opcion || !opcion.value) return;

    document.getElementById('precio').value = opcion.dataset.precio ? parseFloat(opcion.dataset.precio).toFixed(2) : '';

    // Si el nombre del plan indica el periodo, se selecciona ("trianual" antes que "anual")
    const nombre = opcion.textContent.toLowerCase();
    const periodo = [
        ['trienal', 'trienal'], ['trianual', 'trienal'], ['3 años', 'trienal'],
        ['mensual', 'mensual'], ['trimestral', 'trimestral'], ['semestral', 'semestral'], ['anual', 'anual'],
    ].find(([texto]) => nombre.includes(texto));
    if (periodo && !nombre.includes('(plan actual)')) {
        document.getElementById('migrar_periodo').value = periodo[1];
        sugerirFechaMigracion();
    }
}

function cambiarModalidadMigracion() {
    // Al vencer se cobra al final del periodo: no corresponde enviar la orden ahora
    document.getElementById('generar_orden_inmediata').checked = document.getElementById('migrar_modalidad').value === 'adelantado';
    sugerirFechaMigracion();
}

function sugerirFechaMigracion() {
    const modalidad = document.getElementById('migrar_modalidad').value;
    const periodo = document.getElementById('migrar_periodo').value;
    const fecha = fechasMigracion[modalidad][periodo];
    const legible = f => f.split('-').reverse().join('/');

    document.getElementById('fecha_vencimiento').value = fecha;
    document.getElementById('fecha-sugerencia').textContent = modalidad === 'adelantado'
        ? `Sugerida: ${legible(fecha)}, donde termina lo ya cubierto. Al pagar queda cubierto hasta el ${legible(fechasMigracion.vencido[periodo])}.`
        : `Sugerida: ${legible(fecha)}, al terminar el primer periodo del plan nuevo.`;
}

// Cerrar modal al hacer clic fuera
document.getElementById('migrar-form')?.addEventListener('click', function(e) {
    if (e.target === this) {
        cerrarModalMigrar();
    }
});

@if($errors->any() && old('nuevo_servicio_id'))
abrirModalMigrar();
@endif
</script>
@endif
@endsection
