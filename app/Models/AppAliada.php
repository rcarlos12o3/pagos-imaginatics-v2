<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Sistema externo (p. ej. Papeat) que bloquea o habilita el uso según lo que diga este sistema.
 * Consulta el estado con su llave de API y recibe avisos firmados en su URL.
 */
class AppAliada extends Model
{
    use Auditable;

    public const ENTIDAD_BITACORA = 'app_aliada';

    const CREATED_AT = 'creado_en';
    const UPDATED_AT = 'actualizado_en';

    protected $table = 'apps_aliadas';

    protected $fillable = ['nombre', 'webhook_url', 'activo'];

    /** La llave solo existe como hash; el secreto se guarda cifrado */
    protected array $noAuditar = ['token_hash', 'token_final', 'webhook_secreto'];

    protected $hidden = ['token_hash', 'webhook_secreto'];

    protected $casts = [
        'activo' => 'boolean',
        'webhook_secreto' => 'encrypted',
    ];

    public function servicios(): HasMany
    {
        return $this->hasMany(ServicioContratado::class, 'app_aliada_id');
    }

    public function cuentas(): HasMany
    {
        return $this->hasMany(CuentaAliada::class, 'app_aliada_id');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(EventoAliado::class, 'app_aliada_id');
    }

    /** Genera una llave de API nueva (invalida la anterior) y la devuelve para mostrarla una vez */
    public function generarLlave(): string
    {
        $llave = 'imag_' . Str::random(40);
        $this->token_hash = self::hashLlave($llave);
        $this->token_final = substr($llave, -4);

        return $llave;
    }

    /** Genera un secreto de webhook nuevo y lo devuelve para mostrarlo una vez */
    public function generarSecreto(): string
    {
        return $this->webhook_secreto = 'whsec_' . Str::random(40);
    }

    public static function hashLlave(string $llave): string
    {
        return hash('sha256', $llave);
    }

    public static function porLlave(?string $llave): ?self
    {
        if (!$llave) {
            return null;
        }

        return static::where('token_hash', self::hashLlave($llave))->where('activo', true)->first();
    }

    public function descripcionBitacora(): string
    {
        return "App aliada {$this->nombre}";
    }
}
