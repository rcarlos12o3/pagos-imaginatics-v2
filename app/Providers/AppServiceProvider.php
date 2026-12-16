<?php

namespace App\Providers;

use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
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

        // API de apps aliadas: 60 consultas por minuto por app
        RateLimiter::for('aliados', function (Request $request) {
            $app = $request->attributes->get('app_aliada');

            return Limit::perMinute(60)
                ->by('aliado:' . ($app?->id ?? $request->ip()))
                ->response(fn ($request, array $headers) => response()->json([
                    'error' => 'demasiadas_consultas',
                    'mensaje' => 'Se pasó el límite de 60 consultas por minuto. Espera y vuelve a intentar.',
                ], 429, $headers, JSON_UNESCAPED_UNICODE));
        });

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
