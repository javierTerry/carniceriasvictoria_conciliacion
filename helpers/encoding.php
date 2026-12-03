<?php
/**
 * helpers/encoding.php
 * Helper versionado en Git para normalización de codificación desde BDs POS heredadas.
 */

if (!function_exists('normalizarTextoPOS')) {
    /**
     * Normaliza textos provenientes de BDs POS heredadas (latin1_swedish_ci),
     * reparando:
     * 1. Bytes latin1 / Windows-1252 puros (ej. 0xD1 -> "Ñ").
     * 2. Doble codificación UTF-8 en columnas latin1 (ej. "CAÃ‘AS" -> "CAÑAS").
     * 3. Carácter de reemplazo corrupto desde origen POS ("CAï¿½AS" o "CA\u{FFFD}AS" -> "CAÑAS").
     */
    function normalizarTextoPOS(?string $texto): string
    {
        if ($texto === null || $texto === '') {
            return '';
        }

        // 1. Si contiene bytes fuera de UTF-8 válido (latin1/Windows-1252 puro), convertir a UTF-8
        if (!mb_check_encoding($texto, 'UTF-8')) {
            $convertido = @mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
            if ($convertido !== false) {
                $texto = $convertido;
            }
        }

        // 2. Reparar mojibake clásico de UTF-8 almacenado en columnas latin1/Windows-1252 (ej. "Ã‘", "Ã¡", "Ã³")
        if (preg_match('/Ã[\x{0080}-\x{00BF}\x{2018}-\x{2022}\x{0152}\x{0153}\x{0160}\x{0161}\x{0178}\x{017D}\x{017E}\x{0192}\x{02C6}\x{02DC}\x{20AC}]|Â[\x{0080}-\x{00BF}]/u', $texto)) {
            $reparado = @mb_convert_encoding($texto, 'Windows-1252', 'UTF-8');
            if ($reparado !== false && $reparado !== '' && mb_check_encoding($reparado, 'UTF-8')) {
                $texto = $reparado;
            }
        }

        // 3. Reparar secuencia de reemplazo corrupta desde origen POS ("ï¿½" o U+FFFD "" -> "Ñ" / "ñ")
        if (strpos($texto, 'ï¿½') !== false || strpos($texto, "\xEF\xBF\xBD") !== false) {
            $texto = preg_replace_callback(
                '/([a-zA-ZáéíóúÁÉÍÓÚ]?)(?:ï¿½|\x{FFFD})([a-zA-ZáéíóúÁÉÍÓÚ]?)/u',
                static function (array $m): string {
                    $antes = $m[1] ?? '';
                    $despues = $m[2] ?? '';
                    $esMinuscula = ($antes !== '' && preg_match('/^[a-záéíóú]$/u', $antes))
                        || ($despues !== '' && preg_match('/^[a-záéíóú]$/u', $despues));
                    return $antes . ($esMinuscula ? 'ñ' : 'Ñ') . $despues;
                },
                $texto
            ) ?? $texto;
        }

        return $texto;
    }
}
