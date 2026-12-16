<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Registro de cuándo y cómo cambió cada cliente, servicio, pago o plan del catálogo.
 * Se escribe solo a través de App\Support\Bitacora; nunca se edita.
 */
class Bitacora extends Model
{
    protected $table = 'bitacora';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'fecha' => 'datetime',
        'cambios' => 'array',
    ];

    public const ACCIONES = [
        'creado' => 'Creado',
        'modificado' => 'Modificado',
        'eliminado' => 'Eliminado',
        'anulado' => 'Anulado',
    ];

    public const ENTIDADES = [
        'cliente' => 'Cliente',
        'servicio' => 'Servicio',
        'pago' => 'Pago',
        'catalogo' => 'Plan del catálogo',
        'usuario' => 'Perfil',
        'configuracion' => 'Configuración',
        'app_aliada' => 'App aliada',
    ];

    /** URL del registro afectado, si todavía existe una pantalla para verlo */
    public function urlEntidad(): ?string
    {
        if ($this->accion === 'eliminado') {
            return null;
        }

        return match ($this->entidad) {
            'cliente' => route('clientes.edit', $this->entidad_id),
            'servicio' => route('servicios.show', $this->entidad_id),
            'usuario' => route('perfil.index'),
            'configuracion' => route('configuracion.index'),
            'app_aliada' => route('aliados.index'),
            default => null,
        };
    }
}
