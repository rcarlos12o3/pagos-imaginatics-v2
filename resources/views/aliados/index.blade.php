@extends('layouts.app')

@section('title', 'Apps aliadas')

@section('content')
@php
    $chipEstado = [
        'al_dia' => 'bg-green-50 text-green-700 ring-green-600/20',
        'por_vencer' => 'bg-yellow-50 text-yellow-800 ring-yellow-600/20',
        'vencido' => 'bg-orange-50 text-orange-700 ring-orange-600/20',
        'cortado' => 'bg-red-50 text-red-700 ring-red-600/20',
        'baja' => 'bg-gray-50 text-gray-600 ring-gray-500/20',
    ];
    $chipAviso = [
        'pendiente' => ['Pendiente', 'bg-yellow-50 text-yellow-800 ring-yellow-600/20'],
        'entregado' => ['Entregado', 'bg-green-50 text-green-700 ring-green-600/20'],
        'fallido' => ['Fallido', 'bg-red-50 text-red-700 ring-red-600/20'],
    ];
    $credenciales = session('credenciales');
    $urlConsulta = url('/api/v1/aliados/cuentas') . '/{ruc}';
@endphp

<div class="max-w-5xl space-y-6">
    <a href="{{ route('configuracion.index') }}" class="inline-flex items-center text-sm text-gray-500 hover:text-gray-700">
        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        Configuración
    </a>

    <div>
        <h1 class="text-xl font-semibold text-gray-900">Apps aliadas</h1>
        <p class="text-sm text-gray-500">Sistemas que bloquean o habilitan el servicio según los pagos registrados aquí. Cada servicio se conecta a su app desde su ficha (Editar → Corte automático en app aliada).</p>
    </div>

    @if($credenciales)
        <!-- Credenciales recién creadas: se muestran una sola vez -->
        <div class="rounded-lg border border-yellow-300 bg-yellow-50 p-5 space-y-3" role="alert">
            <div>
                <div class="text-sm font-semibold text-yellow-900">Credenciales de {{ $credenciales['app'] }}</div>
                <p class="text-sm text-yellow-800">Cópialas ahora y pásalas al equipo de la app por un canal privado. Al salir de esta página no se pueden volver a ver; solo regenerar.</p>
            </div>
            @foreach(['llave' => 'Llave de API (Authorization: Bearer …)', 'secreto' => 'Secreto para verificar los avisos'] as $clave => $etiqueta)
                @if(!empty($credenciales[$clave]))
                    <div x-data="{ copiado: false }">
                        <label class="block text-xs font-medium text-yellow-900 mb-1">{{ $etiqueta }}</label>
                        <div class="flex gap-2">
                            <input type="text" readonly value="{{ $credenciales[$clave] }}" x-ref="valor" @focus="$el.select()"
                                   class="flex-1 min-w-0 rounded-md border-yellow-300 bg-white font-mono text-sm">
                            <button type="button"
                                    @click="navigator.clipboard.writeText($refs.valor.value).then(() => { copiado = true; setTimeout(() => copiado = false, 2000) })"
                                    class="px-3 py-2 text-sm font-medium rounded-md border border-yellow-300 bg-white text-yellow-900 hover:bg-yellow-100"
                                    x-text="copiado ? 'Copiado' : 'Copiar'">Copiar</button>
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
    @endif

    <!-- Apps -->
    @forelse($apps as $app)
        @php($porEstado = $cuentasPorEstado[$app->id] ?? collect())
        <div class="bg-white rounded-lg shadow-sm" x-data="{ editando: {{ $errors->any() && old('app_id') == $app->id ? 'true' : 'false' }}, confirmar: null }">
            <div class="p-5 flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-base font-semibold text-gray-900">{{ $app->nombre }}</h2>
                        @if($app->activo)
                            <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full ring-1 ring-inset bg-green-50 text-green-700 ring-green-600/20">Activa</span>
                        @else
                            <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full ring-1 ring-inset bg-gray-50 text-gray-600 ring-gray-500/20">Desactivada: su llave no funciona</span>
                        @endif
                    </div>
                    <p class="text-sm text-gray-600">
                        Llave <span class="font-mono">imag_…{{ $app->token_final }}</span>
                        · {{ $app->servicios_conectados }} {{ $app->servicios_conectados === 1 ? 'servicio conectado' : 'servicios conectados' }}
                    </p>
                    <p class="text-sm text-gray-600 break-all">
                        Avisos: {{ $app->webhook_url ?: 'sin URL (la app solo consulta)' }}
                    </p>
                    <div class="flex flex-wrap gap-1.5 pt-1">
                        @foreach($estados as $estado => $nombre)
                            @if(($porEstado[$estado] ?? 0) > 0)
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full ring-1 ring-inset {{ $chipEstado[$estado] }}">{{ $porEstado[$estado] }} {{ strtolower($nombre) }}</span>
                            @endif
                        @endforeach
                        @if($porEstado->isEmpty())
                            <span class="text-xs text-gray-500">Aún no se informó ninguna cuenta.</span>
                        @endif
                        @if($app->avisos_fallidos > 0)
                            <a href="{{ route('aliados.index', ['app' => $app->id, 'estado' => 'fallido']) }}#avisos"
                               class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full ring-1 ring-inset bg-red-50 text-red-700 ring-red-600/20 hover:bg-red-100">{{ $app->avisos_fallidos }} {{ $app->avisos_fallidos === 1 ? 'aviso fallido' : 'avisos fallidos' }}</a>
                        @endif
                        @if($app->avisos_pendientes > 0)
                            <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full ring-1 ring-inset bg-yellow-50 text-yellow-800 ring-yellow-600/20">{{ $app->avisos_pendientes }} por entregar</span>
                        @endif
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" @click="editando = !editando"
                            class="px-3 py-2 text-sm font-medium rounded-lg border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">Editar</button>
                    <button type="button" @click="confirmar = 'llave'"
                            class="px-3 py-2 text-sm font-medium rounded-lg border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">Nueva llave</button>
                    <button type="button" @click="confirmar = 'secreto'"
                            class="px-3 py-2 text-sm font-medium rounded-lg border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">Nuevo secreto</button>
                </div>
            </div>

            <!-- Confirmar regenerar -->
            <div x-show="confirmar" x-cloak class="mx-5 mb-5 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                <p x-show="confirmar === 'llave'">La llave actual de {{ $app->nombre }} deja de funcionar al instante: la app no podrá consultar hasta que cargue la nueva.</p>
                <p x-show="confirmar === 'secreto'">La app rechazará los avisos hasta que cargue el secreto nuevo.</p>
                <form method="POST" action="{{ route('aliados.regenerar', $app) }}" class="mt-3 flex gap-2">
                    @csrf
                    <input type="hidden" name="que" :value="confirmar">
                    <button type="submit" class="px-3 py-2 text-sm font-medium rounded-md bg-red-600 text-white hover:bg-red-700">Generar nueva</button>
                    <button type="button" @click="confirmar = null" class="px-3 py-2 text-sm font-medium rounded-md border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Cancelar</button>
                </form>
            </div>

            <!-- Editar -->
            <form x-show="editando" x-cloak method="POST" action="{{ route('aliados.update', $app) }}"
                  class="border-t border-gray-200 bg-gray-50 px-5 py-4 grid grid-cols-1 sm:grid-cols-2 gap-4 rounded-b-lg">
                @csrf
                @method('PUT')
                <input type="hidden" name="app_id" value="{{ $app->id }}">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="nombre-{{ $app->id }}">Nombre</label>
                    <input id="nombre-{{ $app->id }}" type="text" name="nombre" required maxlength="100"
                           value="{{ old('app_id') == $app->id ? old('nombre') : $app->nombre }}"
                           class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="url-{{ $app->id }}">URL de avisos (HTTPS)</label>
                    <input id="url-{{ $app->id }}" type="url" name="webhook_url" maxlength="500" placeholder="https://app.ejemplo.com/webhooks/imaginatics"
                           value="{{ old('app_id') == $app->id ? old('webhook_url') : $app->webhook_url }}"
                           class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                </div>
                <label class="flex items-center gap-2 text-sm text-gray-700 sm:col-span-2">
                    <input type="checkbox" name="activo" value="1" @checked($app->activo) class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    Activa (si la desactivas, su llave deja de funcionar y no recibe avisos)
                </label>
                <div class="sm:col-span-2 flex justify-end gap-2">
                    <button type="button" @click="editando = false" class="px-3 py-2 text-sm font-medium rounded-md border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Cancelar</button>
                    <button type="submit" class="px-3 py-2 text-sm font-medium rounded-md bg-blue-600 text-white hover:bg-blue-700">Guardar</button>
                </div>
            </form>
        </div>
    @empty
        <div class="bg-white rounded-lg shadow-sm p-8 text-center text-gray-500">
            <p class="text-lg font-medium">Todavía no hay apps aliadas</p>
            <p class="text-sm mt-1">Registra la primera abajo para obtener su llave de API.</p>
        </div>
    @endforelse

    <!-- Nueva app -->
    <form method="POST" action="{{ route('aliados.store') }}" class="bg-white rounded-lg shadow-sm p-5 space-y-4">
        @csrf
        <div>
            <div class="text-sm font-semibold text-gray-900">Registrar app aliada</div>
            <div class="text-xs text-gray-500 mt-0.5">Se genera su llave de API y su secreto de avisos; se muestran una sola vez.</div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="nombre" class="block text-sm font-medium text-gray-700 mb-1">Nombre</label>
                <input id="nombre" type="text" name="nombre" required maxlength="100" placeholder="Papeat"
                       value="{{ old('app_id') ? '' : old('nombre') }}"
                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
            </div>
            <div>
                <label for="webhook_url" class="block text-sm font-medium text-gray-700 mb-1">URL de avisos (opcional)</label>
                <input id="webhook_url" type="url" name="webhook_url" maxlength="500" placeholder="https://app.ejemplo.com/webhooks/imaginatics"
                       value="{{ old('app_id') ? '' : old('webhook_url') }}"
                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm">
                <p class="mt-1 text-xs text-gray-500">Sin URL, la app solo consulta el estado; no recibe cortes al instante.</p>
            </div>
        </div>
        <div class="flex justify-end">
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg text-sm font-medium hover:bg-blue-700">Registrar app</button>
        </div>
    </form>

    <!-- Datos para el equipo de la app -->
    <div class="bg-white rounded-lg shadow-sm p-5 space-y-2 text-sm text-gray-700">
        <div class="text-sm font-semibold text-gray-900">Datos para el equipo de la app</div>
        <p>Consulta de estado: <span class="font-mono text-xs bg-gray-50 rounded px-1.5 py-0.5 break-all">GET {{ $urlConsulta }}</span> con <span class="font-mono text-xs">Authorization: Bearer &lt;llave&gt;</span>.</p>
        <p>Avisos: POST a su URL con la cabecera <span class="font-mono text-xs">X-Imaginatics-Firma: t=…,v1=…</span> (HMAC-SHA256 de <span class="font-mono text-xs">t.cuerpo</span> con el secreto). Reintentos a 1 min, 5 min, 30 min, 2 h, 6 h y 24 h.</p>
    </div>

    <!-- Avisos -->
    <div id="avisos" class="bg-white shadow-sm rounded-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200 flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold text-gray-900">Avisos enviados</h2>
            <div class="flex items-center gap-3 text-sm">
                @if(request('estado') === 'fallido' || request('app'))
                    <a href="{{ route('aliados.index') }}#avisos" class="text-gray-500 hover:text-gray-700">Ver todos</a>
                @else
                    <a href="{{ route('aliados.index', ['estado' => 'fallido']) }}#avisos" class="text-gray-500 hover:text-gray-700">Solo fallidos</a>
                @endif
                <span class="text-gray-500">{{ $eventos->total() }} {{ $eventos->total() === 1 ? 'aviso' : 'avisos' }}</span>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Fecha</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Cuenta</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Aviso</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Entrega</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider"><span class="sr-only">Acciones</span></th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($eventos as $evento)
                        @php([$avisoNombre, $avisoClase] = $chipAviso[$evento->estado] ?? [$evento->estado, $chipAviso['pendiente'][1]])
                        <tr>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                {{ $evento->creado_en?->format('d/m/Y H:i') }}
                                <div class="text-xs text-gray-500">{{ $evento->app?->nombre }}</div>
                            </td>
                            <td class="px-6 py-4 text-sm">
                                <div class="text-gray-900 max-w-xs truncate">{{ $evento->cuenta?->cliente?->razon_social ?? '—' }}</div>
                                <div class="text-gray-500 whitespace-nowrap">RUC {{ $evento->cuenta?->cliente?->ruc }} · versión {{ $evento->datos['version'] ?? '—' }}</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                <span class="font-mono text-xs text-gray-900">{{ $evento->evento }}</span>
                                @if(isset($evento->datos['estado']))
                                    <div class="text-xs text-gray-500">{{ $estados[$evento->datos['estado']] ?? $evento->datos['estado'] }}</div>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-sm">
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full ring-1 ring-inset {{ $avisoClase }}">{{ $avisoNombre }}</span>
                                <div class="text-xs text-gray-500 mt-0.5">
                                    {{ $evento->intentos }} {{ $evento->intentos === 1 ? 'intento' : 'intentos' }}
                                    @if($evento->estado === 'pendiente' && $evento->proximo_intento_en)
                                        · próximo {{ $evento->proximo_intento_en->format('d/m H:i') }}
                                    @endif
                                </div>
                                @if($evento->ultimo_error && $evento->estado !== 'entregado')
                                    <div class="text-xs text-red-700 max-w-xs truncate" title="{{ $evento->ultimo_error }}">{{ $evento->ultimo_error }}</div>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-right text-sm">
                                @if($evento->estado === 'fallido')
                                    <form method="POST" action="{{ route('aliados.reintentar', $evento) }}">
                                        @csrf
                                        <button type="submit" class="text-blue-600 hover:text-blue-800 font-medium">Reintentar</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-8 text-center text-sm text-gray-500">
                                {{ request('estado') === 'fallido' ? 'No hay avisos fallidos.' : 'Todavía no se envió ningún aviso.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($eventos->hasPages())
            <div class="px-4 py-3 border-t border-gray-200">{{ $eventos->links() }}</div>
        @endif
    </div>
</div>
@endsection
