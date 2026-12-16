<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Services\Aliados\SincronizadorCuentas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ServicioContratado extends Model
{
    use Auditable;

    public const ENTIDAD_BITACORA = 'servicio';

    /** Paga al final del periodo, por el servicio ya usado (todos los servicios anteriores) */
    public const MODALIDAD_VENCIDO = 'vencido';

    /** Paga al inicio del periodo, por el servicio que va a usar */
    public const MODALIDAD_ADELANTADO = 'adelantado';

    public const MODALIDADES = [
        self::MODALIDAD_VENCIDO => 'Al vencer',
        self::MODALIDAD_ADELANTADO => 'Adelantado',
    ];

    protected $table = 'servicios_contratados';

    public $timestamps = false;

    protected $attributes = [
        'modalidad_cobro' => self::MODALIDAD_VENCIDO,
    ];

    protected static function booted(): void
    {
        // Cada cambio (pago, edición, suspensión, baja, cambio de app) se informa a la app aliada
        // que lo controla, y a la anterior si se cambió de app.
        $informar = function (ServicioContratado $servicio) {
            foreach (array_unique(array_filter([$servicio->getOriginal('app_aliada_id'), $servicio->app_aliada_id])) as $appId) {
                foreach (array_unique(array_filter([$servicio->getOriginal('cliente_id'), $servicio->cliente_id])) as $clienteId) {
                    SincronizadorCuentas::programar((int) $appId, (int) $clienteId);
                }
            }
        };

        static::saved($informar);
        static::deleted($informar);
    }

    protected $fillable = [
        'cliente_id',
        'servicio_id',
        'precio',
        'monto_abonado',
        'moneda',
        'periodo_facturacion',
        'modalidad_cobro',
        'app_aliada_id',
        'prorroga_hasta',
        'prorroga_vencimiento',
        'prorroga_pago_id',
        'fecha_inicio',
        'fecha_vencimiento',
        'fecha_ultima_factura',
        'fecha_proximo_pago',
        'estado',
        'motivo_suspension',
        'auto_renovacion',
        'configuracion',
        'notas',
        'usuario_creacion',
    ];

    protected $casts = [
        'precio' => 'decimal:2',
        'monto_abonado' => 'decimal:2',
        'fecha_inicio' => 'date',
        'fecha_vencimiento' => 'date',
        'fecha_ultima_factura' => 'date',
        'fecha_proximo_pago' => 'date',
        'prorroga_hasta' => 'date',
        'prorroga_vencimiento' => 'date',
        'auto_renovacion' => 'boolean',
        'configuracion' => 'array',
        'fecha_creacion' => 'datetime',
        'fecha_actualizacion' => 'datetime',
    ];

    /**
     * Cliente que contrató el servicio
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /**
     * Servicio del catálogo
     */
    public function catalogoServicio(): BelongsTo
    {
        return $this->belongsTo(CatalogoServicio::class, 'servicio_id');
    }

    /**
     * Envíos de WhatsApp relacionados a este servicio
     */
    public function envios(): HasMany
    {
        return $this->hasMany(EnvioWhatsapp::class, 'servicio_contratado_id');
    }

    /**
     * App aliada que corta este servicio (null: no se corta en ninguna app)
     */
    public function appAliada(): BelongsTo
    {
        return $this->belongsTo(AppAliada::class, 'app_aliada_id');
    }

    /**
     * Baja registrada al cancelar el servicio
     */
    public function baja(): HasOne
    {
        return $this->hasOne(BajaServicio::class, 'servicio_contratado_id');
    }

    public function esAdelantado(): bool
    {
        return $this->modalidad_cobro === self::MODALIDAD_ADELANTADO;
    }

    /**
     * Adelantado que aún no paga su primer periodo: el cobro vence el día que empieza
     */
    public function esperaPrimerPago(): bool
    {
        return $this->esAdelantado()
            && $this->fecha_inicio
            && $this->fecha_vencimiento
            && $this->fecha_inicio->format('Y-m-d') === $this->fecha_vencimiento->format('Y-m-d');
    }

    public function getModalidadNombreAttribute(): string
    {
        return self::MODALIDADES[$this->modalidad_cobro] ?? self::MODALIDADES[self::MODALIDAD_VENCIDO];
    }

    /**
     * Scope para servicios activos
     */
    public function scopeActivo($query)
    {
        return $query->where('estado', 'activo');
    }

    /**
     * Scope por periodo de facturación
     */
    public function scopePeriodo($query, $periodo)
    {
        return $query->where('periodo_facturacion', $periodo);
    }

    /**
     * Scope por estado
     */
    public function scopeEstado($query, $estado)
    {
        return $query->where('estado', $estado);
    }

    /**
     * Scope por cliente
     */
    public function scopeCliente($query, $clienteId)
    {
        return $query->where('cliente_id', $clienteId);
    }

    public function descripcionBitacora(): string
    {
        $plan = CatalogoServicio::whereKey($this->servicio_id)->value('nombre') ?? 'Servicio';
        $cliente = Cliente::whereKey($this->cliente_id)->value('razon_social') ?? "cliente #{$this->cliente_id}";

        return "{$plan} de {$cliente}";
    }
}
