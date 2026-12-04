<?php

namespace App\Fiscal\Sefaz;

final class RespostaDistribuicao
{
    /** Documento localizado. */
    public const LOCALIZADO = '138';

    /** Nenhum documento localizado (aguardar 1 hora para consultar de novo). */
    public const NADA_LOCALIZADO = '137';

    /** Consumo indevido: CNPJ bloqueado por 1 hora. */
    public const CONSUMO_INDEVIDO = '656';

    /**
     * @param  string|null  $xml  procNFe completo, quando veio
     * @param  bool  $resumo  veio só o resumo (resNFe): falta a ciência da operação
     */
    public function __construct(
        public readonly string $status,
        public readonly string $motivo,
        public readonly ?string $xml = null,
        public readonly bool $resumo = false,
    ) {}
}
