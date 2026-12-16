<?php

namespace App\Models;

use App\Support\Texto;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cliente extends Model
{
    use Auditable;

    public const ENTIDAD_BITACORA = 'cliente';

    protected $table = 'clientes';

    const CREATED_AT = 'fecha_creacion';
    const UPDATED_AT = 'fecha_actualizacion';

    protected $fillable = [
        'ruc',
        'tipo_documento',
        'razon_social',
        'nombre_comercial',
        'monto',
        'fecha_vencimiento',
        'whatsapp',
        'email',
        'contacto_nombre',
        'contacto_cargo',
        'tipo_servicio',
        'direccion',
        'estado_sunat',
        'activo',
    ];

    protected $casts = [
        'fecha_vencimiento' => 'date',
        'monto' => 'decimal:2',
        'activo' => 'boolean',
        'fecha_creacion' => 'datetime',
        'fecha_actualizacion' => 'datetime',
    ];

    /** Textos que se reparan al guardar (CSV de Excel/Windows, entidades HTML) */
    private const TEXTOS_REPARABLES = ['razon_social', 'nombre_comercial', 'direccion', 'contacto_nombre', 'contacto_cargo'];

    protected static function booted(): void
    {
        static::saving(function (Cliente $cliente) {
            foreach (self::TEXTOS_REPARABLES as $campo) {
                if ($cliente->isDirty($campo)) {
                    $cliente->{$campo} = Texto::reparar($cliente->{$campo});
                }
            }
        });
    }

    public function serviciosContratados(): HasMany
    {
        return $this->hasMany(ServicioContratado::class, 'cliente_id');
    }

    public function historialPagos(): HasMany
    {
        return $this->hasMany(HistorialPago::class, 'cliente_id');
    }

    public function enviosWhatsapp(): HasMany
    {
        return $this->hasMany(EnvioWhatsapp::class, 'cliente_id');
    }

    public function scopeActivos($query)
    {
        return $query->where('activo', true);
    }

    public function scopePorVencer($query, $dias = 30)
    {
        return $query->where('activo', true)
            ->whereNotNull('fecha_vencimiento')
            ->whereBetween('fecha_vencimiento', [now(), now()->addDays($dias)]);
    }

    /**
     * Accessor para limpiar razon_social de HTML entities y caracteres mal codificados
     */
    public function getRazonSocialAttribute($value): string
    {
        return clean_text($value);
    }

    /**
     * Accessor para limpiar contacto_nombre
     */
    public function getContactoNombreAttribute($value): ?string
    {
        return clean_text($value);
    }

    public function descripcionBitacora(): string
    {
        return "{$this->razon_social} (RUC {$this->ruc})";
    }
}
