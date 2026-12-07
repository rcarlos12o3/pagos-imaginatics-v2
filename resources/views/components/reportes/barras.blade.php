@props([
    'datos',                 // [['etiqueta' => 'ene 26', 'total' => 123.45, 'cantidad' => 3], ...]
    'simbolo' => 'S/',
    'titulo' => '',
    'descripcion' => '',
    'unidadCantidad' => 'pagos',
    'destacarUltimo' => true,  // etiqueta directa del último valor (mes en curso / próximo)
    'ancho' => 720,            // ancho de diseño: usar ~el ancho real en pantalla para que barras y texto no se agranden
    'id' => 'grafico-' . uniqid(),
])

@php
    // Geometría (unidades del viewBox; el SVG escala al ancho del contenedor)
    $alto = 240;
    $margen = ['arriba' => 24, 'derecha' => 8, 'abajo' => 28, 'izquierda' => 56];
    $areaAncho = $ancho - $margen['izquierda'] - $margen['derecha'];
    $areaAlto = $alto - $margen['arriba'] - $margen['abajo'];
    $n = max(count($datos), 1);
    $banda = $areaAncho / $n;
    $grosor = min(24, $banda * 0.6); // barras finas: nunca llenan la banda

    // Escala "redonda" para los ticks del eje Y
    $maximo = max(array_column($datos, 'total') ?: [0]);
    $pasoBruto = $maximo > 0 ? $maximo / 4 : 1;
    $magnitud = 10 ** floor(log10($pasoBruto));
    $paso = collect([1, 2, 2.5, 5, 10])->map(fn ($f) => $f * $magnitud)->first(fn ($p) => $p >= $pasoBruto);
    $tope = $maximo > 0 ? ceil($maximo / $paso) * $paso : 4;
    $ticks = range(0, $tope, $paso);
    $y = fn ($v) => $margen['arriba'] + $areaAlto - ($tope > 0 ? $v / $tope * $areaAlto : 0);
    $base = $y(0);

    $formato = fn ($v) => $simbolo . ' ' . number_format($v, 2);
    $formatoEje = fn ($v) => $v >= 1000 ? number_format($v / 1000, $v % 1000 ? 1 : 0) . 'k' : number_format($v, 0);

    $indiceMaximo = $maximo > 0 ? array_search($maximo, array_column($datos, 'total')) : null;
    $ultimo = count($datos) - 1;

    // Barra con extremo de datos redondeado (4px) y base recta
    $barra = function ($x, $yTop, $w, $yBase) {
        $h = $yBase - $yTop;
        if ($h <= 0) return '';
        $r = min(4, $h, $w / 2);
        return "M{$x},{$yBase} V" . ($yTop + $r) . " Q{$x},{$yTop} " . ($x + $r) . ",{$yTop} H" . ($x + $w - $r)
            . " Q" . ($x + $w) . ",{$yTop} " . ($x + $w) . "," . ($yTop + $r) . " V{$yBase} Z";
    };
@endphp

<figure class="viz-root" x-data="{ tip: null }" @mouseleave="tip = null">
    @if($titulo)
        <figcaption class="mb-3">
            <div class="text-sm font-semibold viz-ink">{{ $titulo }}</div>
            @if($descripcion)
                <div class="text-xs viz-ink-2 mt-0.5">{{ $descripcion }}</div>
            @endif
        </figcaption>
    @endif

    <div class="relative">
        <svg viewBox="0 0 {{ $ancho }} {{ $alto }}" class="w-full h-auto block" role="img"
             aria-label="{{ $titulo }}: {{ collect($datos)->map(fn ($d) => $d['etiqueta'] . ' ' . $formato($d['total']))->join(', ') }}">
            <!-- Grilla (líneas finas, recesivas) y eje Y -->
            @foreach($ticks as $t)
                <line x1="{{ $margen['izquierda'] }}" x2="{{ $ancho - $margen['derecha'] }}" y1="{{ $y($t) }}" y2="{{ $y($t) }}"
                      stroke="{{ $t == 0 ? 'var(--viz-axis)' : 'var(--viz-grid)' }}" stroke-width="1" shape-rendering="crispEdges"/>
                <text x="{{ $margen['izquierda'] - 8 }}" y="{{ $y($t) }}" dy="0.32em" text-anchor="end"
                      class="viz-tick">{{ $formatoEje($t) }}</text>
            @endforeach

            @foreach($datos as $i => $d)
                @php
                    $xBanda = $margen['izquierda'] + $i * $banda;
                    $xBarra = $xBanda + ($banda - $grosor) / 2;
                    $yTop = $y($d['total']);
                    $etiquetar = ($destacarUltimo && $i === $ultimo) || $i === $indiceMaximo;
                @endphp
                <g>
                    <path d="{{ $barra($xBarra, $yTop, $grosor, $base) }}"
                          fill="{{ $d['color'] ?? 'var(--viz-series-1)' }}"
                          :opacity="tip && tip.i !== {{ $i }} ? 0.45 : 1"/>

                    @if($etiquetar && $d['total'] > 0)
                        <text x="{{ $xBarra + $grosor / 2 }}" y="{{ $yTop - 6 }}" text-anchor="middle" class="viz-label">
                            {{ $formatoEje($d['total']) }}
                        </text>
                    @endif

                    <text x="{{ $xBanda + $banda / 2 }}" y="{{ $alto - 8 }}" text-anchor="middle" class="viz-tick">{{ $d['etiqueta'] }}</text>

                    <!-- Área de hover/foco: toda la banda, más grande que la barra -->
                    <rect x="{{ $xBanda }}" y="{{ $margen['arriba'] }}" width="{{ $banda }}" height="{{ $areaAlto }}"
                          fill="transparent" tabindex="0" class="focus:outline-none cursor-default"
                          aria-label="{{ $d['etiqueta'] }}: {{ $formato($d['total']) }}, {{ $d['cantidad'] }} {{ $unidadCantidad }}"
                          @mouseenter="tip = { i: {{ $i }}, x: {{ ($xBanda + $banda / 2) / $ancho * 100 }}, y: {{ $yTop / $alto * 100 }},
                                               etiqueta: @js($d['etiqueta']), valor: @js($formato($d['total'])), cantidad: {{ $d['cantidad'] }} }"
                          @focus="tip = { i: {{ $i }}, x: {{ ($xBanda + $banda / 2) / $ancho * 100 }}, y: {{ $yTop / $alto * 100 }},
                                          etiqueta: @js($d['etiqueta']), valor: @js($formato($d['total'])), cantidad: {{ $d['cantidad'] }} }"
                          @blur="tip = null"/>
                </g>
            @endforeach
        </svg>

        <!-- Tooltip: el valor primero, la etiqueta después -->
        <div x-show="tip" x-cloak style="display: none;"
             class="viz-tooltip pointer-events-none absolute z-10 -translate-x-1/2 -translate-y-full"
             :style="tip && `left: ${tip.x}%; top: calc(${tip.y}% - 10px)`">
            <div class="text-sm font-semibold viz-ink tabular-nums" x-text="tip?.valor"></div>
            <div class="text-xs viz-ink-2">
                <span x-text="tip?.etiqueta"></span> · <span x-text="tip?.cantidad"></span> {{ $unidadCantidad }}
            </div>
        </div>
    </div>

    <!-- Vista de tabla (accesible sin hover) -->
    <details class="mt-2">
        <summary class="text-xs viz-ink-2 cursor-pointer select-none">Ver tabla</summary>
        <div class="mt-2 overflow-x-auto">
        <table class="w-full text-xs whitespace-nowrap">
            <thead>
                <tr class="viz-ink-2 text-left">
                    <th class="py-1 font-medium">Mes</th>
                    <th class="py-1 font-medium text-right">Monto</th>
                    <th class="py-1 font-medium text-right">{{ ucfirst($unidadCantidad) }}</th>
                </tr>
            </thead>
            <tbody class="viz-ink tabular-nums">
                @foreach($datos as $d)
                    <tr class="border-t border-gray-100">
                        <td class="py-1">{{ $d['etiqueta'] }}</td>
                        <td class="py-1 text-right">{{ $formato($d['total']) }}</td>
                        <td class="py-1 text-right">{{ $d['cantidad'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    </details>
</figure>
