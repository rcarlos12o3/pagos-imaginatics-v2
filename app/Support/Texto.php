<?php

namespace App\Support;

/**
 * Reparación de textos dañados por codificación.
 *
 * Casos que se encontraron en los datos:
 *  - Entidades HTML guardadas como texto: "A &amp; J" → "A & J".
 *  - UTF-8 leído como Windows-1252 y vuelto a guardar: "MÃ¡ximo" → "Máximo".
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

        // Primero Windows-1252 (Ã¡, Ã©...) y después CP850 (├ô, ┬┤...); cada uno solo
        // se acepta si produce texto plausible, así que no se pisan entre sí.
        $resultado = self::revertir($texto, 'CP1252');
        $resultado = self::revertir($resultado, 'CP850');

        // Entidades HTML (&amp;, &#39;, &ntilde;, ...). Se repite por si vinieron doblemente escapadas.
        for ($i = 0; $i < 2 && preg_match('/&(#\d+|#x[0-9a-f]+|[a-z]+);/i', $resultado); $i++) {
            $resultado = html_entity_decode($resultado, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $resultado;
    }

    /**
     * Si el texto es UTF-8 que fue interpretado con la codificación $origen, devuelve el original.
     *
     * Es seguro con texto correcto: "PERÚ" o "José" no se pueden representar en la
     * codificación o no forman UTF-8 válido al revertirlos, así que se dejan como están.
     */
    public static function revertir(string $texto, string $origen): string
    {
        // Solo texto con caracteres no ASCII puede estar dañado
        if (!preg_match('/[^\x00-\x7F]/', $texto)) {
            return $texto;
        }

        // iconv avisa (E_NOTICE) si el texto no cabe en la codificación: eso significa "no está dañado"
        set_error_handler(static fn () => true);
        try {
            $bytes = iconv('UTF-8', $origen, $texto);
        } finally {
            restore_error_handler();
        }

        if ($bytes === false || $bytes === $texto || !mb_check_encoding($bytes, 'UTF-8')) {
            return $texto;
        }

        // Debe haber producido caracteres multibyte, y todos plausibles en estos datos
        return preg_match('/[^\x00-\x7F]/', $bytes) && self::esPlausible($bytes) ? $bytes : $texto;
    }

    /**
     * Caracteres esperables en nombres y mensajes: letras latinas con tilde, puntuación,
     * símbolos y emojis. Un resultado con otros (p. ej. "ǭ") indica que la reversión era incorrecta.
     */
    private static function esPlausible(string $texto): bool
    {
        return !preg_match('/[^\x{0000}-\x{00FF}\x{2000}-\x{2BFF}\x{FE0F}\x{FFFD}\x{1F000}-\x{1FAFF}]/u', $texto);
    }

    public static function tieneCaracteresPerdidos(?string $texto): bool
    {
        return $texto !== null && str_contains(self::reparar($texto), self::PERDIDO);
    }
}
