{{--
    Selector de banco con botones. Debe usarse dentro de un x-data que tenga `metodoPago` y `banco`.
    Envía el valor en un campo oculto "banco".

    - Transferencia y depósito: todos los bancos.
    - Plin: solo los bancos que operan con Plin.
    - Yape: siempre BCP (no hay nada que elegir).

    Logos: si existe public/img/bancos/{clave}.png (o .svg) se muestra; si no, un distintivo con su color.
--}}
@php
    $bancos = [
        'BCP' => ['clave' => 'bcp', 'nombre' => 'BCP', 'color' => '#002a8d', 'letra' => 'BCP'],
        'BBVA' => ['clave' => 'bbva', 'nombre' => 'BBVA', 'color' => '#004481', 'letra' => 'BBVA'],
        'Interbank' => ['clave' => 'interbank', 'nombre' => 'Interbank', 'color' => '#00a94f', 'letra' => 'IBK'],
        'Scotiabank' => ['clave' => 'scotiabank', 'nombre' => 'Scotiabank', 'color' => '#ec111a', 'letra' => 'S'],
        'Banco de la Nación' => ['clave' => 'nacion', 'nombre' => 'Banco de la Nación', 'color' => '#c8102e', 'letra' => 'BN'],
        'Banco Pichincha' => ['clave' => 'pichincha', 'nombre' => 'Pichincha', 'color' => '#ffdd00', 'texto' => '#1f2937', 'letra' => 'P'],
        'Banbif' => ['clave' => 'banbif', 'nombre' => 'BanBif', 'color' => '#0a2c5c', 'letra' => 'BIF'],
    ];
    $conPlin = ['Interbank', 'BBVA', 'Scotiabank'];

    $logo = function (string $clave) {
        foreach (['svg', 'png', 'webp', 'jpg'] as $ext) {
            if (file_exists(public_path("img/bancos/{$clave}.{$ext}"))) {
                return asset("img/bancos/{$clave}.{$ext}");
            }
        }
        return null;
    };
@endphp

<div>
    <input type="hidden" name="banco" :value="banco">

    {{-- Pagos antiguos con un banco escrito a mano que no está entre los botones: se conserva --}}
    <p x-show="metodoPago !== 'yape' && banco && !@js(array_map('mb_strtolower', array_keys($bancos))).includes(banco.toLowerCase())"
       class="mb-2 text-xs text-gray-500">
        Banco registrado: <strong x-text="banco"></strong>. Elija uno de la lista para cambiarlo.
    </p>

    <p x-show="metodoPago === 'yape'" class="text-sm text-gray-600">
        Yape es de <strong>BCP</strong>.
    </p>

    <div x-show="metodoPago !== 'yape'" class="grid grid-cols-3 sm:grid-cols-4 gap-2" role="radiogroup" aria-label="Banco">
        @foreach($bancos as $valor => $b)
            <button type="button"
                    role="radio"
                    x-show="metodoPago !== 'plin' || @js(in_array($valor, $conPlin))"
                    :aria-checked="banco === @js($valor)"
                    @click="banco = @js($valor)"
                    :class="banco.toLowerCase() === @js(mb_strtolower($valor))
                        ? 'border-blue-600 ring-1 ring-blue-600 bg-blue-50'
                        : 'border-gray-200 hover:border-gray-300 hover:bg-gray-50'"
                    class="flex items-center gap-2 rounded-lg border bg-white px-3 py-2 text-left text-xs font-medium text-gray-700 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500">
                @if($url = $logo($b['clave']))
                    <img src="{{ $url }}" alt="" class="h-7 w-7 shrink-0 rounded object-contain">
                @else
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded text-[9px] font-bold"
                          style="background: {{ $b['color'] }}; color: {{ $b['texto'] ?? '#fff' }}" aria-hidden="true">{{ $b['letra'] }}</span>
                @endif
                {{ $b['nombre'] }}
            </button>
        @endforeach
    </div>
</div>
