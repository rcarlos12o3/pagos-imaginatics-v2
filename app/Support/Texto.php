<?php

namespace App\Support;

/**
 * Reparación de textos dañados por codificación.
 *
 * Casos que se encontraron en los datos:
 *  - Entidades HTML guardadas como texto: "A &amp; J" → "A & J".
 *  - UTF-8 leído como CP850 (consola de Windows) y vuelto a guardar como UTF-8:
 *    "AN├ôNIMA" → "ANÓNIMA", "RIAL┬┤S" → "RIAL´S", "pr├│ximo" → "próximo".
 *  - Caracteres ya perdidos (�, U+FFFD): no se pueden recuperar; se detectan para
 *    corregirlos a mano.
 */
class Texto
{
    /** Carácter de reemplazo: la letra original se perdió. */
    public const PERDIDO = "\u{FFFD}";

    /**
     * Devuelve el texto reparado (o el mismo texto si no hay nada que reparar).
     */
    public static function reparar(?string $texto): ?string
    {
        if ($texto === null || $texto === '') {
            return $texto;
        }

        $resultado = self::revertirCp850($texto);

        // Entidades HTML (&amp;, &#39;, &ntilde;, ...). Se repite por si vinieron doblemente escapadas.
        for ($i = 0; $i < 2 && preg_match('/&(#\d+|#x[0-9a-f]+|[a-z]+);/i', $resultado); $i++) {
            $resultado = html_entity_decode($resultado, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $resultado;
    }

    /**
     * Si el texto es UTF-8 que fue interpretado como CP850, devuelve el original.
     *
     * Es seguro con texto correcto: "PERÚ" o "José" no se pueden representar en CP850
     * o no forman UTF-8 válido al revertirlos, así que se dejan como están.
     */
    public static function revertirCp850(string $texto): string
    {
        // Solo texto con caracteres no ASCII puede estar dañado
        if (!preg_match('/[^\x00-\x7F]/', $texto)) {
            return $texto;
        }

        $bytes = @iconv('UTF-8', 'CP850', $texto);

        if ($bytes === false || $bytes === $texto || !mb_check_encoding($bytes, 'UTF-8')) {
            return $texto;
        }

        // Debe haber producido al menos un carácter multibyte; si no, no era este daño
        return preg_match('/[^\x00-\x7F]/', $bytes) ? $bytes : $texto;
    }

    public static function tieneCaracteresPerdidos(?string $texto): bool
    {
        return $texto !== null && str_contains(self::reparar($texto), self::PERDIDO);
    }
}
