<?php

namespace App\Fiscal;

/**
 * Chave de acesso de 44 dígitos (a mesma do código de barras do DANFE).
 * O último dígito é um verificador módulo 11 com pesos de 2 a 9.
 */
class ChaveAcesso
{
    public static function digitoVerificador(string $chave43): int
    {
        $soma = 0;
        $peso = 2;

        for ($i = strlen($chave43) - 1; $i >= 0; $i--) {
            $soma += (int) $chave43[$i] * $peso;
            $peso = $peso === 9 ? 2 : $peso + 1;
        }

        $resto = $soma % 11;

        return $resto < 2 ? 0 : 11 - $resto;
    }

    public static function valida(?string $chave): bool
    {
        $chave = preg_replace('/\D/', '', (string) $chave);

        return strlen($chave) === 44
            && self::digitoVerificador(substr($chave, 0, 43)) === (int) $chave[43];
    }

    /**
     * Partes da chave: UF, ano/mês, CNPJ do emitente, modelo, série e número.
     *
     * @return array{uf: string, aamm: string, cnpj: string, modelo: string, serie: string, numero: string}
     */
    public static function partes(string $chave): array
    {
        return [
            'uf' => substr($chave, 0, 2),
            'aamm' => substr($chave, 2, 4),
            'cnpj' => substr($chave, 6, 14),
            'modelo' => substr($chave, 20, 2),
            'serie' => substr($chave, 22, 3),
            'numero' => substr($chave, 25, 9),
        ];
    }
}
