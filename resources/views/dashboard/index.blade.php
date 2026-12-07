@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
@php
    $dinero = fn ($i, $v) => $i['simbolo'] . ' ' . number_format((float) $v, 2);
    $varias = $indicadores->count() > 1;
    $grande = $varias ? 'text-xl' : 'text-2xl';
    $primero = $indicadores->first();
@endphp
<div class="space-y-6">

    <!-- Indicadores (mismos cálculos que Reportes) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        {{-- Cobrado en el mes --}}
        <div class="bg-white rounded-lg shadow-sm p-5">
            <p class="text-sm text-gray-500 first-letter:uppercase">Cobrado en {{ $primero['resumen']['etiqueta_mes'] ?? now()->locale('es')->isoFormat('MMMM YYYY') }}</p>
            @foreach($indicadores as $i)
                <p class="mt-1 {{ $grande }} font-semibold text-gray-900 tabular-nums">{{ $dinero($i, $i['resumen']['cobrado_mes']) }}</p>
            @endforeach
            <div class="mt-1 text-xs text-gray-500 space-y-0.5">
                @foreach($indicadores as $i)
                    @php $v = $i['resumen']['variacion_mes']; @endphp
                    <p>
                        @if($v === null)
                            Sin cobros el mes anterior para comparar{{ $varias ? ' (' . $i['simbolo'] . ')' : '' }}
                        @else
                            <span class="font-semibold" style="color: {{ $v >= 0 ? '#006c10' : '#b42324' }}">{{ $v >= 0 ? '▲ +' : '▼ ' }}{{ number_format($v, 1) }}%</span>
                            vs. mismo avance del mes anterior ({{ $dinero($i, $i['resumen']['cobrado_mes_anterior']) }})
                        @endif
                    </p>
                @endforeach
            </div>
        </div>

        {{-- Vencimientos del mes --}}
        <div class="bg-white rounded-lg shadow-sm p-5">
            <p class="text-sm text-gray-500 first-letter:uppercase">Por cobrar de lo que vence en {{ now()->locale('es')->isoFormat('MMMM') }}</p>
            @foreach($indicadores as $i)
                <p class="mt-1 {{ $grande }} font-semibold text-gray-900 tabular-nums">
                    {{ $i['mes'] && !$i['mes']['sin_datos'] ? $dinero($i, $i['mes']['pendiente']) : '—' }}
                </p>
            @endforeach
            <div class="mt-1 text-xs text-gray-500 space-y-0.5">
                @foreach($indicadores as $i)
                    @if($i['mes'] && !$i['mes']['sin_datos'])
                        <p>
                            @if($i['mes']['vencido'] > 0)
                                <span class="font-semibold text-orange-700">{{ $dinero($i, $i['mes']['vencido']) }} ya vencido</span> ·
                            @endif
                            {{ $dinero($i, $i['mes']['por_vencer']) }} por vencer
                        </p>
                    @endif
                @endforeach
            </div>
        </div>

        {{-- Cartera vencida --}}
        <a href="{{ route('pagos-pendientes.index') }}" class="block bg-white rounded-lg shadow-sm p-5 hover:ring-1 hover:ring-blue-200 transition">
            <p class="text-sm text-gray-500">Cartera vencida</p>
            @foreach($indicadores as $i)
                <p class="mt-1 {{ $grande }} font-semibold text-gray-900 tabular-nums">{{ $dinero($i, $i['cartera']['total']) }}</p>
            @endforeach
            <div class="mt-1 text-xs text-gray-500 space-y-0.5">
                @foreach($indicadores as $i)
                    <p>{{ $i['cartera']['servicios'] }} servicios de {{ $i['cartera']['clientes'] }} clientes{{ $varias ? ' (' . $i['simbolo'] . ')' : '' }}</p>
                @endforeach
                <p class="text-blue-700">Ver pagos pendientes →</p>
            </div>
        </a>

        {{-- Ingreso recurrente --}}
        <div class="bg-white rounded-lg shadow-sm p-5">
            <p class="text-sm text-gray-500">Ingreso recurrente mensual</p>
            @foreach($indicadores as $i)
                <p class="mt-1 {{ $grande }} font-semibold text-gray-900 tabular-nums">{{ $dinero($i, $i['recurrente']['mensual']) }}</p>
            @endforeach
            <p class="mt-1 text-xs text-gray-500">
                {{ $indicadores->sum(fn ($i) => $i['recurrente']['servicios']) }} servicios activos de {{ $clientesActivos }} clientes activos
            </p>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <!-- Para cobrar -->
        <div class="xl:col-span-2 bg-white rounded-lg shadow-sm">
            <div class="px-5 py-4 border-b border-gray-200 flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-gray-900">Para cobrar</h2>
                    <p class="text-xs text-gray-500">Vencidos en los últimos {{ $diasAtras }} días y los que vencen en los próximos {{ $diasAdelante }}.</p>
                </div>
                <a href="{{ route('pagos-pendientes.index') }}" class="text-sm text-blue-700 hover:text-blue-800">Ver todos los pendientes →</a>
            </div>

            @if($paraCobrar->isEmpty())
                <p class="px-5 py-8 text-sm text-gray-500 text-center">Nada por cobrar en estas fechas. 🎉</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs text-gray-500">
                                <th class="px-5 py-2 font-medium">Cliente</th>
                                <th class="px-3 py-2 font-medium">Servicio</th>
                                <th class="px-3 py-2 font-medium">Vence</th>
                                <th class="px-3 py-2 font-medium text-right">Por cobrar</th>
                                <th class="px-3 py-2 font-medium">Estado</th>
                                <th class="px-5 py-2"><span class="sr-only">Acción</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($paraCobrar as $s)
                                <tr>
                                    <td class="px-5 py-2.5">
                                        <div class="font-medium text-gray-900">{{ $s->cliente->razon_social }}</div>
                                        <div class="text-xs text-gray-500">{{ $s->cliente->ruc }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 text-gray-700">
                                        <a href="{{ route('servicios.show', $s) }}" class="hover:text-blue-700">{{ $s->catalogoServicio->nombre ?? 'Servicio' }}</a>
                                    </td>
                                    <td class="px-3 py-2.5 text-gray-700 whitespace-nowrap tabular-nums">{{ $s->fecha_vencimiento->format('d/m/Y') }}</td>
                                    <td class="px-3 py-2.5 text-right font-semibold text-gray-900 whitespace-nowrap tabular-nums">
                                        {{ \App\Models\HistorialPago::simbolo($s->moneda) }} {{ number_format($s->saldo, 2) }}
                                        @if((float) $s->monto_abonado > 0)
                                            <div class="text-xs font-normal text-gray-500">abonó {{ number_format($s->monto_abonado, 2) }}</div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        @if($s->dias < 0)
                                            <span class="inline-flex items-center gap-1 text-xs font-medium text-orange-700">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                Atrasado {{ -$s->dias }} {{ $s->dias === -1 ? 'día' : 'días' }}
                                            </span>
                                        @elseif($s->dias === 0)
                                            <span class="text-xs font-medium text-gray-900">Vence hoy</span>
                                        @else
                                            <span class="text-xs text-gray-600">Vence en {{ $s->dias }} {{ $s->dias === 1 ? 'día' : 'días' }}</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-2.5 text-right whitespace-nowrap">
                                        <a href="{{ route('pagos.create', ['cliente_id' => $s->cliente_id, 'servicio_id' => $s->id]) }}"
                                           class="text-xs font-medium text-blue-700 hover:text-blue-800">Registrar pago</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="space-y-6">
            <!-- Últimos pagos -->
            <div class="bg-white rounded-lg shadow-sm">
                <div class="px-5 py-4 border-b border-gray-200 flex items-baseline justify-between gap-2">
                    <h2 class="text-base font-semibold text-gray-900">Últimos pagos</h2>
                    <a href="{{ route('pagos.index') }}" class="text-sm text-blue-700 hover:text-blue-800">Ver todos →</a>
                </div>
                @forelse($ultimosPagos as $p)
                    <div class="px-5 py-2.5 flex items-center justify-between gap-3 border-b border-gray-100 last:border-0">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-gray-900 truncate">{{ $p->cliente->razon_social ?? '—' }}</p>
                            <p class="text-xs text-gray-500">{{ $p->fecha_pago->format('d/m/Y') }} · {{ ucfirst($p->metodo_pago) }}{{ $p->banco ? ' · ' . $p->banco : '' }}</p>
                        </div>
                        <p class="text-sm font-semibold text-gray-900 whitespace-nowrap tabular-nums">{{ $p->simbolo_moneda }} {{ number_format($p->monto_pagado, 2) }}</p>
                    </div>
                @empty
                    <p class="px-5 py-6 text-sm text-gray-500">Aún no hay pagos registrados.</p>
                @endforelse
            </div>

            <!-- Órdenes de pago por WhatsApp -->
            <a href="{{ route('envios.index') }}" class="block bg-white rounded-lg shadow-sm p-5 hover:ring-1 hover:ring-blue-200 transition">
                <p class="text-sm text-gray-500">Órdenes de pago enviadas por WhatsApp</p>
                <p class="mt-1 text-2xl font-semibold text-gray-900 tabular-nums">{{ $enviosHoy }} <span class="text-sm font-normal text-gray-500">hoy</span></p>
                <p class="mt-1 text-xs text-gray-500">{{ $enviosMes }} este mes · <span class="text-blue-700">Enviar órdenes →</span></p>
            </a>
        </div>
    </div>
</div>
@endsection
