@extends('layouts.app')

@section('title', 'Clientes')

@section('actions')
    <div class="flex gap-2">
        <button type="button" @click="$dispatch('open-modal-carga')"
                class="inline-flex items-center px-3 py-2 bg-white text-gray-700 text-sm font-medium rounded-lg border border-gray-300 hover:bg-gray-50 transition-colors">
            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
            </svg>
            Carga masiva
        </button>
        <a href="{{ route('clientes.create') }}"
           class="inline-flex items-center px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 transition-colors">
            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            Nuevo Cliente
        </a>
    </div>
@endsection

@section('content')
@php
    $e = $estadisticas;
    $dinero = fn ($moneda, $v) => \App\Models\HistorialPago::simbolo($moneda) . ' ' . number_format((float) $v, 2);
    $hoy = \Carbon\Carbon::now('America/Lima')->startOfDay();
    $filtrando = collect(request()->only(['search', 'activo', 'situacion']))->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
    $situaciones = [
        'con_vencidos' => 'Con cobros vencidos',
        'con_servicios' => 'Con servicios activos',
        'sin_servicios' => 'Sin servicios activos',
    ];
    $banderas = ['593' => '🇪🇨', '591' => '🇧🇴', '51' => '🇵🇪', '57' => '🇨🇴', '56' => '🇨🇱', '55' => '🇧🇷', '54' => '🇦🇷', '52' => '🇲🇽', '34' => '🇪🇸', '1' => '🇺🇸'];
@endphp

<!-- Indicadores (mismo estilo que Reportes) -->
<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-lg shadow-sm p-5">
        <p class="text-sm text-gray-500">Clientes activos</p>
        <p class="mt-1 text-2xl font-semibold text-gray-900 tabular-nums">{{ $e['activos'] }}</p>
        <p class="mt-1 text-xs text-gray-500">{{ $e['inactivos'] }} {{ $e['inactivos'] === 1 ? 'desactivado' : 'desactivados' }} · {{ $e['total'] }} en total</p>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5">
        <p class="text-sm text-gray-500">Con servicios activos</p>
        <p class="mt-1 text-2xl font-semibold text-gray-900 tabular-nums">{{ $e['con_servicios'] }}</p>
        <p class="mt-1 text-xs text-gray-500">{{ $e['sin_servicios'] }} activos sin ningún servicio vigente</p>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5">
        <p class="text-sm text-gray-500">Con cobros vencidos</p>
        <p class="mt-1 text-2xl font-semibold tabular-nums {{ $e['con_vencidos'] > 0 ? 'text-red-700' : 'text-gray-900' }}">{{ $e['con_vencidos'] }}</p>
        <p class="mt-1 text-xs text-gray-500 tabular-nums">
            @forelse($e['monto_vencido'] as $moneda => $monto)
                {{ $dinero($moneda, $monto) }}{{ !$loop->last ? ' ·' : '' }}
            @empty
                Nadie debe por ahora
            @endforelse
        </p>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-5">
        <p class="text-sm text-gray-500">Nuevos este mes</p>
        <p class="mt-1 text-2xl font-semibold text-gray-900 tabular-nums">{{ $e['nuevos_mes'] }}</p>
        <p class="mt-1 text-xs text-gray-500">Registrados desde el {{ $hoy->copy()->startOfMonth()->format('d/m/Y') }}</p>
    </div>
</div>

<!-- Tabla de clientes -->
<div class="bg-white shadow-sm rounded-lg overflow-hidden">
    <div class="px-6 py-4 border-b border-gray-200 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-semibold text-gray-900 flex items-center">
            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
            </svg>
            Clientes
        </h2>
        <span class="text-sm text-gray-500">{{ $clientes->total() }} {{ $clientes->total() === 1 ? 'resultado' : 'resultados' }}</span>
    </div>

    <!-- Buscador y filtros (se aplican solos, como en las demás tablas) -->
    <form method="GET" action="{{ route('clientes.index') }}" id="filtros-clientes"
          x-data="{ timer: null, enviar() { clearTimeout(this.timer); this.timer = setTimeout(() => this.$el.submit(), 500) } }"
          class="px-6 py-4 bg-gray-50 border-b border-gray-200">
        <div class="relative mb-4">
            <input type="text" name="search" value="{{ request('search') }}" @input="enviar()"
                   x-init="if ($el.value) { $el.focus(); $el.setSelectionRange($el.value.length, $el.value.length) }"
                   placeholder="Buscar por RUC, razón social, nombre comercial o WhatsApp..."
                   class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm pr-10">
            @if(request('search'))
                <a href="{{ route('clientes.index', request()->except(['search', 'page'])) }}"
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

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Estado</label>
                <select name="activo" onchange="this.form.submit()"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                    <option value="">Todos</option>
                    <option value="1" @selected(request('activo') === '1')>Activos</option>
                    <option value="0" @selected(request('activo') === '0')>Desactivados</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Situación</label>
                <select name="situacion" onchange="this.form.submit()"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                    <option value="">Todas</option>
                    @foreach($situaciones as $valor => $nombre)
                        <option value="{{ $valor }}" @selected(request('situacion') === $valor)>{{ $nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                @if($filtrando)
                    <a href="{{ route('clientes.index') }}"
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
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Contacto</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Servicios</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Próximo cobro</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Estado</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Acciones</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                @forelse($clientes as $cliente)
                    @php
                        $wa = (string) $cliente->whatsapp;
                        $bandera = '';
                        $numero = $wa;
                        foreach ($banderas as $cod => $flag) {
                            if (str_starts_with($wa, (string) $cod)) {
                                $bandera = $flag;
                                $numero = substr($wa, strlen((string) $cod));
                                break;
                            }
                        }
                        $proximo = $cliente->proximo_vencimiento ? \Carbon\Carbon::parse($cliente->proximo_vencimiento) : null;
                        $dias = $proximo ? (int) $hoy->diffInDays($proximo, false) : null;
                        $puedeEliminar = $cliente->servicios_total === 0 && $cliente->pagos_total === 0;
                    @endphp
                    <tr class="hover:bg-gray-50 transition-colors duration-150">
                        <td class="px-6 py-4">
                            <a href="{{ route('clientes.show', $cliente) }}" class="block text-sm font-medium text-gray-900 hover:text-blue-700 max-w-xs truncate" title="{{ $cliente->razon_social }}">{{ $cliente->razon_social }}</a>
                            <div class="text-sm text-gray-500 whitespace-nowrap">
                                {{ $cliente->tipo_documento ?: 'RUC' }}: {{ $cliente->ruc }}
                            </div>
                            @if($cliente->nombre_comercial && $cliente->nombre_comercial !== $cliente->razon_social)
                                <div class="text-xs text-gray-500 max-w-xs truncate">{{ $cliente->nombre_comercial }}</div>
                            @endif
                        </td>
                        <td class="px-6 py-4">
                            <div class="text-sm text-gray-900 whitespace-nowrap">
                                @if($wa)
                                    <span aria-hidden="true">{{ $bandera }}</span> {{ $numero }}
                                @else
                                    <span class="text-gray-500">Sin WhatsApp</span>
                                @endif
                            </div>
                            <div class="text-sm text-gray-500 max-w-[14rem] truncate" title="{{ $cliente->email }}">{{ $cliente->email ?: 'Sin correo' }}</div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @if($cliente->servicios_activos > 0)
                                <div class="text-sm font-medium text-gray-900">{{ $cliente->servicios_activos }} {{ $cliente->servicios_activos === 1 ? 'activo' : 'activos' }}</div>
                                @if($cliente->servicios_vencidos > 0)
                                    <div class="text-xs font-medium text-red-700">{{ $cliente->servicios_vencidos }} con cobro vencido</div>
                                @endif
                            @else
                                <div class="text-sm text-gray-500">Ninguno activo</div>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @if($proximo)
                                <div class="text-sm text-gray-900">{{ $proximo->format('d/m/Y') }}</div>
                                <div class="text-xs {{ $dias < 0 ? 'text-red-700 font-medium' : ($dias <= 7 ? 'text-yellow-700' : 'text-gray-500') }}">
                                    @if($dias < 0)
                                        Vencido hace {{ abs($dias) }} {{ abs($dias) === 1 ? 'día' : 'días' }}
                                    @elseif($dias === 0)
                                        Vence hoy
                                    @else
                                        En {{ $dias }} {{ $dias === 1 ? 'día' : 'días' }}
                                    @endif
                                </div>
                            @else
                                <span class="text-sm text-gray-500">—</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @if($cliente->activo)
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full ring-1 ring-inset bg-green-50 text-green-700 ring-green-600/20">Activo</span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full ring-1 ring-inset bg-gray-50 text-gray-600 ring-gray-500/20">Desactivado</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                            <x-menu-acciones>
                                <x-menu-acciones.item href="{{ route('clientes.show', $cliente) }}" color="text-blue-600"
                                    icono="M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z">
                                    Ver detalle
                                </x-menu-acciones.item>
                                @if($cliente->servicios_activos > 0)
                                    <x-menu-acciones.item href="{{ route('pagos.create', ['cliente_id' => $cliente->id]) }}" color="text-green-600"
                                        icono="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z">
                                        Registrar pago
                                    </x-menu-acciones.item>
                                @endif
                                <x-menu-acciones.item href="{{ route('servicios.create', ['cliente_id' => $cliente->id]) }}" color="text-blue-600"
                                    icono="M12 4v16m8-8H4">
                                    Agregar servicio
                                </x-menu-acciones.item>
                                <x-menu-acciones.item href="{{ route('clientes.edit', $cliente) }}"
                                    icono="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                                    Editar
                                </x-menu-acciones.item>
                                @if($cliente->servicios_total > 0)
                                    <x-menu-acciones.item href="{{ route('servicios.index', ['cliente_id' => $cliente->id]) }}"
                                        icono="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10">
                                        Ver sus servicios
                                    </x-menu-acciones.item>
                                @endif
                                <x-menu-acciones.item href="{{ route('envios.index', ['cliente_id' => $cliente->id]) }}"
                                    icono="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z">
                                    Órdenes de pago
                                </x-menu-acciones.item>
                                <x-menu-acciones.item href="{{ route('bitacora.index', ['entidad' => 'cliente', 'id' => $cliente->id]) }}"
                                    icono="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z">
                                    Historial de cambios
                                </x-menu-acciones.item>
                                @if($puedeEliminar)
                                    <div class="border-t border-gray-100 my-1"></div>
                                    <x-menu-acciones.item :peligro="true"
                                        data-url="{{ route('clientes.destroy', $cliente) }}" data-nombre="{{ $cliente->razon_social }}"
                                        x-on:click="open = false; $dispatch('eliminar-cliente', { url: $el.dataset.url, nombre: $el.dataset.nombre })"
                                        icono="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                        Eliminar
                                    </x-menu-acciones.item>
                                @endif
                            </x-menu-acciones>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-6 py-8 text-center">
                            <div class="flex flex-col items-center justify-center text-gray-500">
                                <svg class="w-12 h-12 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                </svg>
                                <p class="text-lg font-medium">No hay resultados</p>
                                <p class="text-sm mt-1">{{ $filtrando ? 'Intenta cambiar los filtros de búsqueda' : 'Aún no hay clientes registrados' }}</p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($clientes->hasPages())
        <div class="bg-white px-4 py-3 border-t border-gray-200">
            {{ $clientes->links() }}
        </div>
    @endif
</div>

<!-- Confirmación para eliminar (solo clientes sin servicios ni pagos) -->
<div x-data="{ abierto: false, url: '', nombre: '' }"
     @eliminar-cliente.window="url = $event.detail.url; nombre = $event.detail.nombre; abierto = true"
     @keydown.escape.window="abierto = false"
     x-show="abierto" x-cloak
     class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="abierto = false"
     role="dialog" aria-modal="true" aria-labelledby="titulo-eliminar-cliente">
    <div class="bg-white rounded-lg shadow-xl max-w-md w-full">
        <div class="px-6 py-4 border-b border-gray-200">
            <h3 id="titulo-eliminar-cliente" class="text-lg font-semibold text-gray-900">Eliminar cliente</h3>
        </div>
        <div class="px-6 py-4 text-sm text-gray-700 space-y-2">
            <p>Se eliminará a <span class="font-medium text-gray-900" x-text="nombre"></span>. No tiene servicios ni pagos registrados.</p>
            <p class="text-gray-500">No se puede deshacer. Si solo quieres que deje de aparecer en los cobros, desactívalo desde Editar.</p>
        </div>
        <form :action="url" method="POST" class="px-6 py-4 bg-gray-50 border-t border-gray-200 flex justify-end gap-2 rounded-b-lg">
            @csrf
            @method('DELETE')
            <button type="button" @click="abierto = false"
                    class="px-4 py-2 text-sm font-medium rounded-md border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                Cancelar
            </button>
            <button type="submit"
                    class="px-4 py-2 text-sm font-medium rounded-md bg-red-600 text-white hover:bg-red-700">
                Eliminar
            </button>
        </form>
    </div>
</div>

<!-- Modal Carga Masiva -->
<div x-data="cargaMasivaApp()" @open-modal-carga.window="abrirModal()" x-show="modalAbierto" x-cloak
     class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4" @click.self="cerrarModal()">
    <div class="bg-white rounded-lg shadow-xl max-w-4xl w-full flex flex-col" style="max-height: 90vh;">
        <!-- Header -->
        <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between flex-shrink-0">
            <h3 class="text-lg font-semibold text-gray-900">Carga Masiva de Clientes</h3>
            <button @click="cerrarModal()" class="text-gray-400 hover:text-gray-600">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <!-- Body -->
        <div class="p-6 overflow-y-auto flex-1">
            <!-- Paso 1: Subir Archivo -->
            <div x-show="paso === 1">
                <div class="mb-4">
                    <p class="text-sm text-gray-600 mb-4">
                        Carga un archivo CSV o Excel con los datos de los clientes.
                    </p>
                    <a href="{{ route('clientes.plantilla') }}"
                       class="inline-flex items-center px-3 py-2 bg-blue-100 text-blue-700 text-sm rounded-lg hover:bg-blue-200 mb-4">
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        Descargar Plantilla CSV
                    </a>
                </div>

                <div class="border-2 border-dashed border-gray-300 rounded-lg p-6 text-center">
                    <input type="file" @change="cargarArchivo($event)" accept=".csv,.xlsx,.xls" id="archivoInput" class="hidden">
                    <label for="archivoInput" class="cursor-pointer">
                        <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                        </svg>
                        <p class="mt-2 text-sm text-gray-600">
                            <span class="text-blue-600 hover:text-blue-700 font-medium">Click para seleccionar archivo</span>
                            o arrastra aquí
                        </p>
                        <p class="mt-1 text-xs text-gray-500">CSV, XLSX o XLS (máximo 2MB)</p>
                    </label>
                    <p x-show="nombreArchivo" class="mt-3 text-sm text-green-600" x-text="'Archivo: ' + nombreArchivo"></p>
                </div>

                <div x-show="cargando" class="mt-4 text-center">
                    <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
                    <p class="mt-2 text-sm text-gray-600">Procesando archivo...</p>
                </div>
            </div>

            <!-- Paso 2: Validación y Vista Previa -->
            <div x-show="paso === 2">
                <!-- Errores -->
                <div x-show="errores.length > 0" class="mb-4 p-4 bg-red-50 border border-red-200 rounded-lg">
                    <h4 class="text-sm font-semibold text-red-800 mb-2">Errores encontrados:</h4>
                    <ul class="text-sm text-red-700 list-disc list-inside">
                        <template x-for="error in errores" :key="error">
                            <li x-text="error"></li>
                        </template>
                    </ul>
                </div>

                <!-- Warnings -->
                <div x-show="warnings.length > 0" class="mb-4 p-4 bg-yellow-50 border border-yellow-200 rounded-lg">
                    <h4 class="text-sm font-semibold text-yellow-800 mb-2">Advertencias:</h4>
                    <ul class="text-sm text-yellow-700 list-disc list-inside">
                        <template x-for="warning in warnings" :key="warning">
                            <li x-text="warning"></li>
                        </template>
                    </ul>
                </div>

                <!-- Resumen -->
                <div x-show="todasLasFilas.length > 0" class="mb-4 space-y-2">
                    <div x-show="datosValidados.length > 0" class="p-3 bg-green-50 border border-green-200 rounded-lg">
                        <p class="text-sm text-green-800">
                            ✓ <span x-text="datosValidados.length"></span> clientes válidos listos para importar
                        </p>
                    </div>
                    <div x-show="todasLasFilas.length !== datosValidados.length" class="p-3 bg-red-50 border border-red-200 rounded-lg">
                        <p class="text-sm text-red-800">
                            ✗ <span x-text="todasLasFilas.length - datosValidados.length"></span> filas con errores (no se importarán)
                        </p>
                    </div>
                </div>

                <!-- Tabla de todas las filas -->
                <div x-show="todasLasFilas.length > 0" class="border border-gray-200 rounded-lg overflow-hidden">
                    <div class="overflow-y-auto overflow-x-auto" style="max-height: 400px; display: block;">
                        <table class="min-w-full divide-y divide-gray-200 table-auto">
                            <thead class="bg-gray-50 sticky top-0 z-10">
                                <tr>
                                    <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Fila</th>
                                    <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Estado</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">RUC</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Razón Social</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">WhatsApp</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Activo</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <template x-for="(fila, index) in todasLasFilas" :key="index">
                                    <tr :class="fila.valido ? 'hover:bg-gray-50' : 'bg-red-50 hover:bg-red-100'">
                                        <td class="px-3 py-3 text-sm text-gray-600 whitespace-nowrap" x-text="fila.fila"></td>
                                        <td class="px-3 py-3 text-sm whitespace-nowrap">
                                            <span x-show="fila.valido" class="inline-flex items-center text-green-600" title="Válido">
                                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"/>
                                                </svg>
                                            </span>
                                            <span x-show="!fila.valido" class="inline-flex items-center text-red-600" :title="fila.errores.join(', ')">
                                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z"/>
                                                </svg>
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-sm whitespace-nowrap"
                                            :class="fila.valido ? 'text-gray-900' : 'text-red-900'"
                                            x-text="fila.ruc || '-'"></td>
                                        <td class="px-4 py-3 text-sm"
                                            :class="fila.valido ? 'text-gray-900' : 'text-red-900'"
                                            x-text="fila.razon_social || '-'"></td>
                                        <td class="px-4 py-3 text-sm text-gray-600 whitespace-nowrap" x-text="fila.whatsapp || '-'"></td>
                                        <td class="px-4 py-3 text-sm whitespace-nowrap">
                                            <span :class="fila.activo ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800'"
                                                  class="px-2 py-1 rounded-full text-xs font-medium"
                                                  x-text="fila.activo ? 'Activo' : 'Inactivo'"></span>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Leyenda de errores por fila -->
                <div x-show="todasLasFilas.some(f => !f.valido)" class="mt-3 p-3 bg-gray-50 border border-gray-200 rounded-lg">
                    <p class="text-xs text-gray-600 mb-2 font-semibold">Errores por fila (pasa el cursor sobre el ícono ✗ para ver detalles):</p>
                    <template x-for="(fila, index) in todasLasFilas.filter(f => !f.valido)" :key="index">
                        <div class="text-xs text-red-700 mb-1">
                            <span class="font-medium">Fila <span x-text="fila.fila"></span>:</span>
                            <span x-text="fila.errores.join(', ')"></span>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Paso 3: Procesando -->
            <div x-show="paso === 3" class="text-center py-8">
                <div class="inline-block animate-spin rounded-full h-12 w-12 border-b-2 border-green-600"></div>
                <p class="mt-4 text-sm text-gray-600">Guardando clientes...</p>
            </div>

            <!-- Paso 4: Completado -->
            <div x-show="paso === 4" class="text-center py-8">
                <svg class="mx-auto h-16 w-16 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <h3 class="mt-4 text-lg font-semibold text-gray-900">¡Importación completada!</h3>
                <p class="mt-2 text-sm text-gray-600" x-text="mensaje"></p>
            </div>
        </div>

        <!-- Footer -->
        <div class="px-6 py-4 border-t border-gray-200 flex items-center justify-between bg-gray-50 flex-shrink-0">
            <button @click="cerrarModal()"
                    class="px-4 py-2 bg-gray-200 text-gray-800 rounded-lg hover:bg-gray-300">
                <span x-show="paso !== 4">Cancelar</span>
                <span x-show="paso === 4">Cerrar</span>
            </button>

            <div class="flex gap-2">
                <button x-show="paso === 2" @click="volverPaso1()"
                        class="px-4 py-2 bg-gray-200 text-gray-800 rounded-lg hover:bg-gray-300">
                    Volver
                </button>
                <button x-show="paso === 2 && datosValidados.length > 0" @click="procesarImportacion()"
                        :disabled="procesando"
                        class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 disabled:bg-gray-400">
                    Importar <span x-text="datosValidados.length"></span> Clientes
                </button>
            </div>
        </div>
    </div>
</div>

<script>
function cargaMasivaApp() {
    return {
        modalAbierto: false,
        paso: 1, // 1: subir, 2: validar, 3: procesando, 4: completado
        nombreArchivo: '',
        datosValidados: [],
        todasLasFilas: [],
        errores: [],
        warnings: [],
        cargando: false,
        procesando: false,
        mensaje: '',

        abrirModal() {
            this.modalAbierto = true;
            this.resetear();
        },

        cerrarModal() {
            this.modalAbierto = false;
            if (this.paso === 4) {
                window.location.reload();
            }
        },

        resetear() {
            this.paso = 1;
            this.nombreArchivo = '';
            this.datosValidados = [];
            this.todasLasFilas = [];
            this.errores = [];
            this.warnings = [];
            this.cargando = false;
            this.procesando = false;
            this.mensaje = '';
        },

        async cargarArchivo(event) {
            const archivo = event.target.files[0];
            if (!archivo) return;

            this.nombreArchivo = archivo.name;
            this.cargando = true;

            const formData = new FormData();
            formData.append('archivo', archivo);

            try {
                const response = await fetch('{{ route("clientes.validar") }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: formData
                });

                if (!response.ok) {
                    const data = await response.json();
                    alert('Error: ' + (data.message || 'Error al procesar archivo'));
                    this.cargando = false;
                    return;
                }

                const data = await response.json();

                if (data.success) {
                    this.datosValidados = data.data;
                    this.todasLasFilas = data.allRows || [];
                    this.errores = data.errors || [];
                    this.warnings = data.warnings || [];
                    this.paso = 2;
                } else {
                    alert('Error: ' + data.message);
                }
            } catch (error) {
                console.error('Error:', error);
                alert('Error al procesar archivo. Verifica que el formato sea correcto.');
            } finally {
                this.cargando = false;
            }
        },

        volverPaso1() {
            this.paso = 1;
            this.nombreArchivo = '';
            this.datosValidados = [];
            this.todasLasFilas = [];
            this.errores = [];
            this.warnings = [];
            document.getElementById('archivoInput').value = '';
        },

        async procesarImportacion() {
            this.procesando = true;
            this.paso = 3;

            try {
                const response = await fetch('{{ route("clientes.procesar") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });

                if (!response.ok) {
                    const data = await response.json();
                    alert('Error: ' + (data.message || 'Error al importar clientes'));
                    this.paso = 2;
                    this.procesando = false;
                    return;
                }

                const data = await response.json();

                if (data.success) {
                    this.mensaje = data.message;
                    this.paso = 4;
                } else {
                    alert('Error: ' + data.message);
                    this.paso = 2;
                }
            } catch (error) {
                console.error('Error:', error);
                alert('Error al importar clientes. Por favor intenta nuevamente.');
                this.paso = 2;
            } finally {
                this.procesando = false;
            }
        }
    }
}
</script>

<style>
[x-cloak] { display: none !important; }
</style>
@endsection
