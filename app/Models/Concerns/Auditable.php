<?php

namespace App\Models\Concerns;

use App\Support\Bitacora;
use BackedEnum;
use DateTimeInterface;

/**
 * Registra en la bitácora cada alta, cambio y baja del modelo, con el valor anterior y el nuevo.
 *
 * El modelo define:
 *  - ENTIDAD_BITACORA: 'cliente', 'servicio', ...
 *  - descripcionBitacora(): texto legible del registro ("Hosting de ACME S.A.C.")
 *  - opcional $noAuditar: campos que no se registran
 */
trait Auditable
{
    /** Campos que nunca se registran */
    private static array $camposIgnorados = [
        'fecha_creacion', 'fecha_actualizacion', 'created_at', 'updated_at',
        'idempotency_key', 'password', 'remember_token',
    ];

    public static function bootAuditable(): void
    {
        static::created(function ($modelo) {
            $cambios = [];
            foreach ($modelo->camposAuditables($modelo->getAttributes()) as $campo) {
                $valor = $modelo->valorBitacora($modelo->getAttribute($campo));
                if ($valor !== null && $valor !== '') {
                    $cambios[$campo] = [null, $valor];
                }
            }
            Bitacora::registrar($modelo, static::ENTIDAD_BITACORA, 'creado', $cambios, $modelo->descripcionBitacora());
        });

        static::updated(function ($modelo) {
            $cambios = [];
            foreach ($modelo->camposAuditables($modelo->getChanges()) as $campo) {
                $antes = $modelo->valorBitacora($modelo->getOriginal($campo));
                $despues = $modelo->valorBitacora($modelo->getAttribute($campo));
                if ($antes !== $despues) {
                    $cambios[$campo] = [$antes, $despues];
                }
            }

            if (!$cambios) {
                return;
            }

            $accion = method_exists($modelo, 'accionBitacora') ? $modelo->accionBitacora($cambios) : 'modificado';
            Bitacora::registrar($modelo, static::ENTIDAD_BITACORA, $accion, $cambios, $modelo->descripcionBitacora());
        });

        static::deleted(function ($modelo) {
            $cambios = [];
            foreach ($modelo->camposAuditables($modelo->getOriginal()) as $campo) {
                $valor = $modelo->valorBitacora($modelo->getOriginal($campo));
                if ($valor !== null && $valor !== '') {
                    $cambios[$campo] = [$valor, null];
                }
            }
            Bitacora::registrar($modelo, static::ENTIDAD_BITACORA, 'eliminado', $cambios, $modelo->descripcionBitacora());
        });
    }

    /** @return string[] */
    protected function camposAuditables(array $atributos): array
    {
        $excluir = array_merge(self::$camposIgnorados, [$this->getKeyName()], $this->noAuditar ?? []);
        return array_values(array_diff(array_keys($atributos), $excluir));
    }

    /** Valor guardable y comparable en la bitácora */
    protected function valorBitacora(mixed $valor): mixed
    {
        return match (true) {
            $valor instanceof DateTimeInterface => $valor->format('H:i:s') === '00:00:00' ? $valor->format('Y-m-d') : $valor->format('Y-m-d H:i:s'),
            $valor instanceof BackedEnum => $valor->value,
            is_array($valor) => $valor,
            is_bool($valor) => $valor,
            $valor === null => null,
            default => (string) $valor,
        };
    }
}
