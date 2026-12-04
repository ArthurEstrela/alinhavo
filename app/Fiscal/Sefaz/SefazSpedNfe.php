<?php

namespace App\Fiscal\Sefaz;

use App\Models\CertificadoDigital;
use App\Models\Loja;
use DOMDocument;
use DOMXPath;
use NFePHP\NFe\Tools;
use Throwable;

/**
 * SEFAZ de verdade, pela biblioteca sped-nfe (NFePHP), com o certificado A1 da loja.
 */
class SefazSpedNfe implements Sefaz
{
    public function __construct(private Tools $tools) {}

    public static function criar(Loja $loja, CertificadoDigital $certificado): self
    {
        $config = json_encode([
            'atualizacao' => now()->format('Y-m-d H:i:s'),
            'tpAmb' => $loja->ambiente_sefaz,
            'razaosocial' => $loja->razao_social ?: $loja->nome,
            'siglaUF' => $loja->uf,
            'cnpj' => $certificado->cnpj,
            'schemes' => 'PL_009_V4',
            'versao' => '4.00',
        ], JSON_THROW_ON_ERROR);

        $tools = new Tools($config, $certificado->certificado());
        $tools->model('55');

        return new self($tools);
    }

    public function baixarPorChave(string $chave): RespostaDistribuicao
    {
        try {
            $resposta = $this->tools->sefazDownload($chave);
        } catch (Throwable $e) {
            throw new SefazIndisponivel('Sem resposta da SEFAZ: '.$e->getMessage(), previous: $e);
        }

        return self::lerDistribuicao($resposta);
    }

    public function manifestarCiencia(string $chave): RespostaEvento
    {
        try {
            $resposta = $this->tools->sefazManifesta($chave, Tools::EVT_CIENCIA);
        } catch (Throwable $e) {
            throw new SefazIndisponivel('Sem resposta da SEFAZ: '.$e->getMessage(), previous: $e);
        }

        return self::lerEvento($resposta);
    }

    /**
     * Lê o retDistDFeInt. Cada docZip vem em base64 + gzip; o atributo schema diz
     * se é a nota completa (procNFe) ou só o resumo (resNFe).
     */
    public static function lerDistribuicao(string $soap): RespostaDistribuicao
    {
        $xp = self::xpath($soap);
        $status = (string) $xp->evaluate('string(//*[local-name()="retDistDFeInt"]/*[local-name()="cStat"])');
        $motivo = (string) $xp->evaluate('string(//*[local-name()="retDistDFeInt"]/*[local-name()="xMotivo"])');

        $xml = null;
        $resumo = false;
        foreach ($xp->query('//*[local-name()="docZip"]') as $doc) {
            $schema = (string) $doc->attributes?->getNamedItem('schema')?->nodeValue;
            $conteudo = @gzdecode((string) base64_decode(trim($doc->textContent), true));

            if ($conteudo === false) {
                continue;
            }
            if (str_starts_with($schema, 'procNFe')) {
                $xml = $conteudo;
            } elseif (str_starts_with($schema, 'resNFe')) {
                $resumo = true;
            }
        }

        if ($status === '') {
            throw new SefazIndisponivel('A SEFAZ respondeu algo inesperado.');
        }

        return new RespostaDistribuicao($status, $motivo, $xml, $xml === null && $resumo);
    }

    public static function lerEvento(string $soap): RespostaEvento
    {
        $xp = self::xpath($soap);
        $status = (string) $xp->evaluate('string(//*[local-name()="retEvento"]/*[local-name()="infEvento"]/*[local-name()="cStat"])');
        $motivo = (string) $xp->evaluate('string(//*[local-name()="retEvento"]/*[local-name()="infEvento"]/*[local-name()="xMotivo"])');

        if ($status === '') {
            // Rejeição do lote inteiro (sem retEvento).
            $status = (string) $xp->evaluate('string(//*[local-name()="retEnvEvento"]/*[local-name()="cStat"])');
            $motivo = (string) $xp->evaluate('string(//*[local-name()="retEnvEvento"]/*[local-name()="xMotivo"])');
        }

        if ($status === '') {
            throw new SefazIndisponivel('A SEFAZ respondeu algo inesperado.');
        }

        return new RespostaEvento($status, $motivo);
    }

    private static function xpath(string $xml): DOMXPath
    {
        $doc = new DOMDocument;
        if ($xml === '' || ! @$doc->loadXML($xml, LIBXML_NONET) || $doc->doctype !== null) {
            throw new SefazIndisponivel('A SEFAZ respondeu algo que não é XML.');
        }

        return new DOMXPath($doc);
    }
}
