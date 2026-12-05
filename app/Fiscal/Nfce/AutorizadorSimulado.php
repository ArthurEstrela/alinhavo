<?php

namespace App\Fiscal\Nfce;

use App\Fiscal\Sefaz\RespostaEvento;
use App\Fiscal\Sefaz\SefazIndisponivel;

/**
 * SEFAZ de mentira para a NFC-e (testes e demonstração, ALINHAVO_SEFAZ=simulada).
 * Monta respostas no mesmo formato da real, então a leitura é a mesma.
 */
class AutorizadorSimulado implements AutorizadorNfce
{
    public static bool $foraDoAr = false;

    /** @var array<int, array{0: string, 1: string}> próximas respostas forçadas (cStat, motivo) */
    public static array $forcar = [];

    /** @var array<string, string> chaves que a "SEFAZ" já autorizou => resposta */
    private static array $autorizadas = [];

    public static function reiniciar(): void
    {
        self::$foraDoAr = false;
        self::$forcar = [];
        self::$autorizadas = [];
    }

    public function __construct(private ?AutorizadorSpedNfe $assinador = null) {}

    public function assinar(string $xml): string
    {
        if ($this->assinador) {
            return $this->assinador->assinar($xml); // assinatura e QR code de verdade (testes com certificado)
        }

        // Sem certificado: um QR code de exemplo, só para a demonstração.
        $chave = self::chave($xml);
        $qr = "https://nfewebhomolog.sefaz.go.gov.br/nfeweb/sites/nfce/danfeNFCe?p={$chave}|3|2";
        $supl = '<infNFeSupl><qrCode><![CDATA['.$qr.']]></qrCode><urlChave>www.nfce.go.gov.br/post/ver/214413/consulta-nfc-e-homologacao</urlChave></infNFeSupl>'
            .'<Signature xmlns="http://www.w3.org/2000/09/xmldsig#"><SignedInfo><Reference><DigestValue>SIMULADO</DigestValue></Reference></SignedInfo></Signature>';

        return preg_replace('#</infNFe>#', '</infNFe>'.$supl, $xml, 1);
    }

    public function autorizar(string $assinado): RespostaNfce
    {
        if (self::$foraDoAr) {
            throw new SefazIndisponivel('Sem resposta da SEFAZ (simulação).');
        }

        [$status, $motivo] = array_shift(self::$forcar) ?? ['100', 'Autorizado o uso da NF-e'];
        $resposta = $this->resposta(self::chave($assinado), $status, $motivo, self::digest($assinado));
        if (in_array($status, ['100', '150'], true)) {
            self::$autorizadas[self::chave($assinado)] = $resposta;
        }

        return AutorizadorSpedNfe::lerAutorizacao($assinado, $resposta);
    }

    public function consultar(string $chave, string $assinado): ?RespostaNfce
    {
        if (self::$foraDoAr) {
            throw new SefazIndisponivel('Sem resposta da SEFAZ (simulação).');
        }

        return isset(self::$autorizadas[$chave]) ? AutorizadorSpedNfe::lerAutorizacao($assinado, self::$autorizadas[$chave]) : null;
    }

    public function cancelar(string $chave, string $protocolo, string $justificativa): RespostaEvento
    {
        if (self::$foraDoAr) {
            throw new SefazIndisponivel('Sem resposta da SEFAZ (simulação).');
        }
        [$status, $motivo] = array_shift(self::$forcar) ?? ['135', 'Evento registrado e vinculado a NF-e'];

        return new RespostaEvento($status, $motivo);
    }

    private static function chave(string $xml): string
    {
        preg_match('/Id="NFe(\d{44})"/', $xml, $m);

        return $m[1] ?? str_repeat('0', 44);
    }

    private static function digest(string $xml): string
    {
        preg_match('#<DigestValue>([^<]+)</DigestValue>#', $xml, $m);

        return $m[1] ?? 'SIMULADO';
    }

    private function resposta(string $chave, string $status, string $motivo, string $digest): string
    {
        $agora = now()->format('Y-m-d\TH:i:sP');
        $prot = in_array($status, ['100', '150'], true) ? '<nProt>152'.substr($chave, 34, 9).'01</nProt>' : '';

        return '<retEnviNFe xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><tpAmb>2</tpAmb><verAplic>SIMULADO</verAplic>'
            .'<cStat>104</cStat><xMotivo>Lote processado</xMotivo><cUF>52</cUF><dhRecbto>'.$agora.'</dhRecbto>'
            .'<protNFe versao="4.00"><infProt><tpAmb>2</tpAmb><verAplic>SIMULADO</verAplic><chNFe>'.$chave.'</chNFe>'
            .'<dhRecbto>'.$agora.'</dhRecbto>'.$prot.'<digVal>'.$digest.'</digVal><cStat>'.$status.'</cStat><xMotivo>'.$motivo.'</xMotivo></infProt></protNFe></retEnviNFe>';
    }
}
