<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Ajustes del sistema guardados como clave → valor (tabla configuracion).
 * Se leen en cada uso: un cambio vale de inmediato, sin desplegar.
 */
class Configuracion extends Model
{
    protected $table = 'configuracion';

    /** Tabla heredada: sin created_at/updated_at (MySQL actualiza fecha_actualizacion solo) */
    public $timestamps = false;

    protected $fillable = ['clave', 'valor', 'descripcion'];

    /** Claves que se editan en la pantalla de Configuración */
    public const WHATSAPP_URL = 'api_url_whatsapp';
    public const WHATSAPP_INSTANCIA = 'instancia_whatsapp';
    public const WHATSAPP_TOKEN = 'token_whatsapp';
    public const RUC_TOKEN = 'token_ruc';
    public const CONTACTO_ALIADOS = 'contacto_whatsapp_aliados';

    /** Claves secretas: nunca se muestran completas ni se guardan en la bitácora */
    public const SECRETAS = [self::WHATSAPP_TOKEN, self::RUC_TOKEN];

    public const DESCRIPCIONES = [
        self::WHATSAPP_URL => 'URL de la API de Evolution (WhatsApp)',
        self::WHATSAPP_INSTANCIA => 'Nombre de la instancia de WhatsApp en Evolution API',
        self::WHATSAPP_TOKEN => 'API Key de Evolution API',
        self::RUC_TOKEN => 'Token para API de consulta RUC',
        self::CONTACTO_ALIADOS => 'WhatsApp de contacto que las apps aliadas muestran al cliente',
    ];

    public static function valor(string $clave): ?string
    {
        return static::where('clave', $clave)->value('valor');
    }

    /** Guarda el valor; devuelve true si cambió */
    public static function guardar(string $clave, ?string $valor): bool
    {
        $registro = static::firstOrNew(['clave' => $clave]);

        if ($registro->exists && $registro->valor === $valor) {
            return false;
        }

        $registro->valor = $valor;
        $registro->descripcion ??= self::DESCRIPCIONES[$clave] ?? null;
        $registro->save();

        return true;
    }

    /** "••••9e7a": solo los últimos 4 caracteres de un secreto */
    public static function enmascarar(?string $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return '••••' . mb_substr($valor, -4);
    }
}
