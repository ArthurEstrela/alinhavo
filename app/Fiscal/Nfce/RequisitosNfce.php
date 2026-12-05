<?php

namespace App\Fiscal\Nfce;

use App\Fiscal\Sefaz\FabricaSefaz;
use App\Models\Loja;
use App\Models\Venda;

/**
 * O que falta para a loja emitir NFC-e. Usado na tela de configuração (lista do
 * que preencher) e antes de cada emissão.
 */
class RequisitosNfce
{
    public function __construct(private FabricaSefaz $fabrica) {}

    /**
     * @return array<int, string> o que falta (vazio = pode emitir)
     */
    public function daLoja(Loja $loja): array
    {
        $faltas = [];

        if (! $this->fabrica->simulada()) {
            $certificado = $loja->certificado;
            if (! $certificado) {
                $faltas[] = 'Enviar o certificado digital (e-CNPJ A1).';
            } elseif ($certificado->vencido()) {
                $faltas[] = 'Renovar o certificado digital (venceu em '.$certificado->valido_ate->format('d/m/Y').').';
            }
        }
        if (! $loja->cnpj) {
            $faltas[] = 'Informar o CNPJ da loja.';
        }
        if (! $loja->razao_social) {
            $faltas[] = 'Informar a razão social.';
        }
        if (! preg_match('/^\d{2,14}$/', (string) preg_replace('/\D/', '', (string) $loja->inscricao_estadual))) {
            $faltas[] = 'Informar a inscrição estadual.';
        }
        if (! $loja->logradouro || ! $loja->bairro || ! $loja->municipio || ! preg_match('/^\d{7}$/', (string) $loja->codigo_municipio) || ! preg_match('/^\d{8}$/', (string) $loja->cep)) {
            $faltas[] = 'Completar o endereço (CEP, rua, bairro e cidade).';
        }
        if (! isset(MontarNfce::CODIGOS_UF[$loja->uf])) {
            $faltas[] = 'Informar o estado (UF) da loja.';
        }
        if ($loja->regime_tributario === 3) {
            $faltas[] = 'Regime normal ainda não é suportado: a NFC-e do regime normal precisa do IBS/CBS da Reforma Tributária. Hoje o Alinhavo emite para Simples Nacional e MEI.';
        }

        return $faltas;
    }

    /**
     * @return array<int, string>
     */
    public function daVenda(Venda $venda): array
    {
        $faltas = [];
        foreach ($venda->itens as $item) {
            $produto = $item->variacao->produto;
            if (! preg_match('/^\d{8}$/', (string) $produto->ncm)) {
                $faltas[] = "Produto {$produto->codigoFormatado()} {$produto->nome} está sem NCM.";
            }
        }

        return array_values(array_unique($faltas));
    }
}
