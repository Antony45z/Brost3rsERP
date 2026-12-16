<?php

namespace App\Domain;

/** Cantidades de inventario e importes SQL representados como enteros escalados. */
final class Decimal
{
    public static function entero(int|float|string $valor, int $escala): int
    {
        $texto = is_float($valor) ? number_format($valor, $escala, '.', '') : (string) $valor;
        [$entero, $fraccion] = array_pad(explode('.', ltrim($texto, '-'), 2), 2, '');
        $resultado = (int) $entero * (10 ** $escala) + (int) str_pad(substr($fraccion, 0, $escala), $escala, '0');

        return str_starts_with($texto, '-') ? -$resultado : $resultado;
    }

    public static function sql(int $valor, int $escala): string
    {
        $factor = 10 ** $escala;
        $numero = abs($valor);

        return ($valor < 0 ? '-' : '').intdiv($numero, $factor).'.'.str_pad((string) ($numero % $factor), $escala, '0', STR_PAD_LEFT);
    }
}
