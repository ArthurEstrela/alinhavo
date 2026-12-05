<?php

namespace App\Fiscal\Nfce;

use App\Enums\FormaPagamento;
use App\Fiscal\Ibpt\TributosAproximados;
use App\Models\Loja;
use App\Models\Venda;
use App\Models\VendaItem;
use App\Support\CodigoBarras;
use App\Vendas\Centavos;
use Carbon\CarbonInterface;
use NFePHP\NFe\Make;
use stdClass;

/**
 * Monta o XML (sem assinatura) da NFC-e de uma venda do caixa.
 *
 * Por enquanto só para lojas do Simples Nacional (CSOSN), que em 2026 estão
 * dispensadas do grupo IBS/CBS. Regime normal fica bloqueado em RequisitosNfce.
 */
class MontarNfce
{
    public const CODIGOS_UF = [
        'AC' => 12, 'AL' => 27, 'AP' => 16, 'AM' => 13, 'BA' => 29, 'CE' => 23, 'DF' => 53, 'ES' => 32, 'GO' => 52,
        'MA' => 21, 'MT' => 51, 'MS' => 50, 'MG' => 31, 'PA' => 15, 'PB' => 25, 'PR' => 41, 'PE' => 26, 'PI' => 22,
        'RJ' => 33, 'RN' => 24, 'RS' => 43, 'RO' => 11, 'RR' => 14, 'SC' => 42, 'SP' => 35, 'SE' => 28, 'TO' => 17,
    ];

    private const HOMOLOGACAO = 'NOTA FISCAL EMITIDA EM AMBIENTE DE HOMOLOGACAO - SEM VALOR FISCAL';

    /**
     * @param  int  $tipoEmissao  1 normal, 9 contingência offline
     */
    /** Tributos aproximados da última nota montada (null: loja sem tabela do IBPT). */
    public ?array $tributos = null;

    public function __construct(private TributosAproximados $ibpt) {}

    public function montar(Venda $venda, Loja $loja, int $serie, int $numero, int $tipoEmissao, CarbonInterface $emissao, ?string $justificativaContingencia = null): string
    {
        $venda->loadMissing(['itens.variacao.produto', 'pagamentos', 'cliente', 'vendedor']);
        $homologacao = $loja->ambiente_sefaz === 2;
        $nfe = new Make;

        $nfe->taginfNFe($this->std(['Id' => '', 'versao' => '4.00']));

        $ide = [
            'cUF' => self::CODIGOS_UF[$loja->uf],
            'cNF' => str_pad((string) random_int(1, 99999999), 8, '0', STR_PAD_LEFT),
            'natOp' => 'VENDA',
            'mod' => 65,
            'serie' => $serie,
            'nNF' => $numero,
            'dhEmi' => $emissao->format('Y-m-d\TH:i:sP'),
            'tpNF' => 1,
            'idDest' => 1,
            'cMunFG' => $loja->codigo_municipio,
            'tpImp' => 4, // DANFE NFC-e
            'tpEmis' => $tipoEmissao,
            'cDV' => 0,
            'tpAmb' => $loja->ambiente_sefaz,
            'finNFe' => 1,
            'indFinal' => 1,
            'indPres' => 1, // presencial
            'indIntermed' => 0,
            'procEmi' => 0,
            'verProc' => 'Alinhavo 1.0',
        ];
        if ($tipoEmissao === 9) {
            $ide['dhCont'] = $emissao->format('Y-m-d\TH:i:sP');
            $ide['xJust'] = $justificativaContingencia ?? 'SEFAZ sem resposta no momento da venda - emissao em contingencia offline';
        }
        $nfe->tagide($this->std($ide));

        $nfe->tagEmit($this->std([
            'xNome' => $this->texto($loja->razao_social ?: $loja->nome, 60),
            'xFant' => $this->texto($loja->nome, 60),
            'IE' => preg_replace('/\D/', '', (string) $loja->inscricao_estadual),
            'CRT' => $loja->regime_tributario,
            'CNPJ' => $loja->cnpj,
        ]));
        $nfe->tagenderEmit($this->std([
            'xLgr' => $this->texto($loja->logradouro, 60),
            'nro' => $this->texto($loja->numero ?: 'S/N', 60),
            'xCpl' => $loja->complemento ? $this->texto($loja->complemento, 60) : null,
            'xBairro' => $this->texto($loja->bairro, 60),
            'cMun' => $loja->codigo_municipio,
            'xMun' => $this->texto($loja->municipio, 60),
            'UF' => $loja->uf,
            'CEP' => $loja->cep,
            'cPais' => 1058,
            'xPais' => 'Brasil',
            'fone' => preg_replace('/\D/', '', (string) $loja->telefone) ?: null,
        ]));

        // Consumidor identificado pelo CPF (opcional na NFC-e).
        if ($venda->cliente?->cpf) {
            $nfe->tagdest($this->std([
                'CPF' => $venda->cliente->cpf,
                'xNome' => $homologacao ? 'NF-E EMITIDA EM AMBIENTE DE HOMOLOGACAO - SEM VALOR FISCAL' : $this->texto($venda->cliente->nome, 60),
                'indIEDest' => 9,
            ]));
        }

        // Desconto da venda rateado pelos itens, em centavos; o último leva a sobra.
        $subtotal = Centavos::de($venda->subtotal);
        $desconto = Centavos::de($venda->desconto);
        $bases = TributosAproximados::bases($venda);

        // Lei 12.741: tributos aproximados pela tabela do IBPT (se a loja importou).
        $this->tributos = $this->ibpt->calcular($loja, array_map(fn ($b) => ['ncm' => $b[0]->variacao->produto->ncm, 'base' => $b[1]], $bases));

        foreach ($bases as $i => [$item, $base, $descontoItem]) {
            /** @var VendaItem $item */
            $n = $i + 1;
            $total = Centavos::de($item->total);

            $variacao = $item->variacao;
            $produto = $variacao->produto;
            // Só GTIN de verdade (fabricante, prefixo 789/790). Código interno da loja vai como SEM GTIN.
            $gtin = $variacao->ean && CodigoBarras::gtinValido($variacao->ean) && preg_match('/^(789|790)/', $variacao->ean) ? $variacao->ean : 'SEM GTIN';
            $descricao = trim($produto->nome.' '.$variacao->descricao());

            $nfe->tagprod($this->std([
                'item' => $n,
                'cProd' => $produto->codigoFormatado().'-'.$variacao->id,
                'cEAN' => $gtin,
                'xProd' => $homologacao && $n === 1 ? self::HOMOLOGACAO : $this->texto($descricao, 120),
                'NCM' => $produto->ncm,
                'CFOP' => '5102',
                'uCom' => 'UN',
                'qCom' => $item->quantidade,
                'vUnCom' => number_format((float) $item->preco_unitario, 2, '.', ''),
                'vProd' => Centavos::reais($total),
                'cEANTrib' => $gtin,
                'uTrib' => 'UN',
                'qTrib' => $item->quantidade,
                'vUnTrib' => number_format((float) $item->preco_unitario, 2, '.', ''),
                'vDesc' => $descontoItem > 0 ? Centavos::reais($descontoItem) : null,
                'indTot' => 1,
            ]));

            $nfe->tagimposto($this->std([
                'item' => $n,
                'vTotTrib' => $this->tributos !== null ? Centavos::reais($this->tributos['itens'][$i]) : null,
            ]));
            $nfe->tagICMSSN($this->std(['item' => $n, 'orig' => 0, 'CSOSN' => $loja->nfce_csosn]));
            $nfe->tagPIS($this->std(['item' => $n, 'CST' => $loja->nfce_cst_pis_cofins, 'vBC' => '0.00', 'pPIS' => '0.0000', 'vPIS' => '0.00']));
            $nfe->tagCOFINS($this->std(['item' => $n, 'CST' => $loja->nfce_cst_pis_cofins, 'vBC' => '0.00', 'pCOFINS' => '0.0000', 'vCOFINS' => '0.00']));
        }

        $nfe->tagICMSTot($this->std([
            'vBC' => '0.00', 'vICMS' => '0.00', 'vICMSDeson' => '0.00', 'vFCP' => '0.00', 'vBCST' => '0.00', 'vST' => '0.00',
            'vFCPST' => '0.00', 'vFCPSTRet' => '0.00', 'vProd' => Centavos::reais($subtotal), 'vFrete' => '0.00', 'vSeg' => '0.00',
            'vDesc' => Centavos::reais($desconto), 'vII' => '0.00', 'vIPI' => '0.00', 'vIPIDevol' => '0.00', 'vPIS' => '0.00',
            'vCOFINS' => '0.00', 'vOutro' => '0.00', 'vNF' => Centavos::reais($subtotal - $desconto),
            'vTotTrib' => $this->tributos !== null ? Centavos::reais($this->tributos['total']) : null,
        ]));

        $nfe->tagtransp($this->std(['modFrete' => 9])); // sem frete

        $nfe->tagpag($this->std(['vTroco' => Centavos::reais(Centavos::de($venda->troco))]));
        $pagamentos = $venda->pagamentos->isEmpty() && Centavos::de($venda->total) === 0
            ? [['tPag' => '90', 'vPag' => '0.00']] // sem pagamento (desconto total)
            : $venda->pagamentos->map(fn ($p) => [
                'tPag' => match ($p->forma) {
                    FormaPagamento::Dinheiro => '01',
                    FormaPagamento::Credito => '03',
                    FormaPagamento::Debito => '04',
                    FormaPagamento::Pix => $loja->nfce_tipo_pix,
                    FormaPagamento::Vale => '05', // crédito loja
                },
                // No dinheiro vai o que o cliente entregou; o troco sai no vTroco.
                'vPag' => number_format((float) ($p->recebido ?? $p->valor), 2, '.', ''),
                'tpIntegra' => in_array($p->forma, [FormaPagamento::Credito, FormaPagamento::Debito], true) ? 2 : null,
            ])->all();
        foreach ($pagamentos as $p) {
            $nfe->tagdetPag($this->std(['indPag' => 0] + $p));
        }

        $nfe->taginfAdic($this->std([
            'infCpl' => $this->texto(
                ($this->tributos !== null ? $this->tributos['texto'].' | ' : '')."Venda {$venda->numeroFormatado()} - Vendedor(a): {$venda->vendedor->name}",
                5000,
            ),
        ]));

        if ($tecnico = config('alinhavo.responsavel_tecnico')) {
            if (! empty($tecnico['cnpj'])) {
                $nfe->taginfRespTec($this->std([
                    'CNPJ' => $tecnico['cnpj'],
                    'xContato' => $tecnico['contato'],
                    'email' => $tecnico['email'],
                    'fone' => $tecnico['fone'],
                ]));
            }
        }

        $xml = $nfe->getXML();
        if ($erros = $nfe->getErrors()) {
            throw new NfceInvalida('Erro ao montar a NFC-e: '.implode('; ', $erros));
        }

        return $xml;
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    private function std(array $dados): stdClass
    {
        return (object) array_filter($dados, fn ($v) => $v !== null);
    }

    /** Texto aceito pela SEFAZ: sem quebras, sem espaços duplos e no tamanho máximo. */
    private function texto(?string $valor, int $maximo): string
    {
        $limpo = trim(preg_replace('/\s+/u', ' ', str_replace(['<', '>', '&', '"', "'"], ' ', (string) $valor)));

        return mb_substr($limpo, 0, $maximo);
    }
}
