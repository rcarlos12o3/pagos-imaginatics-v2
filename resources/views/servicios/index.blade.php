@extends('layouts.app')

@section('title', 'Servicios Contratados')

@section('actions')
    <a href="{{ route('servicios.create') }}"
       class="inline-flex items-center px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 transition-colors">
        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
        </svg>
        Nuevo Servicio
    </a>
@endsection

@section('content')
@php
    $e = $estadisticas;
    $dinero = fn ($moneda, $v) => \App\Models\HistorialPago::simbolo($moneda) . ' ' . number_format((float) $v, 2);
    $hoy = \Carbon\Carbon::now('America/Lima')->startOfDay();
    $filtrando = request()->hasAny(['buscar', 'estado', 'periodo', 'modalidad', 'cliente_id'])
        && collect(request()->only(['buscar', 'estado', 'periodo', 'modalidad', 'cliente_id']))->filter()->isNotEmpty();
    $periodos = ['mensual' => 'Mensual', 'trimestral' => 'Trimestral', 'semestral' => 'Semestral', 'anual' => 'Anual', 'trienal' => 'Trienal'];
    $estados = [
        'activo' => ['Activo', 'bg-green-50 text-green-700 ring-green-600/20'],
        'suspendido' => ['Suspendido', 'bg-yellow-50 text-yellow-800 ring-yellow-600/20'],
        'cancelado' => ['Cancelado', 'bg-gray-50 text-gray-600 ring-gray-500/20'],
    ];
@endphp

<!-- Indicadores (mismo estilo que Reportes) -->
<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-lg shadow-sm p-5">
        <p class="text-sm text-gray-500">Servicios activos</p>
        <p class="mt-1 text-2xl font-semibold text-gray-900 tabular-nums">{{ $e['activos'] }}</p>
        <p class="mt-1 text-xs text-gray-500">
            {{ $e['activos'] - $e['adelantados'] }} al vencer · {{ $e['adelantados'] }} {{ $e['adelantados'] === 1 ? 'adelantado' : 'adelantados' }}
            @if($e['cliente_inactivo'] > 0)
                <span class="block">{{ $e['cliente_inactivo'] }} más de clientes desactivados (no se cuentan)</span>
            @endif
        </p>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5">
        <p class="text-sm text-gray-500">Ingreso recurrente mensual</p>
        @forelse($e['recurrente'] as $moneda => $monto)
            <p class="mt-1 {{ count($e['recurrente']) > 1 ? 'text-xl' : 'text-2xl' }} font-semibold text-gray-900 tabular-nums">{{ $dinero($moneda, $monto) }}</p>
        @empty
            <p class="mt-1 text-2xl font-semibold text-gray-900">—</p>
        @endforelse
        <p class="mt-1 text-xs text-gray-500">Servicios activos llevados a su valor por mes</p>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5">
        <p class="text-sm text-gray-500">Cobros vencidos</p>
        <p class="mt-1 text-2xl font-semibold tabular-nums {{ $e['vencidos'] > 0 ? 'text-red-700' : 'text-gray-900' }}">{{ $e['vencidos'] }}</p>
        <p class="mt-1 text-xs text-gray-500">
            @forelse($e['monto_vencido'] as $moneda => $monto)
                {{ $dinero($moneda, $monto) }}{{ !$loop->last ? ' ·' : '' }}
            @empty
                Sin cobros atrasados
            @endforelse
            · {{ $e['por_vencer'] }} vencen en 7 días
        </p>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5">
        <p class="text-sm text-gray-500">Suspendidos y cancelados</p>
        <p class="mt-1 text-2xl font-semibold text-gray-900 tabular-nums">{{ $e['suspendidos'] + $e['cancelados'] }}</p>
        <p class="mt-1 text-xs text-gray-500">
            {{ $e['suspendidos'] }} {{ $e['suspendidos'] === 1 ? 'suspendido' : 'suspendidos' }} · {{ $e['cancelados'] }} {{ $e['cancelados'] === 1 ? 'cancelado' : 'cancelados' }} · {{ $e['total'] }} en total
        </p>
    </div>
</div>

<!-- Tabla de servicios -->
<div class="bg-white shadow-sm rounded-lg overflow-hidden">
    <div class="px-6 py-4 border-b border-gray-200 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-semibold text-gray-900 flex items-center">
            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
            </svg>
            Servicios contratados
        </h2>
        <span class="text-sm text-gray-500">{{ $servicios->total() }} {{ $servicios->total() === 1 ? 'resultado' : 'resultados' }}</span>
    </div>

    <!-- Buscador y filtros (se aplican solos, como en las demás tablas) -->
    <form method="GET" action="{{ route('servicios.index') }}" id="filtros-servicios"
          x-data="{ timer: null, enviar() { clearTimeout(this.timer); this.timer = setTimeout(() => this.$el.submit(), 500) } }"
          class="px-6 py-4 bg-gray-50 border-b border-gray-200">
        @if(request('cliente_id'))
            <input type="hidden" name="cliente_id" value="{{ request('cliente_id') }}">
        @endif

        <div class="relative mb-4">
            <input type="text" name="buscar" value="{{ request('buscar') }}" @input="enviar()"
                   x-init="if ($el.value) { $el.focus(); $el.setSelectionRange($el.value.length, $el.value.length) }"
                   placeholder="Buscar por RUC, razón social o nombre comercial..."
                   class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm pr-10">
            @if(request('buscar'))
                <a href="{{ route('servicios.index', request()->except(['buscar', 'page'])) }}"
                   class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-gray-600" title="Limpiar búsqueda" aria-label="Limpiar búsqueda">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </a>
            @else
                <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none">
                    <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>
            @endif
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3 items-end">
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Estado</label>
                <select name="estado" onchange="this.form.submit()"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                    <option value="">Todos</option>
                    @foreach($estados as $valor => [$nombre])
                        <option value="{{ $valor }}" @selected(request('estado') === $valor)>{{ $nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Periodo</label>
                <select name="periodo" onchange="this.form.submit()"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                    <option value="">Todos</option>
                    @foreach($periodos as $valor => $nombre)
                        <option value="{{ $valor }}" @selected(request('periodo') === $valor)>{{ $nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Modalidad de cobro</label>
                <select name="modalidad" onchange="this.form.submit()"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                    <option value="">Todas</option>
                    @foreach(\App\Models\ServicioContratado::MODALIDADES as $valor => $nombre)
                        <option value="{{ $valor }}" @selected(request('modalidad') === $valor)>{{ $nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                @if($filtrando)
                    <a href="{{ route('servicios.index') }}"
                       class="inline-flex w-full justify-center items-center px-3 py-2 text-sm font-medium rounded-md border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                        Limpiar filtros
                    </a>
                @endif
            </div>
        </div>
    </form>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Cliente</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Servicio</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Precio</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Vencimiento</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Estado</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Acciones</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                @forelse($servicios as $servicio)
                    @php
                        [$estadoNombre, $estadoClase] = $estados[$servicio->estado] ?? [ucfirst($servicio->estado), $estados['cancelado'][1]];
                        $dias = $servicio->fecha_vencimiento ? (int) $hoy->diffInDays($servicio->fecha_vencimiento, false) : null;
                    @endphp
                    <tr class="hover:bg-gray-50 transition-colors duration-150">
                        <td class="px-6 py-4">
                            <div class="text-sm font-medium text-gray-900 max-w-xs truncate" title="{{ $servicio->cliente->razon_social }}">{{ $servicio->cliente->razon_social }}</div>
                            <div class="text-sm text-gray-500 whitespace-nowrap">RUC: {{ $servicio->cliente->ruc }}</div>
                        </td>
                        <td class="px-6 py-4">
                            <div class="text-sm font-medium text-gray-900">{{ $servicio->catalogoServicio->nombre }}</div>
                            <div class="text-sm text-gray-500">
                                {{ $periodos[$servicio->periodo_facturacion] ?? ucfirst($servicio->periodo_facturacion) }}{{ $servicio->catalogoServicio->categoria ? ' · ' . $servicio->catalogoServicio->categoria : '' }}
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm font-medium text-gray-900 tabular-nums">{{ $dinero($servicio->moneda, $servicio->precio) }}</div>
                            @if((float) $servicio->monto_abonado > 0)
                                <div class="text-xs text-gray-500 tabular-nums">Abonado {{ $dinero($servicio->moneda, $servicio->monto_abonado) }}</div>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm text-gray-900">{{ $servicio->fecha_vencimiento?->format('d/m/Y') ?? '—' }}</div>
                            @if($servicio->estado === 'activo' && $dias !== null)
                                <div class="text-xs {{ $dias < 0 ? 'text-red-700 font-medium' : ($dias <= 7 ? 'text-yellow-700' : 'text-gray-500') }}">
                                    @if($servicio->esperaPrimerPago())
                                        Primer pago{{ $dias < 0 ? ', atrasado ' . abs($dias) . ' días' : '' }}
                                    @elseif($dias < 0)
                                        Vencido hace {{ abs($dias) }} {{ abs($dias) === 1 ? 'día' : 'días' }}
                                    @elseif($dias === 0)
                                        Vence hoy
                                    @else
                                        Vence en {{ $dias }} {{ $dias === 1 ? 'día' : 'días' }}
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="flex flex-wrap gap-1">
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full ring-1 ring-inset {{ $estadoClase }}">{{ $estadoNombre }}</span>
                                @if($servicio->esAdelantado())
                                    <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full ring-1 ring-inset bg-blue-50 text-blue-700 ring-blue-600/20">Adelantado</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                            <x-menu-acciones>
                                <x-menu-acciones.item href="{{ route('servicios.show', $servicio) }}" color="text-blue-600"
                                    icono="M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z">
                                    Ver detalle
                                </x-menu-acciones.item>
                                @if($servicio->estado !== 'cancelado')
                                    <x-menu-acciones.item href="{{ route('pagos.create', ['cliente_id' => $servicio->cliente_id, 'servicio_id' => $servicio->id]) }}" color="text-green-600"
                                        icono="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z">
                                        Registrar pago
                                    </x-menu-acciones.item>
                                @endif
                                <x-menu-acciones.item href="{{ route('servicios.edit', $servicio) }}" color="text-gray-500"
                                    icono="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                                    Editar
                                </x-menu-acciones.item>
                                <x-menu-acciones.item href="{{ route('clientes.show', $servicio->cliente_id) }}" color="text-gray-500"
                                    icono="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z">
                                    Ver cliente
                                </x-menu-acciones.item>
                                <x-menu-acciones.item href="{{ route('bitacora.index', ['entidad' => 'servicio', 'id' => $servicio->id]) }}" color="text-gray-500"
                                    icono="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z">
                                    Historial de cambios
                                </x-menu-acciones.item>
                            </x-menu-acciones>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-6 py-8 text-center">
                            <div class="flex flex-col items-center justify-center text-gray-500">
                                <svg class="w-12 h-12 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                                <p class="text-lg font-medium">No hay resultados</p>
                                <p class="text-sm mt-1">{{ $filtrando ? 'Intenta cambiar los filtros de búsqueda' : 'Aún no hay servicios contratados' }}</p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($servicios->hasPages())
        <div class="bg-white px-4 py-3 border-t border-gray-200">
            {{ $servicios->links() }}
        </div>
    @endif
</div>
@endsection
