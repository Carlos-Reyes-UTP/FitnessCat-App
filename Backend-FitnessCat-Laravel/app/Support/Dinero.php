<?php

namespace App\Support;

final class Dinero
{
    /**
     * Convierte céntimos (entero) a texto monetario. Ej.: 1250 → "S/ 12.50".
     */
    public static function formato(int|string|null $centimos, ?string $moneda = null): string
    {
        $moneda ??= config('fitnesscat.moneda', 'PEN');
        $simbolo = match (strtoupper($moneda)) {
            'PEN' => 'S/',
            'USD' => 'US$',
            'EUR' => '€',
            default => strtoupper($moneda),
        };

        return $simbolo.' '.number_format(((int) $centimos) / 100, 2, '.', ',');
    }
}
