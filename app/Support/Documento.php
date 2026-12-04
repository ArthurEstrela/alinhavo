<?php

namespace App\Support;

/**
 * CPF e CNPJ: limpeza, validação dos dígitos verificadores e formatação.
 *
 * O CNPJ aceita o formato alfanumérico que a Receita passa a emitir:
 * as 12 primeiras posições podem ter letras (A–Z) e os 2 dígitos verificadores
 * continuam numéricos. O cálculo usa o valor ASCII − 48 de cada caractere,
 * o que dá o mesmo resultado do cálculo tradicional para CNPJs só com números.
 */
class Documento
{
    public static function limparCpf(?string $cpf): string
    {
        return preg_replace('/\D/', '', (string) $cpf);
    }

    public static function limparCnpj(?string $cnpj): string
    {
        return preg_replace('/[^0-9A-Z]/', '', strtoupper((string) $cnpj));
    }

    public static function cpfValido(?string $cpf): bool
    {
        $cpf = self::limparCpf($cpf);

        if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
            return false;
        }

        for ($t = 9; $t < 11; $t++) {
            $soma = 0;
            for ($i = 0; $i < $t; $i++) {
                $soma += (int) $cpf[$i] * (($t + 1) - $i);
            }
            $digito = ((10 * $soma) % 11) % 10;
            if ((int) $cpf[$t] !== $digito) {
                return false;
            }
        }

        return true;
    }

    public static function cnpjValido(?string $cnpj): bool
    {
        $cnpj = self::limparCnpj($cnpj);

        if (! preg_match('/^[0-9A-Z]{12}\d{2}$/', $cnpj) || preg_match('/^(\d)\1{13}$/', $cnpj)) {
            return false;
        }

        $valor = fn (string $c): int => ord($c) - 48;

        foreach ([12, 13] as $tamanho) {
            $pesos = $tamanho === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
            $soma = 0;
            for ($i = 0; $i < $tamanho; $i++) {
                $soma += $valor($cnpj[$i]) * $pesos[$i];
            }
            $resto = $soma % 11;
            $digito = $resto < 2 ? 0 : 11 - $resto;
            if ((int) $cnpj[$tamanho] !== $digito) {
                return false;
            }
        }

        return true;
    }

    /**
     * Acrescenta os 2 dígitos verificadores a uma base de 12 caracteres.
     */
    public static function completarCnpj(string $base): string
    {
        $base = self::limparCnpj($base);

        foreach ([[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]] as $pesos) {
            $soma = 0;
            foreach ($pesos as $i => $peso) {
                $soma += (ord($base[$i]) - 48) * $peso;
            }
            $resto = $soma % 11;
            $base .= $resto < 2 ? '0' : (string) (11 - $resto);
        }

        return $base;
    }

    public static function formatarCpf(?string $cpf): string
    {
        $cpf = self::limparCpf($cpf);

        return strlen($cpf) === 11
            ? substr($cpf, 0, 3).'.'.substr($cpf, 3, 3).'.'.substr($cpf, 6, 3).'-'.substr($cpf, 9, 2)
            : $cpf;
    }

    public static function formatarCnpj(?string $cnpj): string
    {
        $cnpj = self::limparCnpj($cnpj);

        return strlen($cnpj) === 14
            ? substr($cnpj, 0, 2).'.'.substr($cnpj, 2, 3).'.'.substr($cnpj, 5, 3).'/'.substr($cnpj, 8, 4).'-'.substr($cnpj, 12, 2)
            : $cnpj;
    }
}
