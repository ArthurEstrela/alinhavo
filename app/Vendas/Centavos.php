<?php

namespace App\Vendas;

/**
 * Contas de dinheiro em centavos inteiros (sem erro de arredondamento de float).
 */
final class Centavos
{
    public static function de(mixed $valor): int
    {
        return (int) round(((float) $valor) * 100);
    }

    public static function reais(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
    }

    public static function formatar(int $centavos): string
    {
        return 'R$ '.number_format($centavos / 100, 2, ',', '.');
    }
}
