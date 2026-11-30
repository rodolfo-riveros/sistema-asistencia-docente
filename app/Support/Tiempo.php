<?php

namespace App\Support;

class Tiempo
{
    /**
     * Minutos en texto legible: 45 → "45 min", 60 → "1 h", 65 → "1 h 05 min", 150 → "2 h 30 min".
     * Pensado para el cálculo de pagos: a partir de 60 minutos se expresa en horas.
     */
    public static function formato(int|float|null $minutos, string $cero = '0 min'): string
    {
        $minutos = (int) round($minutos ?? 0);

        if ($minutos <= 0) {
            return $cero;
        }

        if ($minutos < 60) {
            return $minutos.' min';
        }

        $horas = intdiv($minutos, 60);
        $resto = $minutos % 60;

        return $resto === 0 ? "{$horas} h" : sprintf('%d h %02d min', $horas, $resto);
    }

    /** Horas decimales (para multiplicar por la tarifa): 65 min → 1.08 */
    public static function horasDecimales(int|float|null $minutos): float
    {
        return round(((int) $minutos) / 60, 2);
    }
}
