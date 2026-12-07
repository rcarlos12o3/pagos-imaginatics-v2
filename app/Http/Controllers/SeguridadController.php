<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * Inicio de sesión con Face ID / huella (passkeys) y confirmación de contraseña.
 *
 * El registro y borrado de passkeys los hace el paquete laravel/passkeys
 * (rutas /user/passkeys), protegidos por la confirmación de contraseña.
 */
class SeguridadController extends Controller
{
    public function index(Request $request): View
    {
        $passkeys = $request->user()->passkeys()->latest()->get();

        return view('seguridad.index', compact('passkeys'));
    }

    /** Pantalla "confirme su contraseña" (middleware password.confirm) */
    public function confirmar(): View
    {
        return view('seguridad.confirmar');
    }

    public function confirmarClave(Request $request): RedirectResponse
    {
        $request->validate(['password' => 'required|string']);

        if (!Hash::check($request->password, $request->user()->password_hash)) {
            return back()->withErrors(['password' => 'Contraseña incorrecta']);
        }

        $request->session()->passwordConfirmed();

        return redirect()->intended(route('seguridad.index'));
    }
}
