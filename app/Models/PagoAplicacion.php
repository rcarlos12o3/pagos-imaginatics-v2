<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PagoAplicacion extends Model
{
    protected $table = 'pago_aplicaciones';

    public $timestamps = false;

    protected $fillable = [
        'pago_id',
        'servicio_contratado_id',
        'monto',
        'monto_abonado_anterior',
        'monto_abonado_nuevo',
        'fecha_vencimiento_anterior',
        'fecha_vencimiento_nueva',
        'fecha_ultima_factura_anterior',
        'periodos_renovados',
        'reconstruida',
    ];

    protected $casts = [
        'monto' => 'decimal:2',
        'monto_abonado_anterior' => 'decimal:2',
        'monto_abonado_nuevo' => 'decimal:2',
        'fecha_vencimiento_anterior' => 'date',
        'fecha_vencimiento_nueva' => 'date',
        'fecha_ultima_factura_anterior' => 'date',
        'creado_en' => 'datetime',
        'reconstruida' => 'boolean',
    ];

    public function pago(): BelongsTo
    {
        return $this->belongsTo(HistorialPago::class, 'pago_id');
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(ServicioContratado::class, 'servicio_contratado_id');
    }
}
