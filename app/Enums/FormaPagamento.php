<?php

namespace App\Enums;

enum FormaPagamento: string
{
    case Dinheiro = 'dinheiro';
    case Debito = 'debito';
    case Credito = 'credito';
    case Pix = 'pix';
    case Vale = 'vale';

    public function rotulo(): string
    {
        return match ($this) {
            self::Dinheiro => 'Dinheiro',
            self::Debito => 'Cartão de débito',
            self::Credito => 'Cartão de crédito',
            self::Pix => 'Pix',
            self::Vale => 'Vale-troca',
        };
    }

    /**
     * @return array<int, array{valor: string, rotulo: string}>
     */
    public static function opcoes(): array
    {
        return array_map(fn (self $f) => ['valor' => $f->value, 'rotulo' => $f->rotulo()], self::cases());
    }
}
