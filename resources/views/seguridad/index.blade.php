@extends('layouts.app')

@section('title', 'Face ID y huella')

@section('content')
<div class="max-w-2xl space-y-6"
     x-data="{
         soportado: window.Passkeys?.isSupported() ?? false,
         cargando: false,
         error: '',
         borrando: null,
         nombreDispositivo() {
             const ua = navigator.userAgent;
             if (/iPhone/.test(ua)) return 'iPhone';
             if (/iPad/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1)) return 'iPad';
             if (/Android/.test(ua)) return 'Android';
             if (/Macintosh/.test(ua)) return 'Mac';
             if (/Windows/.test(ua)) return 'Windows';
             return 'Este dispositivo';
         },
         async activar() {
             this.cargando = true; this.error = '';
             try {
                 await window.Passkeys.register({ name: this.nombreDispositivo() });
                 localStorage.setItem('passkey-activa', '1');
                 location.reload();
             } catch (e) {
                 this.error = window.mensajePasskey(e);
             } finally {
                 this.cargando = false;
             }
         },
         async quitar(id) {
             this.error = '';
             const r = await fetch('/user/passkeys/' + id, {
                 method: 'DELETE',
                 headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' },
             });
             if (r.ok) { location.reload(); } else { this.error = 'No se pudo quitar (' + r.status + '). Recarga la página e inténtalo de nuevo.'; }
         },
     }">

    <div class="bg-white shadow-sm rounded-lg p-6">
        <div class="flex items-start gap-4">
            <svg class="w-10 h-10 shrink-0 text-blue-600" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M7.864 4.243A7.5 7.5 0 0119.5 10.5c0 2.92-.556 5.709-1.568 8.268M5.742 6.364A7.465 7.465 0 004.5 10.5a7.464 7.464 0 01-1.15 3.993m1.989 3.559A11.209 11.209 0 008.25 10.5a3.75 3.75 0 117.5 0c0 .527-.021 1.049-.064 1.565M12 10.5a14.94 14.94 0 01-3.6 9.75m6.633-4.596a18.666 18.666 0 01-2.485 5.33"/>
            </svg>
            <div class="flex-1">
                <h2 class="text-base font-bold text-gray-900">Entrar con Face ID o huella</h2>
                <p class="mt-1 text-sm text-gray-600">
                    Activa este dispositivo y la próxima vez entra con un toque, sin escribir la contraseña.
                    Tu cara o huella nunca salen del teléfono: el sistema solo guarda una llave que tu dispositivo desbloquea.
                    La contraseña sigue funcionando por si acaso.
                </p>

                <div class="mt-4">
                    <button type="button" x-show="soportado" @click="activar()" :disabled="cargando"
                            class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-semibold rounded-md hover:bg-blue-700 disabled:opacity-50">
                        <span x-show="!cargando">Activar en este dispositivo</span>
                        <span x-show="cargando" style="display:none">Esperando a Face ID…</span>
                    </button>
                    <p x-show="!soportado" style="display:none" class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-md px-3 py-2">
                        Este navegador no permite Face ID ni huella. Ábrelo en Safari (iPhone) o Chrome (Android), con https.
                    </p>
                    <p x-show="error" x-text="error" style="display:none" class="mt-3 text-sm text-red-600" role="alert"></p>
                </div>
            </div>
        </div>
    </div>

    <div class="bg-white shadow-sm rounded-lg">
        <h3 class="px-6 py-4 border-b border-gray-200 text-sm font-bold text-gray-900">Dispositivos activados</h3>
        @forelse($passkeys as $p)
            <div class="px-6 py-4 flex items-center justify-between gap-4 border-b border-gray-100 last:border-0">
                <div class="min-w-0">
                    <p class="text-sm font-medium text-gray-900">{{ $p->name }}</p>
                    <p class="text-xs text-gray-500">
                        {{ $p->authenticator ?? 'Llave de acceso' }} · activado el {{ $p->created_at->format('d/m/Y') }}
                        · {{ $p->last_used_at ? 'último uso ' . $p->last_used_at->format('d/m/Y H:i') : 'sin usar aún' }}
                    </p>
                </div>
                <div class="shrink-0">
                    <button type="button" x-show="borrando !== {{ $p->id }}" @click="borrando = {{ $p->id }}"
                            class="text-sm text-red-600 hover:text-red-800">Quitar</button>
                    <span x-show="borrando === {{ $p->id }}" style="display:none" class="flex items-center gap-2 text-sm">
                        <button type="button" @click="quitar({{ $p->id }})" class="px-2 py-1 rounded bg-red-600 text-white">Sí, quitar</button>
                        <button type="button" @click="borrando = null" class="px-2 py-1 rounded border border-gray-300 text-gray-700">No</button>
                    </span>
                </div>
            </div>
        @empty
            <p class="px-6 py-6 text-sm text-gray-500">Aún no hay dispositivos activados.</p>
        @endforelse
    </div>
</div>
@endsection
