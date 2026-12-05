<?php

namespace App\Site\Frete;

use App\Models\Loja;
use App\Models\Pedido;

interface EmissorEtiqueta
{
    /**
     * Compra e gera a etiqueta (o valor sai do saldo da loja no Melhor Envio).
     *
     * @return array{id: string, url: string}
     *
     * @throws FalhaFrete
     */
    public function gerar(Loja $loja, Pedido $pedido): array;

    /** Código de rastreio, quando a transportadora já tiver. @throws FalhaFrete */
    public function rastreio(Loja $loja, string $etiquetaId): ?string;
}
