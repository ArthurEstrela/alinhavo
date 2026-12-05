<?php

namespace App\Site\Frete;

use App\Models\Loja;
use App\Models\Pedido;
use Illuminate\Http\Client\Response;

/** Etiqueta pelo Melhor Envio: carrinho → compra (saldo da loja) → gerar → imprimir. */
class EtiquetaMelhorEnvio implements EmissorEtiqueta
{
    public function gerar(Loja $loja, Pedido $pedido): array
    {
        $config = ConfigFrete::de($loja);
        foreach (['logradouro', 'numero', 'bairro', 'municipio', 'uf', 'telefone'] as $campo) {
            if (blank($loja->{$campo})) {
                throw new FalhaFrete('Complete o endereço e o telefone da loja em Configurações › Nota fiscal para gerar etiquetas.');
            }
        }

        $pedido->loadMissing('itens.variacao.produto');
        $peso = $pedido->itens->sum(fn ($i) => ($i->variacao->produto->peso_gramas ?: $config['peso_gramas']) * $i->quantidade) / 1000;
        $pecas = $pedido->itens->sum('quantidade');

        $http = MelhorEnvio::http($loja);
        $carrinho = $this->ok($http->post('/me/cart', [
            'service' => $pedido->frete_servico,
            'from' => [
                'name' => $loja->razao_social ?: $loja->nome,
                'phone' => $loja->telefone,
                'email' => $loja->administradoresAtivos()->value('email'),
                'company_document' => $loja->cnpj,
                'state_register' => $loja->inscricao_estadual,
                'address' => $loja->logradouro,
                'number' => $loja->numero,
                'complement' => $loja->complemento,
                'district' => $loja->bairro,
                'city' => $loja->municipio,
                'state_abbr' => $loja->uf,
                'country_id' => 'BR',
                'postal_code' => preg_replace('/\D/', '', (string) $config['cep_origem']),
            ],
            'to' => [
                'name' => $pedido->nome,
                'phone' => $pedido->telefone,
                'email' => $pedido->email,
                'document' => $pedido->cpf,
                'address' => $pedido->logradouro,
                'number' => $pedido->numero_endereco,
                'complement' => $pedido->complemento,
                'district' => $pedido->bairro,
                'city' => $pedido->cidade,
                'state_abbr' => $pedido->uf,
                'country_id' => 'BR',
                'postal_code' => $pedido->cep,
            ],
            'products' => $pedido->itens->map(fn ($i) => ['name' => $i->descricao, 'quantity' => $i->quantidade, 'unitary_value' => (float) $i->preco_unitario])->all(),
            'volumes' => [[
                'height' => min(100, (int) $config['altura'] * max(1, (int) ceil($pecas / 2))),
                'width' => (int) $config['largura'],
                'length' => (int) $config['comprimento'],
                'weight' => round(max(0.05, $peso), 3),
            ]],
            'options' => [
                'insurance_value' => (float) $pedido->subtotal,
                'receipt' => false,
                'own_hand' => false,
                'reverse' => false,
                // Sem NF-e: segue com declaração de conteúdo (confira com o contador).
                'non_commercial' => true,
                'platform' => 'Alinhavo',
                'tags' => [['tag' => 'Pedido '.$pedido->numeroFormatado(), 'url' => null]],
            ],
        ]), 'colocar a etiqueta no carrinho');

        $id = (string) $carrinho['id'];
        $this->ok($http->post('/me/shipment/checkout', ['orders' => [$id]]), 'pagar a etiqueta (confira o saldo no Melhor Envio)');
        $this->ok($http->post('/me/shipment/generate', ['orders' => [$id]]), 'gerar a etiqueta');
        $impressao = $this->ok($http->post('/me/shipment/print', ['mode' => 'private', 'orders' => [$id]]), 'imprimir a etiqueta');

        return ['id' => $id, 'url' => (string) ($impressao['url'] ?? '')];
    }

    public function rastreio(Loja $loja, string $etiquetaId): ?string
    {
        $r = $this->ok(MelhorEnvio::http($loja)->post('/me/shipment/tracking', ['orders' => [$etiquetaId]]), 'consultar o rastreio');

        return $r[$etiquetaId]['tracking'] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    private function ok(Response $r, string $acao): array
    {
        if ($r->successful()) {
            return $r->json() ?? [];
        }
        $erro = $r->json('message') ?? collect($r->json('errors', []))->flatten()->implode(' ');

        throw new FalhaFrete("O Melhor Envio não conseguiu {$acao}".($erro ? ": {$erro}" : '.'));
    }
}
