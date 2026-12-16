@extends('layouts.app')

@section('title', 'Mi perfil')

@section('content')
<div class="max-w-3xl space-y-6">
    <!-- Encabezado -->
    <div class="bg-white rounded-lg shadow-sm p-5 flex flex-wrap items-center gap-4">
        <div class="w-14 h-14 rounded-full bg-blue-600 flex items-center justify-center text-lg font-bold text-white shrink-0">
            {{ $usuario->iniciales }}
        </div>
        <div class="flex-1 min-w-0">
            <h1 class="text-xl font-semibold text-gray-900 truncate">{{ $usuario->nombre }}</h1>
            <p class="text-sm text-gray-500">
                Entra con el celular {{ $usuario->celular }}
                @if($usuario->ultimo_acceso)
                    · último acceso {{ $usuario->ultimo_acceso->format('d/m/Y H:i') }}
                @endif
            </p>
        </div>
    </div>

    <!-- Datos -->
    <form method="POST" action="{{ route('perfil.update') }}" class="bg-white rounded-lg shadow-sm p-5 space-y-4">
        @csrf
        @method('PUT')
        <div>
            <div class="text-sm font-semibold text-gray-900">Datos personales</div>
            <div class="text-xs text-gray-500 mt-0.5">Tu nombre aparece en el menú y en la bitácora de cambios.</div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="nombre" class="block text-sm font-medium text-gray-700 mb-1">Nombre completo</label>
                <input type="text" id="nombre" name="nombre" value="{{ old('nombre', $usuario->nombre) }}" required maxlength="100" autocomplete="name"
                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                @error('nombre')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="celular" class="block text-sm font-medium text-gray-700 mb-1">Celular</label>
                <input type="tel" id="celular" name="celular" value="{{ old('celular', $usuario->celular) }}" required inputmode="numeric" pattern="[0-9]{9,15}" autocomplete="tel"
                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                <p class="mt-1 text-xs text-gray-500">Es con el que inicias sesión. Si lo cambias, entra con el nuevo.</p>
                @error('celular')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg text-sm font-medium hover:bg-blue-700">
                Guardar datos
            </button>
        </div>
    </form>

    <!-- Contraseña -->
    <form method="POST" action="{{ route('perfil.clave') }}" class="bg-white rounded-lg shadow-sm p-5 space-y-4">
        @csrf
        @method('PUT')
        <div>
            <div class="text-sm font-semibold text-gray-900">Contraseña</div>
            <div class="text-xs text-gray-500 mt-0.5">Al cambiarla se cierran las sesiones abiertas en otros dispositivos. Face ID sigue funcionando.</div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label for="clave_actual" class="block text-sm font-medium text-gray-700 mb-1">Contraseña actual</label>
                <input type="password" id="clave_actual" name="clave_actual" required autocomplete="current-password"
                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                @error('clave_actual')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="nueva_clave" class="block text-sm font-medium text-gray-700 mb-1">Nueva contraseña</label>
                <input type="password" id="nueva_clave" name="nueva_clave" required minlength="8" autocomplete="new-password"
                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                @error('nueva_clave')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="nueva_clave_confirmation" class="block text-sm font-medium text-gray-700 mb-1">Repite la nueva</label>
                <input type="password" id="nueva_clave_confirmation" name="nueva_clave_confirmation" required minlength="8" autocomplete="new-password"
                       class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">
                Cambiar contraseña
            </button>
        </div>
    </form>

    <!-- Accesos -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <a href="{{ route('seguridad.index') }}" class="bg-white rounded-lg shadow-sm p-5 hover:ring-1 hover:ring-blue-500 transition">
            <p class="text-sm font-semibold text-gray-900">Face ID y huella →</p>
            <p class="mt-1 text-xs text-gray-500">
                {{ $dispositivos ? $dispositivos . ' ' . ($dispositivos === 1 ? 'dispositivo activado' : 'dispositivos activados') : 'Aún no activas ningún dispositivo' }}
            </p>
        </a>
        <a href="{{ route('configuracion.index') }}" class="bg-white rounded-lg shadow-sm p-5 hover:ring-1 hover:ring-blue-500 transition">
            <p class="text-sm font-semibold text-gray-900">Configuración del sistema →</p>
            <p class="mt-1 text-xs text-gray-500">WhatsApp (Evolution API) y consulta RUC</p>
        </a>
    </div>
</div>
@endsection
