<?php

namespace App\Estoque;

use RuntimeException;

class EstoqueInsuficiente extends RuntimeException
{
    public function __construct(public readonly int $variacaoId, public readonly int $disponivel, public readonly int $pedido)
    {
        parent::__construct("Estoque insuficiente: há {$disponivel} e foram pedidas {$pedido}.");
    }
}
