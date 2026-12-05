<?php

namespace App\Fiscal\Nfce;

use App\Fiscal\Sefaz\RespostaEvento;
use App\Fiscal\Sefaz\SefazIndisponivel;
use App\Fiscal\Sefaz\SefazSpedNfe;
use App\Models\CertificadoDigital;
use App\Models\Loja;
use DOMDocument;
use DOMXPath;
use NFePHP\NFe\Complements;
use NFePHP\NFe\Tools;
use Throwable;

/**
 * NFC-e de verdade, pela sped-nfe, com o certificado A1 e o CSC da loja.
 */
class AutorizadorSpedNfe implements AutorizadorNfce
{
    public function __construct(private Tools $tools) {}

    public static function criar(Loja $loja, CertificadoDigital $certificado): self
    {
        $config = json_encode([
            'atualizacao' => now()->format('Y-m-d H:i:s'),
            'tpAmb' => $loja->ambiente_sefaz,
            'razaosocial' => $loja->razao_social ?: $loja->nome,
            'siglaUF' => $loja->uf,
            'cnpj' => $loja->cnpj ?: $certificado->cnpj,
            'schemes' => 'PL_009_V4',
            'versao' => '4.00',
            'CSC' => $loja->nfce_csc,
            'CSCid' => $loja->nfce_csc_id,
        ], JSON_THROW_ON_ERROR);

        $tools = new Tools($config, $certificado->certificado());
        $tools->model('65');

        return new self($tools);
    }

    public function assinar(string $xml): string
    {
        return $this->tools->signNFe($xml); // valida o XML no schema e coloca o QR code
    }

    public function autorizar(string $assinado): RespostaNfce
    {
        try {
            $resposta = $this->tools->sefazEnviaLote([$assinado], (string) now()->format('YmdHisv'), 1);
        } catch (Throwable $e) {
            throw new SefazIndisponivel('Sem resposta da SEFAZ: '.$e->getMessage(), previous: $e);
        }

        return self::lerAutorizacao($assinado, $resposta);
    }

    public function consultar(string $chave, string $assinado): ?RespostaNfce
    {
        try {
            $resposta = $this->tools->sefazConsultaChave($chave);
        } catch (Throwable $e) {
            throw new SefazIndisponivel('Sem resposta da SEFAZ: '.$e->getMessage(), previous: $e);
        }

        $r = self::lerAutorizacao($assinado, $resposta);

        return $r->status === '217' ? null : $r; // 217: NF-e não consta na base
    }

    public function cancelar(string $chave, string $protocolo, string $justificativa): RespostaEvento
    {
        try {
            $resposta = $this->tools->sefazCancela($chave, $justificativa, $protocolo);
        } catch (Throwable $e) {
            throw new SefazIndisponivel('Sem resposta da SEFAZ: '.$e->getMessage(), previous: $e);
        }

        return SefazSpedNfe::lerEvento($resposta);
    }

    /**
     * Lê o retorno do envio síncrono (retEnviNFe) ou da consulta (retConsSitNFe).
     * Com autorização, devolve o nfeProc (nota + protocolo), que é o XML a guardar.
     */
    public static function lerAutorizacao(string $assinado, string $resposta): RespostaNfce
    {
        $doc = new DOMDocument;
        if ($resposta === '' || ! @$doc->loadXML($resposta, LIBXML_NONET) || $doc->doctype !== null) {
            throw new SefazIndisponivel('A SEFAZ respondeu algo que não é XML.');
        }
        $xp = new DOMXPath($doc);
        $valor = fn (string $caminho) => trim((string) $xp->evaluate("string($caminho)"));

        $status = $valor('//*[local-name()="protNFe"]/*[local-name()="infProt"]/*[local-name()="cStat"]');
        $motivo = $valor('//*[local-name()="protNFe"]/*[local-name()="infProt"]/*[local-name()="xMotivo"]');

        if ($status === '') {
            // Rejeição do lote ou da consulta, sem protocolo da nota.
            $status = $valor('//*[local-name()="retEnviNFe" or local-name()="retConsSitNFe"]/*[local-name()="cStat"]');
            $motivo = $valor('//*[local-name()="retEnviNFe" or local-name()="retConsSitNFe"]/*[local-name()="xMotivo"]');
        }
        if ($status === '') {
            throw new SefazIndisponivel('A SEFAZ respondeu algo inesperado.');
        }

        $autorizada = in_array($status, ['100', '150'], true);

        return new RespostaNfce(
            $status,
            $motivo,
            $autorizada ? $valor('//*[local-name()="protNFe"]/*[local-name()="infProt"]/*[local-name()="nProt"]') : null,
            $autorizada ? Complements::toAuthorize($assinado, $resposta) : null,
            $autorizada ? $valor('//*[local-name()="protNFe"]/*[local-name()="infProt"]/*[local-name()="dhRecbto"]') : null,
        );
    }
}
