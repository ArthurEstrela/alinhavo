<?php

namespace App\Fiscal\Nfce;

use App\Fiscal\Sefaz\RespostaEvento;
use App\Fiscal\Sefaz\SefazIndisponivel;

/**
 * Conversa com a SEFAZ para a NFC-e. Há a de verdade (sped-nfe) e a simulada.
 */
interface AutorizadorNfce
{
    /** Assina e acrescenta o QR code (infNFeSupl). */
    public function assinar(string $xml): string;

    /** @throws SefazIndisponivel sem resposta */
    public function autorizar(string $assinado): RespostaNfce;

    /** Situação de uma chave (para quando o envio ficou sem resposta). Null se a SEFAZ não a conhece. */
    public function consultar(string $chave, string $assinado): ?RespostaNfce;

    /** @throws SefazIndisponivel sem resposta */
    public function cancelar(string $chave, string $protocolo, string $justificativa): RespostaEvento;
}
