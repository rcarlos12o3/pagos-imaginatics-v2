<?php

namespace App\Providers;

use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // En producción todos los enlaces, redirecciones y assets se generan con https
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Passkeys (Face ID / huella): el usuario es App\Models\Usuario
        Passkeys::useUserModel(Usuario::class);

        // Mismas reglas que el login con contraseña: activo y no bloqueado
        Passkeys::authorizeLoginUsing(function (Request $request, PasskeyUser $usuario, Passkey $passkey): bool {
            if (!$usuario instanceof Usuario || !$usuario->puedeIniciarSesion()) {
                throw ValidationException::withMessages([
                    'credential' => ['Este usuario está desactivado o bloqueado temporalmente.'],
                ]);
            }

            $usuario->limpiarIntentosFallidos(); // también registra el último acceso

            return true;
        });
    }
}
