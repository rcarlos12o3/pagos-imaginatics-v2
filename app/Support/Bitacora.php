<?php

namespace App\Support;

use App\Models\Bitacora as Registro;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Escribe la bitácora: cuándo, cómo (pantalla o comando y contexto) y qué cambió.
 */
class Bitacora
{
    /** @var string[] Contextos anidados, p. ej. ["Por el pago #120"] */
    private static array $contextos = [];

    /** Pantallas por nombre de ruta: "cómo" se hizo el cambio en lenguaje del usuario */
    private const PANTALLAS = [
        'clientes.store' => 'Nuevo cliente',
        'clientes.update' => 'Editar cliente',
        'clientes.destroy' => 'Eliminar cliente',
        'clientes.procesar' => 'Carga masiva de clientes',
        'servicios.store' => 'Contratar servicio',
        'servicios.update' => 'Editar servicio',
        'servicios.suspender' => 'Suspender servicio',
        'servicios.reactivar' => 'Reactivar servicio',
        'servicios.destroy' => 'Eliminar servicio',
        'servicios.migrar-plan' => 'Migrar plan',
        'servicios.prorroga' => 'Dar prórroga',
        'pagos.store' => 'Registrar pago',
        'pagos.update' => 'Editar pago',
        'pagos.anular' => 'Anular pago',
        'perfil.update' => 'Mi perfil',
        'perfil.clave' => 'Cambiar contraseña',
        'configuracion.update' => 'Configuración',
        'aliados.store' => 'Nueva app aliada',
        'aliados.update' => 'Editar app aliada',
        'aliados.regenerar' => 'Regenerar credenciales de app aliada',
    ];

    /**
     * Ejecuta $callback marcando todos los cambios que haga con un contexto
     * (p. ej. los vencimientos que adelanta un pago).
     */
    public static function conContexto(string $contexto, callable $callback): mixed
    {
        self::$contextos[] = $contexto;

        try {
            return $callback();
        } finally {
            array_pop(self::$contextos);
        }
    }

    public static function registrar(Model $modelo, string $entidad, string $accion, array $cambios, string $descripcion): void
    {
        try {
            Registro::create([
                'fecha' => now(),
                'accion' => $accion,
                'entidad' => $entidad,
                'entidad_id' => $modelo->getKey(),
                'descripcion' => mb_substr($descripcion, 0, 255),
                'cambios' => $cambios ?: null,
                'origen' => mb_substr(self::origen(), 0, 255),
                'contexto' => self::$contextos ? mb_substr(implode(' › ', self::$contextos), 0, 255) : null,
                'usuario' => Auth::user()?->nombre ?? Auth::user()?->name,
                'ip' => app()->runningInConsole() ? null : request()->ip(),
            ]);
        } catch (Throwable $e) {
            // La bitácora nunca debe impedir la operación del usuario
            Log::error('No se pudo escribir la bitácora', ['entidad' => $entidad, 'id' => $modelo->getKey(), 'error' => $e->getMessage()]);
        }
    }

    private static function origen(): string
    {
        if (app()->runningInConsole() && !app()->runningUnitTests()) {
            $argv = array_slice($_SERVER['argv'] ?? [], 1);
            return 'Comando: php artisan ' . implode(' ', $argv);
        }

        $request = request();
        $ruta = $request->route()?->getName();

        if ($ruta && isset(self::PANTALLAS[$ruta])) {
            return self::PANTALLAS[$ruta];
        }

        if (str_starts_with($request->path(), 'livewire')) {
            return 'Pantalla interactiva';
        }

        return $ruta ? "Ruta {$ruta}" : $request->method() . ' /' . ltrim($request->path(), '/');
    }
}
