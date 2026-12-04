<?php

namespace App\Support;

/**
 * Códigos de barras (GTIN/EAN).
 *
 * Peças sem código do fabricante recebem um EAN-13 interno começando com "2",
 * faixa que o padrão GS1 reserva para uso interno da loja (não circula fora dela).
 */
class CodigoBarras
{
    public static function limpar(?string $codigo): string
    {
        return preg_replace('/\D/', '', (string) $codigo);
    }

    /**
     * Dígito verificador GTIN (serve para EAN-8, UPC-12, EAN-13 e GTIN-14).
     */
    public static function digitoVerificador(string $semDigito): int
    {
        $soma = 0;
        $reverso = strrev($semDigito);

        for ($i = 0; $i < strlen($reverso); $i++) {
            $soma += (int) $reverso[$i] * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - ($soma % 10)) % 10;
    }

    public static function gtinValido(?string $codigo): bool
    {
        $codigo = self::limpar($codigo);

        if (! in_array(strlen($codigo), [8, 12, 13, 14], true)) {
            return false;
        }

        return self::digitoVerificador(substr($codigo, 0, -1)) === (int) substr($codigo, -1);
    }

    /**
     * EAN-13 interno a partir do id da variação: "2" + id com 11 dígitos + verificador.
     * O id é único no sistema todo, então o código também é.
     */
    public static function interno(int $id): string
    {
        $base = '2'.str_pad((string) $id, 11, '0', STR_PAD_LEFT);

        return $base.self::digitoVerificador($base);
    }
}
