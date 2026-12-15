<div>
    <!-- Métricas -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3 mb-6 min-h-[120px]">
        <div class="bg-red-50 rounded-lg shadow-sm p-3" wire:key="metrica-muy-vencidos">
            <div class="text-red-600 text-xs font-medium">Muy Vencidos</div>
            <div class="text-xl font-bold text-red-700 mt-1 transition-all duration-300">{{ $this->metricas['muy_vencidos'] ?? 0 }}</div>
            <div class="text-xs text-red-500 mt-1">+30 días</div>
        </div>
        <div class="bg-orange-50 rounded-lg shadow-sm p-3" wire:key="metrica-vencidos">
            <div class="text-orange-600 text-xs font-medium">Vencidos</div>
            <div class="text-xl font-bold text-orange-700 mt-1 transition-all duration-300">{{ $this->metricas['vencidos'] ?? 0 }}</div>
            <div class="text-xs text-orange-500 mt-1">&lt;30 días</div>
        </div>
        <div class="bg-yellow-50 rounded-lg shadow-sm p-3" wire:key="metrica-proximos-vencer">
            <div class="text-yellow-600 text-xs font-medium">Próximos a Vencer</div>
            <div class="text-xl font-bold text-yellow-700 mt-1 transition-all duration-300">{{ $this->metricas['proximos_vencer'] ?? 0 }}</div>
            <div class="text-xs text-yellow-600 mt-1">7 días</div>
        </div>
        <div class="bg-blue-50 rounded-lg shadow-sm p-3" wire:key="metrica-clientes-afectados">
            <div class="text-blue-600 text-xs font-medium">Clientes Afectados</div>
            <div class="text-xl font-bold text-blue-700 mt-1 transition-all duration-300">{{ $this->metricas['clientes_afectados'] ?? 0 }}</div>
        </div>
        <div class="bg-purple-50 rounded-lg shadow-sm p-3" wire:key="metrica-monto-total">
            <div class="text-purple-600 text-xs font-medium">Monto Total</div>
            @if(($this->metricas['monto_vencido']['PEN'] ?? 0) > 0)
                <div class="text-sm font-bold text-purple-700 transition-all duration-300">PEN {{ number_format($this->metricas['monto_vencido']['PEN'], 2) }}</div>
            @endif
            @if(($this->metricas['monto_vencido']['USD'] ?? 0) > 0)
                <div class="text-sm font-bold text-purple-700 transition-all duration-300">USD {{ number_format($this->metricas['monto_vencido']['USD'], 2) }}</div>
            @endif
        </div>
    </div>

    <!-- Filtros con búsqueda en tiempo real -->
    <div class="bg-white rounded-lg shadow-sm p-4 mb-6">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Urgencia</label>
                <select wire:model.live.debounce.300ms="filtro"
                        class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    <option value="todos">Todos</option>
                    <option value="muy_vencido">Muy Vencidos</option>
                    <option value="vencido">Vencidos</option>
                    <option value="proximo_vencer">Próximos a Vencer</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Servicio</label>
                <select wire:model.live.debounce.300ms="servicioId"
                        class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    <option value="">Todos los Servicios</option>
                    @foreach($this->catalogoServicios as $servicio)
                        <option value="{{ $servicio->id }}">
                            {{ $servicio->nombre }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Periodo</label>
                <select wire:model.live.debounce.300ms="periodo"
                        class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    <option value="">Todos los Periodos</option>
                    <option value="mensual">Mensual</option>
                    <option value="trimestral">Trimestral</option>
                    <option value="semestral">Semestral</option>
                    <option value="anual">Anual</option>
                    <option value="trienal">Trienal</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Buscar Cliente</label>
                <div class="relative">
                    <input type="text"
                           wire:model.live.debounce.500ms="busqueda"
                           placeholder="RUC o Razón Social..."
                           class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 pr-10">

                    @if($busqueda)
                        <button
                            type="button"
                            wire:click="$set('busqueda', '')"
                            class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-gray-600"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </button>
                    @else
                        <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none">
                            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Indicador de carga sutil en la esquina -->
    <div wire:loading.delay.longer wire:target="busqueda,filtro,servicioId,periodo"
         class="fixed top-20 right-6 z-50">
        <div class="bg-blue-600 text-white px-4 py-2 rounded-lg shadow-lg flex items-center space-x-2 animate-pulse">
            <svg class="animate-spin h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            <span class="text-sm font-medium">Actualizando...</span>
        </div>
    </div>

    <!-- Lista de Servicios con Pagos Pendientes -->
    <div class="bg-white shadow-sm rounded-lg overflow-hidden">
        <div class="overflow-x-auto relative">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Cliente</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Servicio</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Periodo</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Monto</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Vencimiento</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Urgencia</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Acciones</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($servicios as $servicio)
                        <tr class="hover:bg-gray-50 transition-colors duration-150"
                            wire:key="servicio-{{ $servicio->contrato_id }}">
                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900 max-w-xs truncate" title="{{ $servicio->razon_social }}">
                                    {{ $servicio->razon_social }}
                                </div>
                                <div class="text-sm text-gray-500 whitespace-nowrap">RUC: {{ $servicio->ruc }}</div>
                            </td>
                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900">{{ $servicio->servicio_nombre }}</div>
                                <div class="text-sm text-gray-500">{{ $servicio->servicio_categoria }}</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="px-2 py-1 text-xs font-medium rounded-full bg-blue-100 text-blue-800">
                                    {{ ucfirst($servicio->periodo_facturacion) }}
                                </span>
                                @if($servicio->modalidad_cobro === 'adelantado')
                                    <span class="ml-1 px-2 py-1 text-xs font-medium rounded-full bg-amber-100 text-amber-800">Adelantado</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($servicio->monto_abonado > 0)
                                    <div class="text-sm font-medium text-orange-600">
                                        {{ $servicio->moneda }} {{ number_format($servicio->saldo_restante, 2) }}
                                    </div>
                                    <div class="text-xs text-gray-500">
                                        Abonado: {{ number_format($servicio->monto_abonado, 2) }} / {{ number_format($servicio->precio, 2) }}
                                    </div>
                                @else
                                    <div class="text-sm font-medium text-gray-900">{{ $servicio->moneda }} {{ number_format($servicio->precio, 2) }}</div>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-sm text-gray-900">{{ \Carbon\Carbon::parse($servicio->fecha_vencimiento)->format('d/m/Y') }}</div>
                                <div class="text-xs text-gray-500">
                                    @if($servicio->dias_para_vencer < 0)
                                        Vencido hace {{ abs($servicio->dias_para_vencer) }} días
                                    @else
                                        Vence en {{ $servicio->dias_para_vencer }} días
                                    @endif
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @php
                                    $urgenciaClasses = [
                                        'muy_vencido' => 'bg-red-100 text-red-800',
                                        'vencido' => 'bg-orange-100 text-orange-800',
                                        'proximo_vencer' => 'bg-yellow-100 text-yellow-800',
                                        'al_dia' => 'bg-green-100 text-green-800',
                                    ];
                                    $urgenciaLabels = [
                                        'muy_vencido' => 'Muy Vencido',
                                        'vencido' => 'Vencido',
                                        'proximo_vencer' => 'Próximo a Vencer',
                                        'al_dia' => 'Al Día',
                                    ];
                                    $class = $urgenciaClasses[$servicio->urgencia] ?? 'bg-gray-100 text-gray-800';
                                    $label = $urgenciaLabels[$servicio->urgencia] ?? 'Desconocido';
                                @endphp
                                <span class="px-2 py-1 text-xs font-medium rounded-full {{ $class }}">
                                    {{ $label }}
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                <x-menu-acciones>
                                    <x-menu-acciones.item href="{{ route('servicios.show', $servicio->contrato_id) }}" icono="M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" color="text-blue-600">
                                        Ver Detalle
                                    </x-menu-acciones.item>
                                    <x-menu-acciones.item href="{{ route('envios.index', ['cliente_id' => $servicio->cliente_id]) }}" icono="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" color="text-green-600">
                                        Ver Órdenes
                                    </x-menu-acciones.item>
                                    <x-menu-acciones.item href="{{ route('pagos.create', ['cliente_id' => $servicio->cliente_id, 'servicio_id' => $servicio->contrato_id]) }}" icono="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" color="text-purple-600">
                                        Registrar Pago
                                    </x-menu-acciones.item>
                                </x-menu-acciones>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-8 text-center">
                                <div class="flex flex-col items-center justify-center text-gray-500">
                                    <svg class="w-12 h-12 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                              d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                    </svg>
                                    <p class="text-lg font-medium">No hay resultados</p>
                                    <p class="text-sm mt-1">
                                        @if($busqueda || $filtro !== 'todos' || $servicioId || $periodo)
                                            Intenta cambiar los filtros de búsqueda
                                        @else
                                            No hay pagos pendientes en este momento
                                        @endif
                                    </p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Paginación -->
        @if($servicios->hasPages())
            <div class="bg-white px-4 py-3 border-t border-gray-200">
                {{ $servicios->links() }}
            </div>
        @endif
    </div>
</div>
