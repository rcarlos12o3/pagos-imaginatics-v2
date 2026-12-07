@extends('layouts.app')

@section('title', 'Confirmar contraseña')

@section('content')
<div class="max-w-md">
    <form method="POST" action="{{ url('/confirmar-clave') }}" class="bg-white shadow-sm rounded-lg p-6 space-y-4">
        @csrf
        <p class="text-sm text-gray-600">
            Por seguridad, confirma tu contraseña antes de activar o quitar el inicio con Face ID o huella.
        </p>
        <div>
            <label for="password" class="block text-sm font-medium text-gray-700 mb-1">Contraseña</label>
            <input type="password" id="password" name="password" required autofocus autocomplete="current-password"
                   class="w-full">
            @error('password')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>
        <div class="flex justify-end">
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-semibold rounded-md hover:bg-blue-700">
                Continuar
            </button>
        </div>
    </form>
</div>
@endsection
