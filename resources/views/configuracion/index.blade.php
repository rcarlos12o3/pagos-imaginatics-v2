@extends('layouts.app')

@section('title', 'Configuración')

@section('content')
<div class="max-w-3xl space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-gray-900">Configuración del sistema</h1>
        <p class="text-sm text-gray-500">Los cambios valen de inmediato para los envíos y consultas, sin desplegar nada.</p>
    </div>

    <form method="POST" action="{{ route('configuracion.update') }}" class="space-y-6"
          x-data="{
              probando: false,
              resultado: null,
              async probar() {
                  this.probando = true; this.resultado = null;
                  // $root es el formulario (this.$el sería el botón que se tocó)
                  const f = this.$root;
                  try {
                      const r = await fetch(@js(route('configuracion.probar-whatsapp')), {
                          method: 'POST',
                          headers: {
                              'Content-Type': 'application/json',
                              'Accept': 'application/json',
                              'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                          },
                          body: JSON.stringify({
                              api_url_whatsapp: f.api_url_whatsapp.value,
                              instancia_whatsapp: f.instancia_whatsapp.value,
                              token_whatsapp: f.token_whatsapp.value,
                          }),
                      });
                      const data = await r.json();
                      this.resultado = r.ok
                          ? data
                          : { conectado: false, mensaje: Object.values(data.errors ?? {})[0]?.[0] ?? data.message ?? 'No se pudo probar.' };
                  } catch (e) {
                      console.error('Probar conexión', e);
                      this.resultado = { conectado: false, mensaje: navigator.onLine
                          ? 'No se pudo probar (' + (e?.message || 'respuesta inesperada') + '). Recarga la página e inténtalo de nuevo.'
                          : 'No se pudo probar: no hay conexión a internet.' };
                  } finally {
                      this.probando = false;
                  }
              },
          }">
        @csrf
        @method('PUT')

        <!-- WhatsApp -->
        <div class="bg-white rounded-lg shadow-sm p-5 space-y-4">
            <div>
                <div class="text-sm font-semibold text-gray-900">WhatsApp (Evolution API)</div>
                <div class="text-xs text-gray-500 mt-0.5">Servidor e instancia desde los que se envían las órdenes de pago y las comunicaciones.</div>
            </div>

            <div>
                <label for="api_url_whatsapp" class="block text-sm font-medium text-gray-700 mb-1">URL del servidor</label>
                <input type="url" id="api_url_whatsapp" name="api_url_whatsapp" value="{{ old('api_url_whatsapp', $url) }}" required
                       placeholder="https://evolution.tu-dominio.com"
                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                @error('api_url_whatsapp')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="instancia_whatsapp" class="block text-sm font-medium text-gray-700 mb-1">Instancia</label>
                    <input type="text" id="instancia_whatsapp" name="instancia_whatsapp" value="{{ old('instancia_whatsapp', $instancia) }}" required maxlength="100"
                           class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    <p class="mt-1 text-xs text-gray-500">El nombre tal como aparece en Evolution API.</p>
                    @error('instancia_whatsapp')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="token_whatsapp" class="block text-sm font-medium text-gray-700 mb-1">API key</label>
                    <input type="password" id="token_whatsapp" name="token_whatsapp" autocomplete="off"
                           placeholder="{{ $tokenWhatsapp ? 'Guardada (' . $tokenWhatsapp . ')' : 'Sin configurar' }}"
                           class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    <p class="mt-1 text-xs text-gray-500">Déjala vacía para mantener la guardada.</p>
                    @error('token_whatsapp')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3 pt-1">
                <button type="button" @click="probar()" :disabled="probando"
                        class="inline-flex items-center gap-2 px-3 py-2 text-sm font-medium rounded-lg border border-gray-300 text-gray-700 bg-white hover:bg-gray-50 disabled:opacity-50">
                    <svg class="w-4 h-4 text-gray-500" :class="probando && 'animate-spin'" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                    <span x-text="probando ? 'Probando…' : 'Probar conexión'"></span>
                </button>
                <p x-show="resultado" style="display: none" role="status"
                   class="text-sm inline-flex items-center gap-1.5"
                   :class="resultado?.conectado ? 'text-green-700' : 'text-red-700'">
                    <span class="w-2 h-2 rounded-full" :class="resultado?.conectado ? 'bg-green-500' : 'bg-red-500'"></span>
                    <span x-text="resultado?.mensaje"></span>
                </p>
            </div>
            <p class="text-xs text-gray-500">La prueba usa los datos escritos arriba, sin guardarlos.</p>
        </div>

        <!-- Consulta RUC -->
        <div class="bg-white rounded-lg shadow-sm p-5 space-y-4">
            <div>
                <div class="text-sm font-semibold text-gray-900">Consulta RUC</div>
                <div class="text-xs text-gray-500 mt-0.5">Token del servicio que completa los datos del cliente a partir del RUC.</div>
            </div>
            <div class="sm:w-1/2">
                <label for="token_ruc" class="block text-sm font-medium text-gray-700 mb-1">Token</label>
                <input type="password" id="token_ruc" name="token_ruc" autocomplete="off"
                       placeholder="{{ $tokenRuc ? 'Guardado (' . $tokenRuc . ')' : 'Sin configurar' }}"
                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                <p class="mt-1 text-xs text-gray-500">Déjalo vacío para mantener el guardado.</p>
                @error('token_ruc')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <!-- Apps aliadas -->
        <div class="bg-white rounded-lg shadow-sm p-5 space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="text-sm font-semibold text-gray-900">Apps aliadas</div>
                    <div class="text-xs text-gray-500 mt-0.5">Sistemas que cortan o habilitan el servicio según los pagos registrados aquí.</div>
                </div>
                <a href="{{ route('aliados.index') }}"
                   class="inline-flex items-center gap-1 px-3 py-2 text-sm font-medium rounded-lg border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                    Administrar apps
                    <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                </a>
            </div>
            <p class="text-sm text-gray-700">
                @forelse($appsAliadas as $app)
                    {{ $app->nombre }}{{ $app->activo ? '' : ' (desactivada)' }}{{ !$loop->last ? ' · ' : '' }}
                @empty
                    <span class="text-gray-500">Todavía no hay apps registradas.</span>
                @endforelse
            </p>
            <div class="sm:w-1/2">
                <label for="contacto_whatsapp_aliados" class="block text-sm font-medium text-gray-700 mb-1">WhatsApp de contacto</label>
                <input type="text" id="contacto_whatsapp_aliados" name="contacto_whatsapp_aliados" inputmode="tel"
                       value="{{ old('contacto_whatsapp_aliados', $contactoAliados) }}" placeholder="51989613295"
                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                <p class="mt-1 text-xs text-gray-500">Las apps lo muestran al cliente con el servicio cortado. Con código de país, sin espacios.</p>
                @error('contacto_whatsapp_aliados')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="flex items-center justify-between gap-3">
            <a href="{{ route('bitacora.index', ['entidad' => 'configuracion']) }}" class="text-sm text-gray-500 hover:text-gray-700">Ver cambios anteriores</a>
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg text-sm font-medium hover:bg-blue-700">
                Guardar configuración
            </button>
        </div>
    </form>
</div>
@endsection
