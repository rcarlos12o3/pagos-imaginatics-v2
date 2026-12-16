<div>
    @php
        $m = $this->metricas;
        $dinero = fn ($moneda, $v) => \App\Models\HistorialPago::simbolo($moneda) . ' ' . number_format((float) $v, 2);
        $periodos = ['mensual' => 'Mensual', 'trimestral' => 'Trimestral', 'semestral' => 'Semestral', 'anual' => 'Anual', 'trienal' => 'Trienal'];
        $urgencias = [
            'muy_vencido' => ['Más de 30 días', 'bg-red-50 text-red-700 ring-red-600/20'],
            'vencido' => ['Vencido', 'bg-orange-50 text-orange-700 ring-orange-600/20'],
            'proximo_vencer' => ['Vence pronto', 'bg-yellow-50 text-yellow-800 ring-yellow-600/20'],
            'al_dia' => ['Al día', 'bg-green-50 text-green-700 ring-green-600/20'],
        ];
        $filtrando = $busqueda || $filtro !== 'todos' || $servicioId || $periodo;
        // Indicadores que filtran la tabla al tocarlos
        $tarjetas = [
            ['clave' => 'muy_vencido', 'titulo' => 'Vencidos hace más de 30 días', 'cantidad' => $m['muy_vencidos'], 'montos' => $m['monto_muy_vencido'], 'alerta' => true],
            ['clave' => 'vencido', 'titulo' => 'Vencidos en los últimos 30 días', 'cantidad' => $m['vencidos'], 'montos' => $m['monto_reciente'], 'alerta' => true],
            ['clave' => 'proximo_vencer', 'titulo' => 'Vencen en los próximos 7 días', 'cantidad' => $m['proximos_vencer'], 'montos' => $m['monto_proximo'], 'alerta' => false],
        ];
    @endphp

    <!-- Indicadores (mismo estilo que Reportes; al tocarlos filtran la tabla) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
        @foreach($tarjetas as $t)
            @php $activa = $filtro === $t['clave']; @endphp
            <button type="button" wire:click="filtrarPor('{{ $t['clave'] }}')" wire:key="metrica-{{ $t['clave'] }}"
                    aria-pressed="{{ $activa ? 'true' : 'false' }}"
                    title="{{ $activa ? 'Quitar el filtro' : 'Ver solo estos en la tabla' }}"
                    class="text-left bg-white rounded-lg shadow-sm p-5 transition hover:ring-1 hover:ring-blue-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 {{ $activa ? 'ring-2 ring-blue-500' : '' }}">
                <p class="text-sm text-gray-500">{{ $t['titulo'] }}</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums {{ $t['alerta'] && $t['cantidad'] > 0 ? 'text-red-700' : 'text-gray-900' }}">{{ $t['cantidad'] }}</p>
                <p class="mt-1 text-xs text-gray-500 tabular-nums">
                    @forelse($t['montos'] as $moneda => $monto)
                        {{ $dinero($moneda, $monto) }}{{ !$loop->last ? ' ·' : '' }}
                    @empty
                        Nada por cobrar
                    @endforelse
                </p>
            </button>
        @endforeach

        <div class="bg-white rounded-lg shadow-sm p-5">
            <p class="text-sm text-gray-500">Clientes con pagos pendientes</p>
            <p class="mt-1 text-2xl font-semibold text-gray-900 tabular-nums">{{ $m['clientes_afectados'] }}</p>
            <p class="mt-1 text-xs text-gray-500">
                {{ $m['clientes_vencidos'] }} con cobros vencidos
                @if($m['monto_vencido'])
                    · deben
                    @foreach($m['monto_vencido'] as $moneda => $monto)
                        {{ $dinero($moneda, $monto) }}{{ !$loop->last ? ' ·' : '' }}
                    @endforeach
                @endif
            </p>
        </div>
    </div>

    <!-- Indicador de carga sutil en la esquina -->
    <div wire:loading.delay.longer wire:target="busqueda,filtro,servicioId,periodo,filtrarPor,limpiarFiltros"
         class="fixed top-20 right-6 z-50">
        <div class="bg-blue-600 text-white px-4 py-2 rounded-lg shadow-lg flex items-center space-x-2 animate-pulse">
            <svg class="animate-spin h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            <span class="text-sm font-medium">Actualizando...</span>
        </div>
    </div>

    <!-- Lista de servicios con pagos pendientes -->
    <div class="bg-white shadow-sm rounded-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200 flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold text-gray-900 flex items-center">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
                </svg>
                Pagos pendientes
            </h2>
            <span class="text-sm text-gray-500">{{ $servicios->total() }} {{ $servicios->total() === 1 ? 'resultado' : 'resultados' }}</span>
        </div>

        <!-- Buscador y filtros -->
        <div class="px-6 py-4 bg-gray-50 border-b border-gray-200">
            <div class="relative mb-4">
                <input type="text"
                       wire:model.live.debounce.500ms="busqueda"
                       placeholder="Buscar por RUC, razón social o nombre comercial..."
                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm pr-10">
                @if($busqueda)
                    <button type="button" wire:click="$set('busqueda', '')"
                            class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-gray-600" title="Limpiar búsqueda" aria-label="Limpiar búsqueda">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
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
                    <label class="block text-xs font-medium text-gray-700 mb-1">Urgencia</label>
                    <select wire:model.live="filtro"
                            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                        <option value="todos">Todas</option>
                        <option value="muy_vencido">Vencidos hace más de 30 días</option>
                        <option value="vencido">Vencidos en los últimos 30 días</option>
                        <option value="proximo_vencer">Vencen en 7 días</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Servicio</label>
                    <select wire:model.live="servicioId"
                            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                        <option value="">Todos</option>
                        @foreach($this->catalogoServicios as $catalogo)
                            <option value="{{ $catalogo->id }}">{{ $catalogo->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Periodo</label>
                    <select wire:model.live="periodo"
                            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                        <option value="">Todos</option>
                        @foreach($periodos as $valor => $nombre)
                            <option value="{{ $valor }}">{{ $nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    @if($filtrando)
                        <button type="button" wire:click="limpiarFiltros"
                                class="inline-flex w-full justify-center items-center px-3 py-2 text-sm font-medium rounded-md border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                            Limpiar filtros
                        </button>
                    @endif
                </div>
            </div>
        </div>

        <div class="overflow-x-auto relative">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Cliente</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Servicio</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Por cobrar</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Vencimiento</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Urgencia</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Acciones</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($servicios as $servicio)
                        @php
                            [$urgenciaNombre, $urgenciaClase] = $urgencias[$servicio->urgencia] ?? [ucfirst((string) $servicio->urgencia), $urgencias['al_dia'][1]];
                            $dias = (int) $servicio->dias_para_vencer;
                        @endphp
                        <tr class="hover:bg-gray-50 transition-colors duration-150" wire:key="servicio-{{ $servicio->contrato_id }}">
                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900 max-w-xs truncate" title="{{ $servicio->razon_social }}">{{ $servicio->razon_social }}</div>
                                <div class="text-sm text-gray-500 whitespace-nowrap">RUC: {{ $servicio->ruc }}</div>
                            </td>
                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900">{{ $servicio->servicio_nombre }}</div>
                                <div class="text-sm text-gray-500">
                                    {{ $periodos[$servicio->periodo_facturacion] ?? ucfirst($servicio->periodo_facturacion) }}{{ $servicio->servicio_categoria ? ' · ' . $servicio->servicio_categoria : '' }}
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-sm font-medium text-gray-900 tabular-nums">{{ $dinero($servicio->moneda, $servicio->saldo_restante) }}</div>
                                @if($servicio->monto_abonado > 0)
                                    <div class="text-xs text-gray-500 tabular-nums">Abonado {{ $dinero($servicio->moneda, $servicio->monto_abonado) }} de {{ $dinero($servicio->moneda, $servicio->precio) }}</div>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-sm text-gray-900">{{ \Carbon\Carbon::parse($servicio->fecha_vencimiento)->format('d/m/Y') }}</div>
                                <div class="text-xs {{ $dias < 0 ? 'text-red-700 font-medium' : ($dias <= 7 ? 'text-yellow-700' : 'text-gray-500') }}">
                                    @if($dias < 0)
                                        Vencido hace {{ abs($dias) }} {{ abs($dias) === 1 ? 'día' : 'días' }}
                                    @elseif($dias === 0)
                                        Vence hoy
                                    @else
                                        Vence en {{ $dias }} {{ $dias === 1 ? 'día' : 'días' }}
                                    @endif
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex flex-wrap gap-1">
                                    <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full ring-1 ring-inset {{ $urgenciaClase }}">{{ $urgenciaNombre }}</span>
                                    @if($servicio->modalidad_cobro === 'adelantado')
                                        <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full ring-1 ring-inset bg-blue-50 text-blue-700 ring-blue-600/20">Adelantado</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                <x-menu-acciones>
                                    <x-menu-acciones.item href="{{ route('pagos.create', ['cliente_id' => $servicio->cliente_id, 'servicio_id' => $servicio->contrato_id]) }}" color="text-green-600"
                                        icono="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z">
                                        Registrar pago
                                    </x-menu-acciones.item>
                                    <x-menu-acciones.item href="{{ route('servicios.show', $servicio->contrato_id) }}" color="text-blue-600"
                                        icono="M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z">
                                        Ver servicio
                                    </x-menu-acciones.item>
                                    <x-menu-acciones.item href="{{ route('envios.index', ['cliente_id' => $servicio->cliente_id]) }}"
                                        icono="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z">
                                        Órdenes de pago
                                    </x-menu-acciones.item>
                                    <x-menu-acciones.item href="{{ route('clientes.show', $servicio->cliente_id) }}"
                                        icono="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z">
                                        Ver cliente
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
                                    <p class="text-sm mt-1">{{ $filtrando ? 'Intenta cambiar los filtros de búsqueda' : 'No hay pagos pendientes en este momento' }}</p>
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
</div>
