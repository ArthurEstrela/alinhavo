<?php

namespace App\Fiscal;

use App\Support\CodigoBarras;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Lê o XML de uma NF-e (modelo 55) de fornecedor: RF12 e RF13.
 *
 * Aceita o arquivo completo que o fornecedor envia (nfeProc, com o protocolo de
 * autorização) e também só a <NFe>. Não acessa a internet nem resolve entidades
 * externas do XML.
 */
class LeitorNfe
{
    private const NS = 'http://www.portalfiscal.inf.br/nfe';

    /**
     * @return array{
     *     chave: string, numero: string, serie: ?string, modelo: string, emitida_em: ?string,
     *     emitente_cnpj: string, emitente_nome: string, emitente_fantasia: ?string,
     *     destinatario_cnpj: ?string, valor_total: string, autorizada: ?bool, status: ?string,
     *     itens: array<int, array<string, mixed>>
     * }
     */
    public function ler(string $xml): array
    {
        $xml = trim($xml);

        if ($xml === '') {
            throw new NfeInvalida('O arquivo está vazio.');
        }

        $doc = new DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);

        if (! $ok || $doc->doctype !== null) {
            throw new NfeInvalida('O arquivo não é um XML válido.');
        }

        $xp = new DOMXPath($doc);
        $xp->registerNamespace('n', self::NS);

        $infNFe = $xp->query('//n:NFe/n:infNFe')->item(0);
        if (! $infNFe instanceof DOMElement) {
            throw new NfeInvalida('Este XML não é de uma NF-e. Confira se é o arquivo da nota do fornecedor.');
        }

        $texto = fn (string $caminho, ?DOMElement $contexto = null): ?string => ($n = $xp->query($caminho, $contexto ?? $infNFe)->item(0)) ? trim($n->textContent) : null;

        $modelo = $texto('n:ide/n:mod');
        if ($modelo !== '55') {
            throw new NfeInvalida($modelo === '65'
                ? 'Este XML é de uma NFC-e (cupom de venda ao consumidor), não de uma nota de fornecedor.'
                : 'Este XML não é de uma NF-e modelo 55.');
        }

        $chave = preg_replace('/\D/', '', (string) ($texto('//n:protNFe/n:infProt/n:chNFe', $doc->documentElement) ?: $infNFe->getAttribute('Id')));
        if (! ChaveAcesso::valida($chave)) {
            throw new NfeInvalida('A chave de acesso da nota é inválida.');
        }

        $status = $texto('//n:protNFe/n:infProt/n:cStat', $doc->documentElement);

        $itens = [];
        foreach ($xp->query('n:det', $infNFe) as $det) {
            /** @var DOMElement $det */
            $ean = CodigoBarras::limpar($texto('n:prod/n:cEAN', $det));
            $rastro = $xp->query('n:prod/n:rastro', $det)->item(0);

            $itens[] = [
                'numero_item' => (int) $det->getAttribute('nItem'),
                'codigo_fornecedor' => (string) $texto('n:prod/n:cProd', $det),
                'ean' => CodigoBarras::gtinValido($ean) ? $ean : null,
                'descricao' => (string) $texto('n:prod/n:xProd', $det),
                'ncm' => $texto('n:prod/n:NCM', $det),
                'cfop' => $texto('n:prod/n:CFOP', $det),
                'unidade' => $texto('n:prod/n:uCom', $det),
                'quantidade' => (string) $texto('n:prod/n:qCom', $det),
                'valor_unitario' => (string) $texto('n:prod/n:vUnCom', $det),
                'valor_total' => (string) $texto('n:prod/n:vProd', $det),
                'lote' => $rastro instanceof DOMElement ? $texto('n:nLote', $rastro) : null,
                'validade' => $rastro instanceof DOMElement ? $texto('n:dVal', $rastro) : null,
            ];
        }

        if ($itens === []) {
            throw new NfeInvalida('A nota não tem itens.');
        }

        return [
            'chave' => $chave,
            'numero' => (string) $texto('n:ide/n:nNF'),
            'serie' => $texto('n:ide/n:serie'),
            'modelo' => $modelo,
            'emitida_em' => $texto('n:ide/n:dhEmi') ?? $texto('n:ide/n:dEmi'),
            'emitente_cnpj' => strtoupper((string) ($texto('n:emit/n:CNPJ') ?? $texto('n:emit/n:CPF'))),
            'emitente_nome' => (string) $texto('n:emit/n:xNome'),
            'emitente_fantasia' => $texto('n:emit/n:xFant'),
            'destinatario_cnpj' => ($cnpj = $texto('n:dest/n:CNPJ')) ? strtoupper($cnpj) : null,
            'valor_total' => (string) $texto('n:total/n:ICMSTot/n:vNF'),
            // 100 = autorizada; 150 = autorizada fora do prazo. Sem protocolo, não dá para saber.
            'autorizada' => $status === null ? null : in_array($status, ['100', '150'], true),
            'status' => $status,
            'itens' => $itens,
        ];
    }
}
