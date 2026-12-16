<?php

namespace App\Http\Controllers;

use App\Support\Bitacora;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Datos del usuario (nombre y celular con el que entra) y cambio de contraseña.
 */
class PerfilController extends Controller
{
    public function index(Request $request): View
    {
        return view('perfil.index', [
            'usuario' => $request->user(),
            'dispositivos' => $request->user()->passkeys()->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $usuario = $request->user();

        $datos = $request->validate([
            'nombre' => 'required|string|max:100',
            'celular' => ['required', 'regex:/^[0-9]{9,15}$/', Rule::unique('usuarios', 'celular')->ignore($usuario->id)],
        ], [
            'celular.regex' => 'El celular debe tener solo números (de 9 a 15 dígitos).',
            'celular.unique' => 'Ese celular ya lo usa otro usuario.',
        ]);

        $cambioCelular = $datos['celular'] !== $usuario->celular;

        $usuario->fill(['nombre' => trim($datos['nombre']), 'celular' => $datos['celular']])->save();

        // La sesión guarda el celular como identificador: se actualiza para no cerrarla
        if ($cambioCelular) {
            Auth::login($usuario);
        }

        return redirect()->route('perfil.index')->with('success', $cambioCelular
            ? 'Perfil actualizado. Desde ahora entra con el celular ' . $usuario->celular . '.'
            : 'Perfil actualizado.');
    }

    public function clave(Request $request): RedirectResponse
    {
        $usuario = $request->user();

        $request->validate([
            'clave_actual' => 'required|string',
            'nueva_clave' => 'required|string|min:8|confirmed|different:clave_actual',
        ], [
            'nueva_clave.min' => 'La nueva contraseña debe tener al menos 8 caracteres.',
            'nueva_clave.confirmed' => 'La confirmación no coincide con la nueva contraseña.',
            'nueva_clave.different' => 'La nueva contraseña debe ser distinta de la actual.',
        ]);

        if (!Hash::check($request->clave_actual, $usuario->password_hash)) {
            return back()->withErrors(['clave_actual' => 'La contraseña actual no es correcta.']);
        }

        $usuario->password_hash = Hash::make($request->nueva_clave);
        $usuario->save();

        Bitacora::registrar($usuario, 'usuario', 'modificado', ['contraseña' => ['—', 'cambiada']], $usuario->descripcionBitacora());

        // Cierra las demás sesiones abiertas (otros dispositivos) y renueva la actual
        $request->session()->regenerate();
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $usuario->getAuthIdentifier())
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        return redirect()->route('perfil.index')->with('success', 'Contraseña actualizada. Las demás sesiones abiertas se cerraron.');
    }
}
