<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Último estado informado a una app aliada para un RUC (cliente).
 * La versión solo sube: las apps la usan para descartar avisos viejos.
 */
class CuentaAliada extends Model
{
    const CREATED_AT = null;
    const UPDATED_AT = 'actualizado_en';

    protected $table = 'cuentas_aliadas';

    protected $guarded = [];

    protected $casts = [
        'datos' => 'array',
        'version' => 'integer',
    ];

    public function app(): BelongsTo
    {
        return $this->belongsTo(AppAliada::class, 'app_aliada_id');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }
}
