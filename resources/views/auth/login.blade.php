<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Login - Imaginatics</title>
    @include('partials.pwa-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-50 min-h-screen flex items-center justify-center p-4">
    <div class="w-full max-w-md">
        <div class="bg-white rounded-2xl shadow-xl overflow-hidden">
            {{-- Logo oficial sobre blanco, con su zona de protección (2x = dos veces el diámetro del punto) --}}
            <div class="px-8 pt-10 pb-4 flex flex-col items-center border-b border-gray-100">
                <h1 class="sr-only">Imaginatics Perú — Gestión de pagos</h1>
                <img src="/img/marca/logo.png" alt="Imaginatics" class="w-44 h-auto">
                <p class="mt-8 text-sm font-bold text-gray-500">Gestión de clientes y pagos</p>
            </div>

            <div class="p-8">
                <form method="POST" action="{{ route('auth.login') }}" class="space-y-6">
                    @csrf

                    <div>
                        <label for="celular" class="block text-sm font-medium text-gray-700 mb-2">
                            Número de Celular
                        </label>
                        <input type="text"
                               id="celular"
                               name="celular"
                               value="{{ old('celular') }}"
                               placeholder="999999999"
                               autocomplete="username webauthn"
                               required
                               autofocus
                               class="w-full px-4 py-3 rounded-lg border border-gray-300 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 @error('celular') border-red-500 @enderror">
                        @error('celular')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="password" class="block text-sm font-medium text-gray-700 mb-2">
                            Contraseña
                        </label>
                        <input type="password"
                               id="password"
                               name="password"
                               placeholder="••••••••"
                               required
                               class="w-full px-4 py-3 rounded-lg border border-gray-300 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 @error('password') border-red-500 @enderror">
                        @error('password')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <button type="submit"
                            class="w-full bg-blue-600 text-white font-semibold py-3 px-4 rounded-lg hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 transition-all">
                        Iniciar Sesión
                    </button>
                </form>

                {{-- Face ID / huella: se muestra solo si el navegador lo permite --}}
                <div id="passkey" class="hidden">
                    <div class="my-6 flex items-center gap-3 text-xs text-gray-400">
                        <span class="h-px flex-1 bg-gray-200"></span> o <span class="h-px flex-1 bg-gray-200"></span>
                    </div>
                    <button type="button" id="passkey-boton"
                            class="w-full flex items-center justify-center gap-2 py-3 px-4 rounded-lg border border-gray-300 bg-white text-gray-800 font-semibold hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 disabled:opacity-50">
                        <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7.864 4.243A7.5 7.5 0 0119.5 10.5c0 2.92-.556 5.709-1.568 8.268M5.742 6.364A7.465 7.465 0 004.5 10.5a7.464 7.464 0 01-1.15 3.993m1.989 3.559A11.209 11.209 0 008.25 10.5a3.75 3.75 0 117.5 0c0 .527-.021 1.049-.064 1.565M12 10.5a14.94 14.94 0 01-3.6 9.75m6.633-4.596a18.666 18.666 0 01-2.485 5.33"/>
                        </svg>
                        <span id="passkey-texto">Entrar con Face ID o huella</span>
                    </button>
                    <p id="passkey-error" class="mt-3 text-sm text-red-600 text-center" role="alert"></p>
                </div>

            </div>
        </div>

        <div class="mt-6 text-center text-sm text-gray-600">
            <p>&copy; {{ date('Y') }} Imaginatics Perú SAC. Todos los derechos reservados.</p>
        </div>
    </div>
    <script type="module">
        const caja = document.getElementById('passkey');
        const boton = document.getElementById('passkey-boton');
        const texto = document.getElementById('passkey-texto');
        const error = document.getElementById('passkey-error');

        if (window.Passkeys?.isSupported()) {
            caja.classList.remove('hidden');

            boton.addEventListener('click', async () => {
                boton.disabled = true;
                error.textContent = '';
                texto.textContent = 'Esperando a Face ID…';
                try {
                    const r = await window.Passkeys.verify({ remember: true });
                    location.href = r?.redirect || '/dashboard';
                } catch (e) {
                    error.textContent = window.mensajePasskey(e);
                    texto.textContent = 'Entrar con Face ID o huella';
                    boton.disabled = false;
                }
            });
        }
    </script>
</body>
</html>
