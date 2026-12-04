@extends('layouts.app')

@section('title', 'Registrar Pago')

@section('actions')
    <a href="{{ route('pagos-pendientes.index') }}"
       class="inline-flex items-center px-3 py-2 border border-gray-300 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-50 transition-colors">
        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
        </svg>
        Volver
    </a>
@endsection

@section('content')
<div class="max-w-3xl">
    <form action="{{ route('pagos.store') }}" method="POST" class="bg-white shadow-sm rounded-lg p-6 space-y-6" x-data="pagoForm()" @submit="enviando = true">
        @csrf
        <!-- Identifica este envío del formulario: evita registrar dos veces el mismo pago -->
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">

        <!-- Aviso de pago duplicado -->
        @if(session('pago_duplicado'))
            @php $dup = session('pago_duplicado'); @endphp
            <div class="rounded-lg border border-yellow-300 bg-yellow-50 p-4">
                <div class="flex">
                    <svg class="w-5 h-5 text-yellow-500 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                    <div class="ml-3 flex-1">
                        <h3 class="text-sm font-semibold text-yellow-800">
                            El método y número de operación ya están registrados
                        </h3>
                        <p class="mt-1 text-sm text-yellow-700">
                            Ya existe un pago por <strong>{{ $dup['metodo_pago'] }}</strong> con N° de operación
                            <strong>{{ $dup['numero_operacion'] }}</strong>:
                            {{ $dup['cliente'] }} — {{ $dup['monto_pagado'] }} el {{ $dup['fecha_pago'] }}.
                        </p>
                        <p class="mt-1 text-sm text-yellow-700">¿Deseas continuar de todas maneras?</p>
                        <div class="mt-3 flex gap-3">
                            <input type="hidden" name="confirmar_duplicado" value="0" x-ref="confirmarDuplicado">
                            <button type="button"
                                    @click="$refs.confirmarDuplicado.value = '1'; $el.form.requestSubmit()"
                                    class="px-3 py-1.5 bg-yellow-600 rounded-md text-xs font-semibold text-white uppercase tracking-wider hover:bg-yellow-700">
                                Sí, registrar de todas maneras
                            </button>
                            <a href="{{ route('pagos.index') }}" target="_blank"
                               class="px-3 py-1.5 border border-yellow-400 rounded-md text-xs font-semibold text-yellow-800 uppercase tracking-wider hover:bg-yellow-100">
                                Ver pagos
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <!-- Información del Cliente -->
        @if($cliente)
            <input type="hidden" name="cliente_id" value="{{ $cliente->id }}">
            <div class="bg-blue-50 rounded-lg p-4 space-y-2">
                <div>
                    <span class="text-sm font-medium text-blue-700">Cliente:</span>
                    <span class="text-sm text-blue-900">{{ $cliente->razon_social }}</span>
                </div>
                <div>
                    <span class="text-sm font-medium text-blue-700">RUC:</span>
                    <span class="text-sm text-blue-900">{{ $cliente->ruc }}</span>
                </div>
            </div>
        @endif

        <!-- Servicios a Pagar -->
        @if($serviciosSeleccionados->count() > 0)
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Servicios a Pagar</label>
                <div class="space-y-2">
                    @foreach($serviciosSeleccionados as $servicio)
                        @php $saldo = max(0, (float) $servicio->precio - (float) $servicio->monto_abonado); @endphp
                        <div class="p-3 bg-gray-50 rounded-lg">
                            <div class="flex items-center">
                                <input type="checkbox"
                                       id="servicio-{{ $servicio->id }}"
                                       name="servicios_pagados[]"
                                       value="{{ $servicio->id }}"
                                       x-model="serviciosSeleccionados"
                                       @change="calcularTotal()"
                                       class="rounded border-gray-300 text-blue-600 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                                <label for="servicio-{{ $servicio->id }}" class="ml-3 flex-1">
                                    <div class="text-sm font-medium text-gray-900">{{ $servicio->catalogoServicio->nombre }}</div>
                                    <div class="text-sm text-gray-500">
                                        {{ $servicio->moneda }} {{ number_format($servicio->precio, 2) }} -
                                        {{ ucfirst($servicio->periodo_facturacion) }} -
                                        Vence: {{ $servicio->fecha_vencimiento?->format('d/m/Y') ?? '—' }}
                                    </div>
                                    @if((float) $servicio->monto_abonado > 0)
                                        <div class="text-xs text-orange-600">
                                            Abonado: {{ number_format($servicio->monto_abonado, 2) }} — Saldo: {{ number_format($saldo, 2) }}
                                        </div>
                                    @endif
                                </label>
                                <div class="text-sm font-bold text-gray-900 whitespace-nowrap">
                                    {{ $servicio->moneda }} {{ number_format($saldo, 2) }}
                                </div>
                            </div>

                            <!-- Monto a aplicar a este servicio (solo cuando el pago cubre varios servicios) -->
                            <div class="mt-2 ml-7 flex items-center gap-2"
                                 x-show="serviciosSeleccionados.length > 1 && serviciosSeleccionados.includes('{{ $servicio->id }}')"
                                 style="display: none;">
                                <label class="text-xs text-gray-600">Monto aplicado ({{ $servicio->moneda }}):</label>
                                <input type="number" step="0.01" min="0"
                                       name="asignaciones[{{ $servicio->id }}]"
                                       x-model="asignaciones['{{ $servicio->id }}']"
                                       :disabled="!serviciosSeleccionados.includes('{{ $servicio->id }}')"
                                       class="w-36 rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                            </div>
                        </div>
                    @endforeach
                </div>

                <p class="mt-2 text-sm" x-show="serviciosSeleccionados.length > 1" style="display: none;"
                   :class="diferenciaAsignada() === 0 ? 'text-green-700' : 'text-red-600'">
                    Suma aplicada: <span x-text="sumaAsignada().toFixed(2)"></span>
                    de <span x-text="(parseFloat(montoPagado) || 0).toFixed(2)"></span>
                    <span x-show="diferenciaAsignada() !== 0">— debe ser igual al monto pagado</span>
                </p>
                @error('asignaciones')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
        @endif

        <!-- Monto Pagado y Moneda -->
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Monto Pagado *</label>
            <div class="flex gap-2">
                <!-- Con servicios seleccionados la moneda es la del servicio; sin servicios se elige -->
                <select name="moneda" x-model="monedaManual"
                        x-show="serviciosSeleccionados.length === 0"
                        :disabled="serviciosSeleccionados.length > 0"
                        class="w-28 rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    <option value="PEN">S/ (PEN)</option>
                    <option value="USD">US$ (USD)</option>
                </select>
                <span x-show="serviciosSeleccionados.length > 0"
                      class="inline-flex items-center w-28 justify-center rounded-md border border-gray-200 bg-gray-50 text-sm text-gray-700"
                      x-text="simbolo(monedaPago())"></span>
                <input type="number" step="0.01" name="monto_pagado" value="{{ old('monto_pagado') }}"
                       x-model="montoPagado"
                       required min="0.01"
                       class="flex-1 rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
            </div>
            @error('monto_pagado')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
            @error('moneda')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
            <p class="mt-1 text-sm text-gray-500" x-show="montoSugerido > 0">
                Saldo pendiente de lo seleccionado: <span x-text="simbolo(monedaPago()) + ' ' + montoSugerido.toFixed(2)" class="font-medium"></span>
            </p>
        </div>

        <!-- Fecha de Pago -->
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Fecha de Pago *</label>
            <input type="date" name="fecha_pago" value="{{ old('fecha_pago', now()->format('Y-m-d')) }}" max="{{ now()->format('Y-m-d') }}" required
                   class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
            @error('fecha_pago')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <!-- Método de Pago -->
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Método de Pago *</label>
            <select name="metodo_pago" required x-model="metodoPago"
                    class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                <option value="">Seleccionar método</option>
                <option value="transferencia">Transferencia</option>
                <option value="deposito">Depósito</option>
                <option value="yape">Yape</option>
                <option value="plin">Plin</option>
                <option value="efectivo">Efectivo</option>
                <option value="otro">Otro</option>
            </select>
            @error('metodo_pago')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <!-- Número de Operación (solo si es transferencia, depósito, yape o plin) -->
        <div x-show="['transferencia', 'deposito', 'yape', 'plin'].includes(metodoPago)">
            <label class="block text-sm font-medium text-gray-700 mb-1">Número de Operación</label>
            <input type="text" name="numero_operacion" value="{{ old('numero_operacion') }}" maxlength="50"
                   class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
            @error('numero_operacion')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <!-- Banco (solo si es transferencia, depósito, yape o plin) -->
        <div x-show="['transferencia', 'deposito', 'yape', 'plin'].includes(metodoPago)">
            <label class="block text-sm font-medium text-gray-700 mb-1">Banco</label>
            <select name="banco" x-model="banco"
                    class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                <option value="">Seleccionar banco...</option>
                <option value="BCP">BCP - Banco de Crédito del Perú</option>
                <option value="BBVA">BBVA</option>
                <option value="Interbank">Interbank</option>
                <option value="Scotiabank">Scotiabank</option>
                <option value="Banco de la Nación">Banco de la Nación</option>
                <option value="Banco Pichincha">Banco Pichincha</option>
                <option value="Banbif">Banbif</option>
                <option value="Otro">Otro</option>
            </select>
            @error('banco')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
            <p class="mt-1 text-sm text-gray-500" x-show="metodoPago === 'yape'">
                Yape por defecto usa BCP
            </p>
            <p class="mt-1 text-sm text-gray-500" x-show="metodoPago === 'plin'">
                Plin por defecto usa Interbank
            </p>
        </div>

        <!-- Observaciones -->
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Observaciones</label>
            <textarea name="observaciones" rows="3"
                      class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">{{ old('observaciones') }}</textarea>
            @error('observaciones')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <!-- Botones -->
        <div class="flex justify-end gap-4 pt-4 border-t">
            <a href="{{ route('pagos-pendientes.index') }}"
               class="px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50">
                Cancelar
            </a>
            <button type="submit"
                    :disabled="enviando || (serviciosSeleccionados.length > 1 && diferenciaAsignada() !== 0)"
                    :title="serviciosSeleccionados.length > 1 && diferenciaAsignada() !== 0 ? 'La suma aplicada a los servicios debe ser igual al monto pagado' : ''"
                    class="px-4 py-2 bg-green-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-green-700 disabled:opacity-50 disabled:cursor-not-allowed">
                <span x-show="!enviando">Registrar Pago</span>
                <span x-show="enviando" style="display: none;">Registrando...</span>
            </button>
        </div>
    </form>
</div>

@push('scripts')
<script>
@php
    // Saldo pendiente (precio - abonado) de cada servicio
    $serviciosJs = $serviciosSeleccionados->map(fn ($s) => [
        'id' => (string) $s->id,
        'saldo' => max(0, round((float) $s->precio - (float) $s->monto_abonado, 2)),
        'moneda' => $s->moneda,
    ])->values();
    $asignacionesIniciales = (object) old('asignaciones', $serviciosSeleccionados->mapWithKeys(fn ($s) => [
        (string) $s->id => number_format(max(0, (float) $s->precio - (float) $s->monto_abonado), 2, '.', ''),
    ])->all());
    $seleccionInicial = array_map('strval', old('servicios_pagados', $serviciosSeleccionados->pluck('id')->toArray()));
@endphp
function pagoForm() {
    const servicios = @json($serviciosJs);

    return {
        serviciosSeleccionados: @json($seleccionInicial),
        asignaciones: @json($asignacionesIniciales),
        metodoPago: '{{ old("metodo_pago") }}',
        banco: '{{ old("banco") }}',
        montoPagado: {{ (float) old('monto_pagado', 0) }},
        montoSugerido: 0,
        monedaManual: @json(old('moneda', 'PEN')),
        enviando: false,

        simbolo(moneda) {
            return moneda === 'USD' ? 'US$' : 'S/';
        },

        monedaPago() {
            const seleccionado = servicios.find(s => this.serviciosSeleccionados.includes(s.id));
            return seleccionado ? seleccionado.moneda : this.monedaManual;
        },

        init() {
            this.calcularTotal();
            this.$watch('metodoPago', () => this.actualizarBancoPorDefecto());
        },

        actualizarBancoPorDefecto() {
            if (this.metodoPago === 'yape') {
                this.banco = 'BCP';
            } else if (this.metodoPago === 'plin') {
                this.banco = 'Interbank';
            } else if (['efectivo', 'otro'].includes(this.metodoPago)) {
                this.banco = '';
            }
        },

        calcularTotal() {
            const seleccionados = servicios.filter(s => this.serviciosSeleccionados.includes(s.id));
            this.montoSugerido = seleccionados.reduce((t, s) => t + s.saldo, 0);

            // Actualizar monto pagado si está vacío
            if (!this.montoPagado || this.montoPagado == 0) {
                this.montoPagado = Math.round(this.montoSugerido * 100) / 100;
            }
        },

        sumaAsignada() {
            return this.serviciosSeleccionados.reduce((t, id) => t + (parseFloat(this.asignaciones[id]) || 0), 0);
        },

        diferenciaAsignada() {
            // En céntimos para no depender de decimales de punto flotante
            return Math.round(this.sumaAsignada() * 100) - Math.round((parseFloat(this.montoPagado) || 0) * 100);
        }
    }
}
</script>
@endpush
@endsection
