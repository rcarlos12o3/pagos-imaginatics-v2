@props([
    'datos',          // ReporteFinancieroService::vencimientosPorMes()
    'simbolo' => 'S/',
    'titulo' => '',
    'descripcion' => '',
    'ancho' => 1240,  // ancho de diseño: ~el ancho real en pantalla
])

@php
    // Validado (validate_palette.js): cobrado y por vencer en azul; vencido sin cobrar con el
    // color de estado "serious" (siempre acompañado de su etiqueta en leyenda, tooltip y tabla)
    $colorCobrado = '#2370cd';
    $colorVencido = '#f18a59';
    $colorPorVencer = '#84b9f3';
    $segmentos = [
        ['clave' => 'cobrado', 'color' => $colorCobrado],
        ['clave' => 'vencido', 'color' => $colorVencido],
        ['clave' => 'por_vencer', 'color' => $colorPorVencer],
    ];

    $alto = 240;
    $margen = ['arriba' => 24, 'derecha' => 8, 'abajo' => 28, 'izquierda' => 56];
    $areaAncho = $ancho - $margen['izquierda'] - $margen['derecha'];
    $areaAlto = $alto - $margen['arriba'] - $margen['abajo'];
    $n = max(count($datos), 1);
    $banda = $areaAncho / $n;
    $grosor = min(24, $banda * 0.6);

    $maximo = max(array_column($datos, 'previsto') ?: [0]);
    $pasoBruto = $maximo > 0 ? $maximo / 4 : 1;
    $magnitud = 10 ** floor(log10($pasoBruto));
    $paso = collect([1, 2, 2.5, 5, 10])->map(fn ($f) => $f * $magnitud)->first(fn ($p) => $p >= $pasoBruto);
    $tope = $maximo > 0 ? ceil($maximo / $paso) * $paso : 4;
    $ticks = range(0, $tope, $paso);
    $y = fn ($v) => $margen['arriba'] + $areaAlto - ($tope > 0 ? $v / $tope * $areaAlto : 0);
    $base = $y(0);

    $formato = fn ($v) => $simbolo . ' ' . number_format($v, 2);
    $formatoEje = fn ($v) => $v >= 1000 ? number_format($v / 1000, $v % 1000 ? 1 : 0) . 'k' : number_format($v, 0);

    // Rótulo directo (% de lo vencido) solo en los dos últimos meses con algo vencido
    $conDatos = array_keys(array_filter($datos, fn ($d) => !$d['sin_datos'] && $d['porcentaje_vencido'] !== null));
    $rotular = array_slice($conDatos, -2);

    // Segmento rectangular; con $redondear, extremo de datos redondeado (4px) arriba
    $segmento = function ($x, $yTop, $w, $yBase, $redondear) {
        $h = $yBase - $yTop;
        if ($h <= 0) return '';
        if (!$redondear) return "M{$x},{$yBase} V{$yTop} H" . ($x + $w) . " V{$yBase} Z";
        $r = min(4, $h, $w / 2);
        return "M{$x},{$yBase} V" . ($yTop + $r) . " Q{$x},{$yTop} " . ($x + $r) . ",{$yTop} H" . ($x + $w - $r)
            . " Q" . ($x + $w) . ",{$yTop} " . ($x + $w) . "," . ($yTop + $r) . " V{$yBase} Z";
    };
@endphp

<figure class="viz-root" x-data="{ tip: null }" @mouseleave="tip = null">
    <figcaption class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div>
            <div class="text-sm font-semibold viz-ink">{{ $titulo }}</div>
            @if($descripcion)
                <div class="text-xs viz-ink-2 mt-0.5">{{ $descripcion }}</div>
            @endif
        </div>
        <!-- Leyenda -->
        <div class="flex items-center gap-4 text-xs viz-ink-2">
            <span class="inline-flex items-center gap-1.5"><span class="inline-block w-3 h-3 rounded-sm" style="background: {{ $colorCobrado }}"></span>Cobrado</span>
            <span class="inline-flex items-center gap-1.5"><span class="inline-block w-3 h-3 rounded-sm" style="background: {{ $colorVencido }}"></span>Vencido sin cobrar</span>
            <span class="inline-flex items-center gap-1.5"><span class="inline-block w-3 h-3 rounded-sm" style="background: {{ $colorPorVencer }}"></span>Por vencer</span>
        </div>
    </figcaption>

    <div class="relative">
        <svg viewBox="0 0 {{ $ancho }} {{ $alto }}" class="w-full h-auto block" role="img"
             aria-label="{{ $titulo }}: {{ collect($datos)->map(fn ($d) => $d['etiqueta'] . ' ' . ($d['sin_datos'] ? 'sin datos' : 'previsto ' . $formato($d['previsto']) . ', cobrado ' . $formato($d['cobrado'])))->join('; ') }}">
            @foreach($ticks as $t)
                <line x1="{{ $margen['izquierda'] }}" x2="{{ $ancho - $margen['derecha'] }}" y1="{{ $y($t) }}" y2="{{ $y($t) }}"
                      stroke="{{ $t == 0 ? 'var(--viz-axis)' : 'var(--viz-grid)' }}" stroke-width="1" shape-rendering="crispEdges"/>
                <text x="{{ $margen['izquierda'] - 8 }}" y="{{ $y($t) }}" dy="0.32em" text-anchor="end" class="viz-tick">{{ $formatoEje($t) }}</text>
            @endforeach

            @foreach($datos as $i => $d)
                @php
                    $xBanda = $margen['izquierda'] + $i * $banda;
                    $xBarra = $xBanda + ($banda - $grosor) / 2;
                    $yPrevisto = $y($d['previsto']);
                    $pct = $d['porcentaje_vencido'];
                    // Segmentos apilados de abajo hacia arriba; solo el de arriba lleva el extremo redondeado
                    $visibles = array_values(array_filter($segmentos, fn ($seg) => $d[$seg['clave']] > 0));
                    $acumulado = 0;
                @endphp
                <g :opacity="tip && tip.i !== {{ $i }} ? 0.45 : 1">
                    @if($d['sin_datos'])
                        <text x="{{ $xBanda + $banda / 2 }}" y="{{ $base - 8 }}" text-anchor="middle" class="viz-tick" font-style="italic">sin datos</text>
                    @else
                        @foreach($visibles as $k => $seg)
                            @php
                                $yBaseSeg = $y($acumulado) - ($k > 0 ? 2 : 0); // 2px del color de fondo entre segmentos
                                $acumulado += $d[$seg['clave']];
                                $yTopeSeg = $y($acumulado);
                            @endphp
                            <path d="{{ $segmento($xBarra, $yTopeSeg, $grosor, $yBaseSeg, $k === count($visibles) - 1) }}" fill="{{ $seg['color'] }}"/>
                        @endforeach
                        @if(in_array($i, $rotular, true))
                            <text x="{{ $xBarra + $grosor / 2 }}" y="{{ $yPrevisto - 6 }}" text-anchor="middle" class="viz-label">{{ $pct }}%</text>
                        @endif
                    @endif
                </g>

                <text x="{{ $xBanda + $banda / 2 }}" y="{{ $alto - 8 }}" text-anchor="middle" class="viz-tick">{{ $d['etiqueta'] }}</text>

                <rect x="{{ $xBanda }}" y="{{ $margen['arriba'] }}" width="{{ $banda }}" height="{{ $areaAlto }}"
                      fill="transparent" tabindex="0" class="focus:outline-none cursor-default"
                      aria-label="{{ $d['etiqueta'] }}: {{ $d['sin_datos'] ? 'sin datos' : 'previsto ' . $formato($d['previsto']) . ', cobrado ' . $formato($d['cobrado']) . ', vencido sin cobrar ' . $formato($d['vencido']) . ', por vencer ' . $formato($d['por_vencer']) }}"
                      @mouseenter="tip = {{ \Illuminate\Support\Js::from([
                          'i' => $i,
                          'x' => ($xBanda + $banda / 2) / $ancho * 100,
                          'y' => ($d['sin_datos'] ? $base - 20 : $yPrevisto) / $alto * 100,
                          'etiqueta' => $d['etiqueta'],
                          'sinDatos' => $d['sin_datos'],
                          'previsto' => $formato($d['previsto']),
                          'cobrado' => $formato($d['cobrado']),
                          'vencido' => $formato($d['vencido']),
                          'porVencer' => $formato($d['por_vencer']),
                          'hayPorVencer' => $d['por_vencer'] > 0,
                          'pct' => $pct,
                          'cantidad' => $d['cantidad'],
                      ]) }}"
                      @focus="$el.dispatchEvent(new Event('mouseenter'))"
                      @blur="tip = null"/>
            @endforeach
        </svg>

        <div x-show="tip" x-cloak style="display: none;"
             class="viz-tooltip pointer-events-none absolute z-10 -translate-x-1/2 -translate-y-full"
             :style="tip && `left: ${Math.min(Math.max(tip.x, 8), 92)}%; top: calc(${tip.y}% - 10px)`">
            <template x-if="tip && tip.sinDatos">
                <div class="text-xs viz-ink-2"><span class="viz-ink font-semibold" x-text="tip.etiqueta"></span> · sin datos: anterior al seguimiento por vencimiento</div>
            </template>
            <template x-if="tip && !tip.sinDatos">
                <div>
                    <div class="text-sm font-semibold viz-ink tabular-nums"><span x-text="tip.previsto"></span> <span class="font-normal viz-ink-2">previsto</span></div>
                    <div class="text-xs viz-ink-2 tabular-nums mt-0.5">
                        <div class="flex items-center gap-1.5"><span class="inline-block w-2 h-2 rounded-sm" style="background: {{ $colorCobrado }}"></span>Cobrado <span class="viz-ink" x-text="tip.cobrado"></span></div>
                        <div class="flex items-center gap-1.5"><span class="inline-block w-2 h-2 rounded-sm" style="background: {{ $colorVencido }}"></span>Vencido sin cobrar <span class="viz-ink" x-text="tip.vencido"></span></div>
                        <div class="flex items-center gap-1.5" x-show="tip.hayPorVencer"><span class="inline-block w-2 h-2 rounded-sm" style="background: {{ $colorPorVencer }}"></span>Por vencer <span class="viz-ink" x-text="tip.porVencer"></span></div>
                        <div class="mt-0.5 viz-ink" x-show="tip.pct !== null"><span x-text="tip.pct"></span>% de lo ya vencido está cobrado</div>
                        <div class="mt-0.5"><span x-text="tip.etiqueta"></span> · <span x-text="tip.cantidad"></span> vencimientos</div>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <details class="mt-2">
        <summary class="text-xs viz-ink-2 cursor-pointer select-none">Ver tabla</summary>
        <div class="mt-2 overflow-x-auto">
        <table class="w-full text-xs whitespace-nowrap">
            <thead>
                <tr class="viz-ink-2 text-left">
                    <th class="py-1 font-medium">Mes de vencimiento</th>
                    <th class="py-1 font-medium text-right">Previsto</th>
                    <th class="py-1 font-medium text-right">Cobrado</th>
                    <th class="py-1 font-medium text-right">Vencido sin cobrar</th>
                    <th class="py-1 font-medium text-right">Por vencer</th>
                    <th class="py-1 font-medium text-right">% de lo vencido</th>
                    <th class="py-1 font-medium text-right">Vencimientos</th>
                </tr>
            </thead>
            <tbody class="viz-ink tabular-nums">
                @foreach($datos as $d)
                    <tr class="border-t border-gray-100">
                        <td class="py-1">{{ $d['etiqueta'] }}</td>
                        @if($d['sin_datos'])
                            <td class="py-1 text-right viz-ink-2 italic" colspan="6">sin datos</td>
                        @else
                            <td class="py-1 text-right">{{ $formato($d['previsto']) }}</td>
                            <td class="py-1 text-right">{{ $formato($d['cobrado']) }}</td>
                            <td class="py-1 text-right">{{ $formato($d['vencido']) }}</td>
                            <td class="py-1 text-right">{{ $formato($d['por_vencer']) }}</td>
                            <td class="py-1 text-right">{{ $d['porcentaje_vencido'] !== null ? $d['porcentaje_vencido'] . '%' : '—' }}</td>
                            <td class="py-1 text-right">{{ $d['cantidad'] }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    </details>
</figure>
