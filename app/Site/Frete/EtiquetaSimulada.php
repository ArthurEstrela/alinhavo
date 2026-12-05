<?php

namespace App\Site\Frete;

use App\Models\Loja;
use App\Models\Pedido;

class EtiquetaSimulada implements EmissorEtiqueta
{
    public function gerar(Loja $loja, Pedido $pedido): array
    {
        return ['id' => 'SIM-'.$pedido->id, 'url' => 'https://www.melhorenvio.com.br/'];
    }

    public function rastreio(Loja $loja, string $etiquetaId): ?string
    {
        return 'SM'.str_pad((string) crc32($etiquetaId) % 1000000000, 9, '0', STR_PAD_LEFT).'BR';
    }
}
