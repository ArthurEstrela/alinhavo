<?php

namespace App\Site\Frete;

use App\Models\Loja;

/** Frete de mentira para desenvolvimento e demonstração (ALINHAVO_SITE_INTEGRACOES=simulada). */
class FreteSimulado implements CotadorFrete
{
    public function cotar(Loja $loja, string $cepOrigem, string $cepDestino, array $volumes): array
    {
        $peso = array_sum(array_map(fn ($v) => $v['peso'] * $v['quantidade'], $volumes)) / 1000;
        $longe = substr($cepDestino, 0, 1) !== substr($cepOrigem, 0, 1);

        return [
            new OpcaoFrete(1, 'PAC', 'Correios', round(18.9 + $peso * 4 + ($longe ? 9 : 0), 2), $longe ? 8 : 5),
            new OpcaoFrete(2, 'SEDEX', 'Correios', round(29.9 + $peso * 7 + ($longe ? 14 : 0), 2), $longe ? 3 : 2),
        ];
    }
}
