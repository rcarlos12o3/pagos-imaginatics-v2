<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Aviso (webhook) para una app aliada: se reintenta hasta entregarse o agotar los intentos */
class EventoAliado extends Model
{
    public const PENDIENTE = 'pendiente';
    public const ENTREGADO = 'entregado';
    public const FALLIDO = 'fallido';

    const CREATED_AT = 'creado_en';
    const UPDATED_AT = null;

    protected $table = 'eventos_aliados';

    protected $guarded = [];

    protected $casts = [
        'datos' => 'array',
        'intentos' => 'integer',
        'proximo_intento_en' => 'datetime',
        'entregado_en' => 'datetime',
        'creado_en' => 'datetime',
    ];

    public function app(): BelongsTo
    {
        return $this->belongsTo(AppAliada::class, 'app_aliada_id');
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(CuentaAliada::class, 'cuenta_aliada_id');
    }
}
