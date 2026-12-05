<?php

namespace App\Cobranca;

use App\Models\Fatura;
use App\Models\Loja;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Asaas (API v3). Cada fatura vira uma cobrança com forma "UNDEFINED": a loja escolhe
 * Pix, boleto ou cartão na página do Asaas. O pagamento chega pelo webhook.
 */
class GatewayAsaas implements GatewayCobranca
{
    public function __construct(private string $url, private ?string $chave) {}

    public function nome(): string
    {
        return 'asaas';
    }

    public function emitir(Fatura $fatura): void
    {
        $assinatura = $fatura->assinatura;
        $loja = $fatura->loja;

        if ($assinatura->gateway_cliente_id === null) {
            $assinatura->update(['gateway_cliente_id' => $this->criarCliente($loja)]);
        }

        $resposta = $this->verificar($this->http()->post('/payments', [
            'customer' => $assinatura->gateway_cliente_id,
            'billingType' => 'UNDEFINED',
            'value' => (float) $fatura->valor,
            'dueDate' => $fatura->vencimento->toDateString(),
            'description' => "Alinhavo – mensalidade {$fatura->rotuloReferencia()} – {$loja->nome}",
            'externalReference' => "fatura-{$fatura->id}",
        ]), 'criar a cobrança');

        $fatura->update([
            'gateway_id' => $resposta['id'],
            'link_pagamento' => $resposta['invoiceUrl'] ?? null,
        ]);
    }

    public function cancelar(Fatura $fatura): void
    {
        if ($fatura->gateway_id === null) {
            return;
        }

        $this->verificar($this->http()->delete("/payments/{$fatura->gateway_id}"), 'cancelar a cobrança');
    }

    private function criarCliente(Loja $loja): string
    {
        if (blank($loja->cnpj)) {
            throw new FalhaGateway('A loja não tem CNPJ cadastrado, e o Asaas precisa dele para cobrar.');
        }

        $admin = $loja->administradoresAtivos()->orderBy('id')->first();

        $resposta = $this->verificar($this->http()->post('/customers', [
            'name' => $loja->razao_social ?: $loja->nome,
            'cpfCnpj' => $loja->cnpj,
            'email' => $admin?->email,
            'externalReference' => "loja-{$loja->id}",
            'notificationDisabled' => false,
        ]), 'cadastrar a loja');

        return $resposta['id'];
    }

    private function http(): PendingRequest
    {
        if (blank($this->chave)) {
            throw new FalhaGateway('Falta a chave do Asaas (ASAAS_API_KEY) no .env.');
        }

        return Http::baseUrl(rtrim($this->url, '/'))
            ->withHeaders(['access_token' => $this->chave, 'User-Agent' => 'Alinhavo/1.0'])
            ->acceptJson()
            ->timeout(20)
            ->retry(2, 500, throw: false);
    }

    /**
     * @return array<string, mixed>
     */
    private function verificar(Response $resposta, string $acao): array
    {
        if ($resposta->successful()) {
            $dados = $resposta->json() ?? [];
            if (empty($dados['id'])) {
                throw new FalhaGateway("O Asaas respondeu sem o identificador ao {$acao}.");
            }

            return $dados;
        }

        $erro = collect($resposta->json('errors', []))->pluck('description')->filter()->implode(' ');

        throw new FalhaGateway("O Asaas não conseguiu {$acao}: ".($erro ?: "HTTP {$resposta->status()}"));
    }
}
