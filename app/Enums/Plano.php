<?php

namespace App\Enums;

enum Plano: string
{
    case LojaFisica = 'loja_fisica';
    case LojaFisicaESite = 'loja_fisica_site';

    public function rotulo(): string
    {
        return match ($this) {
            self::LojaFisica => 'Loja física',
            self::LojaFisicaESite => 'Loja física + site',
        };
    }
}
