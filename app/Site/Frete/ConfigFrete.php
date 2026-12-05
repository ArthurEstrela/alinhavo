<?php

namespace App\Site\Frete;

use App\Models\Loja;

/** Regras de entrega da loja: origem, embalagem padrão, retirada e frete grátis. */
class ConfigFrete
{
    public const PADRAO = [
        'cep_origem' => null,
        'peso_gramas' => 300, // peça de roupa dobrada
        'altura' => 4,
        'largura' => 25,
        'comprimento' => 30,
        'prazo_manuseio' => 1, // dias para separar e postar
        'retirada' => true,
        'retirada_texto' => null, // endereço/horário para retirar
        'gratis_acima' => null,
    ];

    /**
     * @return array<string, mixed>
     */
    public static function de(Loja $loja): array
    {
        $config = array_merge(self::PADRAO, array_intersect_key($loja->frete_config ?? [], self::PADRAO));
        $config['cep_origem'] ??= $loja->cep;

        return $config;
    }
}
