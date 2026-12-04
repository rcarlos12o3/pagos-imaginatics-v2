{{--
    Selector de método de pago con botones. Debe usarse dentro de un x-data que tenga `metodoPago`.
    Envía el valor en un campo oculto "metodo_pago".

    Logos: si existe public/img/metodos/{metodo}.png (o .svg) se muestra; si no, un distintivo
    con el color del método. Para usar los logos oficiales de Yape y Plin, basta con copiar
    los archivos ahí.
--}}
@php
    $metodos = [
        'yape' => ['nombre' => 'Yape', 'color' => '#742284', 'letra' => 'Y'],
        'plin' => ['nombre' => 'Plin', 'color' => '#0aa5b8', 'letra' => 'P'],
        'transferencia' => ['nombre' => 'Transferencia', 'icono' => 'M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5'],
        'deposito' => ['nombre' => 'Depósito', 'icono' => 'M12 21v-8.25M15.75 21v-8.25M8.25 21v-8.25M3 9l9-6 9 6m-1.5 12V10.332A48.36 48.36 0 0012 9.75c-2.551 0-5.056.2-7.5.582V21M3 21h18M12 6.75h.008v.008H12V6.75z'],
        'efectivo' => ['nombre' => 'Efectivo', 'icono' => 'M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z'],
    ];

    $logo = function (string $clave) {
        foreach (['svg', 'png', 'webp', 'jpg'] as $ext) {
            if (file_exists(public_path("img/metodos/{$clave}.{$ext}"))) {
                return asset("img/metodos/{$clave}.{$ext}");
            }
        }
        return null;
    };
@endphp

<div>
    <input type="hidden" name="metodo_pago" :value="metodoPago">
    <div class="grid grid-cols-3 sm:grid-cols-5 gap-2" role="radiogroup" aria-label="Método de pago">
        @foreach($metodos as $clave => $m)
            <button type="button"
                    role="radio"
                    :aria-checked="metodoPago === '{{ $clave }}'"
                    @click="metodoPago = '{{ $clave }}'"
                    :class="metodoPago === '{{ $clave }}'
                        ? 'border-blue-600 ring-1 ring-blue-600 bg-blue-50'
                        : 'border-gray-200 hover:border-gray-300 hover:bg-gray-50'"
                    class="flex flex-col items-center justify-center gap-1.5 rounded-lg border bg-white px-2 py-3 text-xs font-medium text-gray-700 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500">
                @if($url = $logo($clave))
                    <img src="{{ $url }}" alt="" class="h-8 w-8 rounded-md object-contain">
                @elseif(isset($m['color']))
                    <span class="flex h-8 w-8 items-center justify-center rounded-md text-base font-bold text-white" style="background: {{ $m['color'] }}" aria-hidden="true">{{ $m['letra'] }}</span>
                @else
                    <svg class="h-8 w-8 p-1 text-gray-500" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $m['icono'] }}"/>
                    </svg>
                @endif
                {{ $m['nombre'] }}
            </button>
        @endforeach
    </div>
</div>
