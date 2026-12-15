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

                    <div class="flex gap-2">
                        <button type="submit"
                                class="flex-1 bg-blue-600 text-white font-semibold py-3 px-4 rounded-lg hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 transition-all">
                            Iniciar Sesión
                        </button>

                        {{-- Face ID / huella: aparece solo si el navegador lo permite --}}
                        <button type="button" id="passkey-boton" hidden
                                title="Entrar con Face ID o huella" aria-label="Entrar con Face ID o huella"
                                class="shrink-0 w-12 flex items-center justify-center rounded-lg border border-gray-300 bg-white text-blue-600 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 disabled:opacity-50 disabled:animate-pulse">
                            {{-- Ícono tipo Face ID: esquinas de escaneo y una cara --}}
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M3 8V6a3 3 0 013-3h2M16 3h2a3 3 0 013 3v2M21 16v2a3 3 0 01-3 3h-2M8 21H6a3 3 0 01-3-3v-2"/>
                                <path d="M9 9v1.5M15 9v1.5M12 9v3.5h-1M9 15.5a4.5 4.5 0 006 0"/>
                            </svg>
                        </button>
                    </div>
                    <p id="passkey-error" class="text-sm text-red-600 text-center empty:hidden" role="alert"></p>
                </form>

            </div>
        </div>

        <div class="mt-6 text-center text-sm text-gray-600">
            <p>&copy; {{ date('Y') }} Imaginatics Perú SAC. Todos los derechos reservados.</p>
        </div>
    </div>
    <script type="module">
        const boton = document.getElementById('passkey-boton');
        const error = document.getElementById('passkey-error');

        if (window.Passkeys?.isSupported()) {
            boton.hidden = false;

            const entrar = async (automatico = false) => {
                boton.disabled = true;
                error.textContent = '';
                try {
                    const r = await window.Passkeys.verify(); // sin "recordarme", igual que el login con contraseña (usuarios no tiene remember_token)
                    localStorage.setItem('passkey-activa', '1');
                    sessionStorage.removeItem('cerro-sesion');
                    location.href = r?.redirect || '/dashboard';
                } catch (e) {
                    // La sesión ya estaba iniciada (p. ej. otra pestaña): el servidor manda al dashboard
                    if (e?.name === 'UnexpectedResponseError' && e.redirected) {
                        location.href = e.url;
                        return;
                    }
                    // Al abrir la app, si se cancela (o el navegador exige tocar el botón) no se muestra nada
                    if (!(automatico && e?.name === 'UserCancelledError')) {
                        error.textContent = window.mensajePasskey(e);
                    }
                    boton.disabled = false;
                }
            };

            boton.addEventListener('click', () => entrar());

            // Al abrir la app: pide Face ID solo si este dispositivo ya lo usa y no se acaba de cerrar sesión
            if (localStorage.getItem('passkey-activa') && !sessionStorage.getItem('cerro-sesion')) {
                entrar(true);
            }
        }
    </script>
</body>
</html>
