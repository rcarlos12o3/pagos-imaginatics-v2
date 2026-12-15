<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lo que quedó sin pagar cuando se canceló un servicio.
 *
 *  - Pérdida: periodos que el cliente usó y no pagó (se fue debiendo).
 *  - No renovado: periodo de un servicio adelantado que el cliente no pagó y ya no usará.
 */
class BajaServicio extends Model
{
    protected $table = 'bajas_servicio';

    public $timestamps = false;

    protected $fillable = [
        'servicio_contratado_id',
        'cliente_id',
        'fecha_baja',
        'modalidad_cobro',
        'moneda',
        'motivo',
        'periodos_perdida',
        'monto_perdida',
        'periodos_no_renovados',
        'monto_no_renovado',
        'debe_desde',
        'registrado_por',
    ];

    protected $casts = [
        'fecha_baja' => 'date',
        'debe_desde' => 'date',
        'monto_perdida' => 'decimal:2',
        'monto_no_renovado' => 'decimal:2',
        'periodos_perdida' => 'integer',
        'periodos_no_renovados' => 'integer',
        'creado_en' => 'datetime',
    ];

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(ServicioContratado::class, 'servicio_contratado_id');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }
}
