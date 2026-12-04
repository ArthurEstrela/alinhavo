<?php

namespace App\Support;

class Dinheiro
{
    /**
     * Aceita "1.234,56", "1234,56", "1234.56" ou número e devolve "1234.56".
     * Devolve o valor original quando não dá para entender (a validação recusa).
     */
    public static function normalizar(mixed $valor): mixed
    {
        if (is_int($valor) || is_float($valor)) {
            return number_format((float) $valor, 2, '.', '');
        }

        if (! is_string($valor) || trim($valor) === '') {
            return $valor;
        }

        $texto = str_replace(['R$', ' '], '', trim($valor));

        if (str_contains($texto, ',')) {
            $texto = str_replace('.', '', $texto);
            $texto = str_replace(',', '.', $texto);
        }

        return is_numeric($texto) ? number_format((float) $texto, 2, '.', '') : $valor;
    }

    /**
     * Preço sugerido = custo × (1 + margem/100), arredondado para terminar em ,90.
     * Ex.: custo 24,90 com margem 100% → 49,80 → sugere 49,90.
     */
    public static function precoSugerido(float $custo, float $margem): float
    {
        if ($custo <= 0) {
            return 0.0;
        }

        $preco = $custo * (1 + $margem / 100);
        $sugerido = ceil($preco) - 0.10;

        return round($sugerido < $preco ? $sugerido + 1 : $sugerido, 2);
    }
}
