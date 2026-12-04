<div>
    <!-- Estadísticas del periodo filtrado (pagos vigentes, separadas por moneda) -->
    @php
        $stats = $this->estadisticas;
        $monedasConPagos = collect(['PEN', 'USD'])->filter(fn ($m) => isset($stats['por_moneda'][$m]));
        if ($monedasConPagos->isEmpty()) {
            $monedasConPagos = collect([$moneda ?: 'PEN']);
        }
        $valor = fn ($m, $campo) => (float) ($stats['por_moneda'][$m]->{$campo} ?? 0);
        $tarjetas = [
            ['clave' => 'total_recaudado', 'titulo' => 'Total Recaudado', 'pie' => $stats['periodo'], 'color' => 'text-green-500',
             'icono' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
            ['clave' => 'pago_promedio', 'titulo' => 'Pago Promedio', 'pie' => 'por transacción', 'color' => 'text-purple-500',
             'icono' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'],
            ['clave' => 'mayor_pago', 'titulo' => 'Mayor Pago', 'pie' => 'máximo registrado', 'color' => 'text-yellow-500',
             'icono' => 'M13 7h8m0 0v8m0-8l-8 8-4-4-6 6'],
        ];
    @endphp
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-6 min-h-[140px]">
        @foreach($tarjetas as $i => $t)
            @if($i === 1)
                <!-- Cantidad de Pagos -->
                <div class="bg-white overflow-hidden shadow-sm rounded-lg" wire:key="stat-cantidad-pagos">
                    <div class="p-6">
                        <div class="flex items-center">
                            <div class="flex-shrink-0">
                                <svg class="h-8 w-8 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
                                </svg>
                            </div>
                            <div class="ml-4 flex-1">
                                <p class="text-sm font-medium text-gray-500 truncate">Cantidad de Pagos</p>
                                <p class="text-2xl font-semibold text-gray-900 transition-all duration-300">{{ $stats['cantidad_pagos'] }}</p>
                                <p class="text-xs text-gray-400 mt-1">transacciones (sin anulados)</p>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            <div class="bg-white overflow-hidden shadow-sm rounded-lg" wire:key="stat-{{ $t['clave'] }}">
                <div class="p-6">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <svg class="h-8 w-8 {{ $t['color'] }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $t['icono'] }}"/>
                            </svg>
                        </div>
                        <div class="ml-4 flex-1 min-w-0">
                            <p class="text-sm font-medium text-gray-500 truncate">{{ $t['titulo'] }}</p>
                            @foreach($monedasConPagos as $m)
                                <p class="{{ $monedasConPagos->count() > 1 ? 'text-lg' : 'text-2xl' }} font-semibold text-gray-900 transition-all duration-300 whitespace-nowrap">
                                    {{ \App\Models\HistorialPago::simbolo($m) }} {{ number_format($valor($m, $t['clave']), 2) }}
                                </p>
                            @endforeach
                            <p class="text-xs text-gray-400 mt-1 first-letter:uppercase">{{ $t['pie'] }}</p>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <!-- Indicador de carga sutil en la esquina -->
    <div wire:loading.delay.longer wire:target="search,mes,anio,metodo,banco,moneda"
         class="fixed top-20 right-6 z-50">
        <div class="bg-blue-600 text-white px-4 py-2 rounded-lg shadow-lg flex items-center space-x-2 animate-pulse">
            <svg class="animate-spin h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            <span class="text-sm font-medium">Actualizando...</span>
        </div>
    </div>

    <!-- Historial de Pagos -->
    <div class="bg-white shadow-sm rounded-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200 flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold text-gray-900 flex items-center">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                </svg>
                Historial de Pagos
            </h2>
            <button type="button" wire:click="exportar" wire:loading.attr="disabled" wire:target="exportar"
                    class="inline-flex items-center gap-2 px-3 py-2 text-sm font-medium rounded-lg border border-gray-300 text-gray-700 bg-white hover:bg-gray-50 disabled:opacity-50"
                    title="Descarga los pagos con los filtros actuales (incluye anulados, marcados)">
                <svg class="w-4 h-4 text-green-700" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3M6 20h12a2 2 0 002-2V8l-6-6H6a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                </svg>
                <span wire:loading.remove wire:target="exportar">Exportar a Excel</span>
                <span wire:loading wire:target="exportar">Generando…</span>
            </button>
        </div>

        <!-- Buscador y Filtros -->
        <div class="px-6 py-4 bg-gray-50 border-b border-gray-200">
            <!-- Buscador Instantáneo -->
            <div class="mb-4">
                <input type="text"
                       wire:model.live.debounce.500ms="search"
                       placeholder="Buscar por RUC, razón social o nombre comercial..."
                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
            </div>

            <!-- Filtros -->
            <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Mes</label>
                    <select wire:model.live.debounce.300ms="mes"
                            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                        <option value="">Todos</option>
                        @for($m = 1; $m <= 12; $m++)
                            <option value="{{ $m }}">
                                {{ \Carbon\Carbon::create(null, $m, 1)->locale('es')->isoFormat('MMMM') }}
                            </option>
                        @endfor
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Año</label>
                    <select wire:model.live.debounce.300ms="anio"
                            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                        <option value="">Todos</option>
                        @for($y = now()->year; $y >= now()->year - 5; $y--)
                            <option value="{{ $y }}">{{ $y }}</option>
                        @endfor
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Moneda</label>
                    <select wire:model.live.debounce.300ms="moneda"
                            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                        <option value="">Todas</option>
                        <option value="PEN">Soles (S/)</option>
                        <option value="USD">Dólares (US$)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Método</label>
                    <select wire:model.live.debounce.300ms="metodo"
                            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                        <option value="">Todos</option>
                        <option value="transferencia">Transferencia</option>
                        <option value="deposito">Depósito</option>
                        <option value="yape">Yape</option>
                        <option value="plin">Plin</option>
                        <option value="efectivo">Efectivo</option>
                        <option value="otro">Otro</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Banco</label>
                    <select wire:model.live.debounce.300ms="banco"
                            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                        <option value="">Todos</option>
                        @foreach($this->bancos as $bancoItem)
                            <option value="{{ $bancoItem }}">{{ $bancoItem }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <!-- Tabla de Pagos -->
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ID</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Fecha</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Cliente</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">RUC</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Monto</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Método</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">N° Operación</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Banco</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Acciones</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($pagos as $pago)
                        <tr class="hover:bg-gray-50 transition-colors duration-150 {{ $pago->estaAnulado() ? 'bg-gray-50 text-gray-400' : '' }}"
                            wire:key="pago-{{ $pago->id }}">
                            <td class="px-4 py-3 whitespace-nowrap text-sm font-medium text-gray-900">
                                #{{ $pago->id }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-600">
                                {{ $pago->fecha_pago->format('d/m/Y') }}
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-900">
                                {{ $pago->cliente->razon_social }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-600">
                                {{ $pago->cliente->ruc }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-sm font-semibold {{ $pago->estaAnulado() ? 'text-gray-400 line-through' : 'text-gray-900' }}">
                                {{ $pago->simbolo_moneda }} {{ number_format($pago->monto_pagado, 2) }}
                                @if($pago->estaAnulado())
                                    <span class="ml-1 px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-red-100 text-red-700 no-underline">Anulado</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-sm">
                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full
                                    @if($pago->metodo_pago == 'transferencia') bg-blue-100 text-blue-800
                                    @elseif($pago->metodo_pago == 'yape') bg-purple-100 text-purple-800
                                    @elseif($pago->metodo_pago == 'plin') bg-pink-100 text-pink-800
                                    @elseif($pago->metodo_pago == 'efectivo') bg-green-100 text-green-800
                                    @else bg-gray-100 text-gray-800
                                    @endif">
                                    {{ ucfirst($pago->metodo_pago) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-600">
                                {{ $pago->numero_operacion ?? '-' }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-600">
                                {{ $pago->banco ?? '-' }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-right text-sm font-medium">
                                @if($pago->estaAnulado())
                                    <span class="mr-1 text-xs text-gray-400 italic"
                                          title="Anulado por {{ $pago->anulado_por }} el {{ $pago->anulado_en?->format('d/m/Y H:i') }}: {{ $pago->motivo_anulacion }}">
                                        Anulado
                                    </span>
                                @endif
                                <x-menu-acciones>
                                    <x-menu-acciones.item icono="M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" color="text-blue-600"
                                        @click="$dispatch('ver-detalle-pago', { id: {{ $pago->id }} })">
                                        Ver detalle
                                    </x-menu-acciones.item>
                                    @unless($pago->estaAnulado())
                                        <x-menu-acciones.item href="{{ route('pagos.edit', $pago) }}" icono="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" color="text-indigo-600">
                                            Editar
                                        </x-menu-acciones.item>
                                        <div class="my-1 border-t border-gray-100" role="separator"></div>
                                        <x-menu-acciones.item icono="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" peligro
                                            @click="$dispatch('anular-pago', {
                                                url: {{ \Illuminate\Support\Js::from(route('pagos.anular', $pago)) }},
                                                id: {{ $pago->id }},
                                                cliente: {{ \Illuminate\Support\Js::from($pago->cliente->razon_social) }},
                                                monto: {{ \Illuminate\Support\Js::from($pago->simbolo_moneda . ' ' . number_format($pago->monto_pagado, 2)) }}
                                            })">
                                            Anular pago
                                        </x-menu-acciones.item>
                                    @endunless
                                </x-menu-acciones>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-4 py-8 text-center text-sm text-gray-500">
                                <div class="flex flex-col items-center justify-center">
                                    <svg class="w-12 h-12 mb-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                    </svg>
                                    <p class="text-lg font-medium">No se encontraron pagos</p>
                                    @if($search || $metodo || $banco)
                                        <p class="text-sm mt-1">Intenta cambiar los filtros de búsqueda</p>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Paginación -->
        @if($pagos->hasPages())
            <div class="px-6 py-4 border-t border-gray-200">
                {{ $pagos->links() }}
            </div>
        @endif
    </div>

    <!-- Modal de anulación de pago -->
    <div x-data="{ abierto: false, url: '', id: null, cliente: '', monto: '' }"
         @anular-pago.window="abierto = true; url = $event.detail.url; id = $event.detail.id; cliente = $event.detail.cliente; monto = $event.detail.monto; $nextTick(() => $refs.motivo.focus())"
         @keydown.escape.window="abierto = false"
         x-show="abierto"
         style="display: none;"
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
        <form :action="url" method="POST" @click.outside="abierto = false"
              class="bg-white rounded-lg shadow-xl w-full max-w-md p-6 space-y-4">
            @csrf
            <h3 class="text-lg font-semibold text-gray-900">Anular pago #<span x-text="id"></span></h3>
            <p class="text-sm text-gray-600">
                <span x-text="cliente"></span> — <span x-text="monto"></span>
            </p>
            <p class="text-sm text-gray-600">
                El pago no se elimina: queda registrado como anulado y se revierte su efecto
                en el saldo y vencimiento de los servicios.
            </p>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Motivo de la anulación *</label>
                <textarea name="motivo_anulacion" rows="3" required minlength="5" maxlength="500" x-ref="motivo"
                          class="w-full rounded-md border-gray-300 shadow-sm focus:border-red-500 focus:ring-red-500 text-sm"></textarea>
            </div>
            <div class="flex justify-end gap-3">
                <button type="button" @click="abierto = false"
                        class="px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Cancelar
                </button>
                <button type="submit"
                        class="px-4 py-2 bg-red-600 rounded-md text-sm font-semibold text-white hover:bg-red-700">
                    Anular pago
                </button>
            </div>
        </form>
    </div>
</div>
