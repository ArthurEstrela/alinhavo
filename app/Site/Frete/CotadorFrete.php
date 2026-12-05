<?php

namespace App\Site\Frete;

use App\Models\Loja;

interface CotadorFrete
{
    /**
     * @param  array<int, array{id: int, peso: int, altura: int, largura: int, comprimento: int, valor: float, quantidade: int}>  $volumes
     * @return array<int, OpcaoFrete>
     *
     * @throws FalhaFrete
     */
    public function cotar(Loja $loja, string $cepOrigem, string $cepDestino, array $volumes): array;
}
