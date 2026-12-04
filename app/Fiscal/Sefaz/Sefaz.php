<?php

namespace App\Fiscal\Sefaz;

/**
 * O que o sistema precisa da SEFAZ para baixar notas de fornecedor.
 * Há uma implementação real (sped-nfe) e uma simulada (testes e demonstração).
 */
interface Sefaz
{
    /**
     * NFeDistribuicaoDFe por chave de acesso (consChNFe).
     *
     * @throws SefazIndisponivel quando não há resposta
     */
    public function baixarPorChave(string $chave): RespostaDistribuicao;

    /**
     * Evento 210210 – Ciência da Operação: libera o download do XML completo.
     *
     * @throws SefazIndisponivel quando não há resposta
     */
    public function manifestarCiencia(string $chave): RespostaEvento;
}
