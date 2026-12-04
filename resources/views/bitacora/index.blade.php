@extends('layouts.app')

@section('title', 'Bitácora')

@php
    use App\Models\Bitacora;

    $etiquetasCampo = [
        'razon_social' => 'Razón social', 'nombre_comercial' => 'Nombre comercial', 'ruc' => 'RUC',
        'whatsapp' => 'WhatsApp', 'monto_pagado' => 'Monto pagado', 'monto_abonado' => 'Abono acumulado',
        'fecha_vencimiento' => 'Vencimiento', 'fecha_ultima_factura' => 'Última factura',
        'fecha_proximo_pago' => 'Próximo pago', 'fecha_pago' => 'Fecha de pago', 'metodo_pago' => 'Método de pago',
        'numero_operacion' => 'N° de operación', 'periodo_facturacion' => 'Periodo', 'auto_renovacion' => 'Auto renovación',
        'motivo_anulacion' => 'Motivo de anulación', 'anulado_por' => 'Anulado por', 'anulado_en' => 'Anulado el',
        'motivo_suspension' => 'Motivo de suspensión', 'servicios_pagados' => 'Servicios pagados',
        'servicio_id' => 'Plan', 'cliente_id' => 'Cliente', 'registrado_por' => 'Registrado por',
        'usuario_creacion' => 'Creado por', 'activo' => 'Activo', 'precio_base' => 'Precio base',
    ];
    $etiqueta = fn ($campo) => $etiquetasCampo[$campo] ?? ucfirst(str_replace('_', ' ', $campo));

    $valor = function ($v) {
        return match (true) {
            $v === null || $v === '' => '—',
            $v === true => 'Sí',
            $v === false => 'No',
            is_array($v) => json_encode($v, JSON_UNESCAPED_UNICODE),
            default => (string) $v,
        };
    };

    $estiloAccion = [
        'creado' => 'bg-green-100 text-green-800',
        'modificado' => 'bg-blue-100 text-blue-800',
        'eliminado' => 'bg-red-100 text-red-800',
        'anulado' => 'bg-red-100 text-red-800',
    ];
@endphp

@section('content')
<div class="space-y-4">
    <div>
        <h1 class="text-xl font-semibold text-gray-900">
            Bitácora de cambios
            @if($registroUnico)
                <span class="text-gray-500 font-normal">· {{ $registroUnico }}</span>
            @endif
        </h1>
        <p class="text-sm text-gray-500">Cuándo y cómo cambió cada cliente, servicio, pago y plan del catálogo. Los registros no se pueden editar ni borrar.</p>
    </div>

    <!-- Filtros -->
    <form method="GET" action="{{ route('bitacora.index') }}" class="bg-white rounded-lg shadow p-4 grid grid-cols-1 md:grid-cols-6 gap-3 items-end">
        @if(!empty($filtros['id']))
            <input type="hidden" name="id" value="{{ $filtros['id'] }}">
        @endif
        <div class="md:col-span-2">
            <label for="buscar" class="block text-xs font-medium text-gray-600 mb-1">Buscar</label>
            <input type="search" id="buscar" name="buscar" value="{{ $filtros['buscar'] ?? '' }}" placeholder="Cliente, servicio, pago #…"
                   class="w-full rounded-md border-gray-300 text-sm focus:border-blue-500 focus:ring-blue-500">
        </div>
        <div>
            <label for="entidad" class="block text-xs font-medium text-gray-600 mb-1">Tipo</label>
            <select id="entidad" name="entidad" class="w-full rounded-md border-gray-300 text-sm">
                <option value="">Todos</option>
                @foreach(Bitacora::ENTIDADES as $clave => $nombre)
                    <option value="{{ $clave }}" @selected(($filtros['entidad'] ?? '') === $clave)>{{ $nombre }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="accion" class="block text-xs font-medium text-gray-600 mb-1">Acción</label>
            <select id="accion" name="accion" class="w-full rounded-md border-gray-300 text-sm">
                <option value="">Todas</option>
                @foreach(Bitacora::ACCIONES as $clave => $nombre)
                    <option value="{{ $clave }}" @selected(($filtros['accion'] ?? '') === $clave)>{{ $nombre }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="desde" class="block text-xs font-medium text-gray-600 mb-1">Desde</label>
            <input type="date" id="desde" name="desde" value="{{ $filtros['desde'] ?? '' }}" class="w-full rounded-md border-gray-300 text-sm">
        </div>
        <div>
            <label for="hasta" class="block text-xs font-medium text-gray-600 mb-1">Hasta</label>
            <input type="date" id="hasta" name="hasta" value="{{ $filtros['hasta'] ?? '' }}" class="w-full rounded-md border-gray-300 text-sm">
        </div>
        <div class="md:col-span-6 flex gap-2">
            <button type="submit" class="px-4 py-2 bg-gray-900 text-white text-sm rounded-md hover:bg-gray-700">Filtrar</button>
            @if(array_filter($filtros))
                <a href="{{ route('bitacora.index') }}" class="px-4 py-2 text-sm text-gray-600 hover:text-gray-900">Quitar filtros</a>
            @endif
        </div>
    </form>

    @if($errors->any())
        <div class="rounded-md bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif

    <!-- Registros -->
    <div class="bg-white rounded-lg shadow divide-y divide-gray-100">
        @forelse($registros as $r)
            <div class="p-4 flex flex-col md:flex-row gap-3 md:gap-6">
                <!-- Cuándo -->
                <div class="md:w-36 shrink-0 text-sm">
                    <div class="font-medium text-gray-900 tabular-nums">{{ $r->fecha->format('d/m/Y') }}</div>
                    <div class="text-gray-500 tabular-nums">{{ $r->fecha->format('H:i:s') }}</div>
                </div>

                <!-- Qué y cómo -->
                <div class="flex-1 min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-2 py-0.5 text-xs font-medium rounded-full {{ $estiloAccion[$r->accion] ?? 'bg-gray-100 text-gray-800' }}">
                            {{ Bitacora::ACCIONES[$r->accion] ?? $r->accion }}
                        </span>
                        <span class="text-xs text-gray-500">{{ Bitacora::ENTIDADES[$r->entidad] ?? $r->entidad }}</span>
                        @if($url = $r->urlEntidad())
                            <a href="{{ $url }}" class="text-sm font-medium text-blue-700 hover:underline truncate">{{ $r->descripcion }}</a>
                        @else
                            <span class="text-sm font-medium text-gray-900 truncate">{{ $r->descripcion }}</span>
                        @endif
                        <a href="{{ route('bitacora.index', ['entidad' => $r->entidad, 'id' => $r->entidad_id]) }}"
                           class="text-xs text-gray-400 hover:text-gray-700" title="Ver todo el historial de este registro">historial</a>
                    </div>

                    <div class="mt-1 text-xs text-gray-500">
                        {{ $r->origen ?? 'Origen desconocido' }}@if($r->contexto) · <span class="text-gray-700">{{ $r->contexto }}</span>@endif
                        @if($r->usuario) · {{ $r->usuario }}@endif
                        @if($r->ip) · IP {{ $r->ip }}@endif
                    </div>

                    @if($r->cambios)
                        <dl class="mt-2 grid grid-cols-1 sm:grid-cols-[max-content_1fr] gap-x-4 gap-y-0.5 text-sm">
                            @foreach($r->cambios as $campo => [$antes, $despues])
                                <dt class="text-gray-500">{{ $etiqueta($campo) }}</dt>
                                <dd class="text-gray-900 break-words">
                                    @if($r->accion === 'creado')
                                        {{ $valor($despues) }}
                                    @elseif($r->accion === 'eliminado')
                                        <span class="line-through text-gray-500">{{ $valor($antes) }}</span>
                                    @else
                                        <span class="text-gray-500">{{ $valor($antes) }}</span>
                                        <span class="text-gray-400" aria-label="cambió a">→</span>
                                        <span class="font-medium">{{ $valor($despues) }}</span>
                                    @endif
                                </dd>
                            @endforeach
                        </dl>
                    @endif
                </div>
            </div>
        @empty
            <div class="p-8 text-center text-sm text-gray-500">
                No hay cambios registrados{{ array_filter($filtros) ? ' con estos filtros' : ' todavía' }}.
            </div>
        @endforelse
    </div>

    {{ $registros->links() }}
</div>
@endsection
