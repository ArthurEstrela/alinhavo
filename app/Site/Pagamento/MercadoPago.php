<?php

namespace App\Site\Pagamento;

use App\Models\Loja;
use App\Models\Pedido;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Mercado Pago, Checkout Transparente (/v1/payments), com o Access Token da conta da
 * própria loja: o dinheiro vai direto para ela.
 */
class MercadoPago implements GatewayPagamento
{
    private function http(Loja $loja): PendingRequest
    {
        if (blank($loja->mp_access_token)) {
            throw new FalhaPagamento('A loja ainda não ligou a conta do Mercado Pago.');
        }

        return Http::baseUrl('https://api.mercadopago.com')
            ->withToken($loja->mp_access_token)
            ->acceptJson()
            ->timeout(20);
    }

    public function pix(Loja $loja, Pedido $pedido, Carbon $expira): RespostaPagamento
    {
        return $this->criar($loja, $pedido, [
            'payment_method_id' => 'pix',
            'date_of_expiration' => $expira->copy()->setTimezone('America/Sao_Paulo')->format('Y-m-d\TH:i:s.vP'),
            'payer' => $this->pagador($pedido),
        ]);
    }

    public function cartao(Loja $loja, Pedido $pedido, array $cartao): RespostaPagamento
    {
        return $this->criar($loja, $pedido, [
            'token' => $cartao['token'],
            'payment_method_id' => $cartao['payment_method_id'],
            'issuer_id' => $cartao['issuer_id'] ?? null,
            'installments' => (int) $cartao['installments'],
            'payer' => [
                ...$this->pagador($pedido),
                'email' => $cartao['payer']['email'] ?? $pedido->email,
            ],
        ]);
    }

    public function consultar(Loja $loja, string $id): RespostaPagamento
    {
        return $this->resposta($this->verificar($this->http($loja)->get("/v1/payments/{$id}")));
    }

    public function cancelar(Loja $loja, string $id): void
    {
        $this->verificar($this->http($loja)->put("/v1/payments/{$id}", ['status' => 'cancelled']));
    }

    public function estornar(Loja $loja, string $id): void
    {
        $r = $this->http($loja)->withHeaders(['X-Idempotency-Key' => "estorno-{$id}"])->post("/v1/payments/{$id}/refunds");
        if (! $r->successful()) {
            $this->verificar($r);
        }
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    private function criar(Loja $loja, Pedido $pedido, array $dados): RespostaPagamento
    {
        $corpo = [
            ...$dados,
            // Valor sempre do pedido, calculado no servidor.
            'transaction_amount' => round((float) $pedido->total, 2),
            'description' => "{$loja->nome} – pedido {$pedido->numeroFormatado()}",
            'external_reference' => "pedido-{$pedido->id}",
            'statement_descriptor' => Str::limit(Str::upper(Str::ascii($loja->nome)), 13, ''),
        ];

        // O Mercado Pago só aceita aviso em endereço público com HTTPS.
        $aviso = rtrim((string) config('app.url'), '/').'/webhooks/mercadopago/'.$loja->id;
        if (str_starts_with($aviso, 'https://')) {
            $corpo['notification_url'] = $aviso;
        }

        $resposta = $this->http($loja)
            ->withHeaders(['X-Idempotency-Key' => "pedido-{$pedido->id}-".md5(json_encode($dados))])
            ->post('/v1/payments', $corpo);

        return $this->resposta($this->verificar($resposta));
    }

    /**
     * @return array<string, mixed>
     */
    private function pagador(Pedido $pedido): array
    {
        $nomes = explode(' ', trim($pedido->nome), 2);

        return [
            'email' => $pedido->email,
            'first_name' => $nomes[0],
            'last_name' => $nomes[1] ?? '',
            'identification' => ['type' => 'CPF', 'number' => $pedido->cpf],
        ];
    }

    /**
     * @param  array<string, mixed>  $p
     */
    private function resposta(array $p): RespostaPagamento
    {
        $pix = $p['point_of_interaction']['transaction_data'] ?? [];

        return new RespostaPagamento(
            (string) $p['id'],
            (string) ($p['status'] ?? 'pending'),
            $p['status_detail'] ?? null,
            $p['external_reference'] ?? null,
            $pix['qr_code'] ?? null,
            $pix['qr_code_base64'] ?? null,
            isset($p['installments']) ? (int) $p['installments'] : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function verificar(Response $r): array
    {
        if ($r->successful() && isset($r->json()['id'])) {
            return $r->json();
        }
        if ($r->status() === 401) {
            throw new FalhaPagamento('As credenciais do Mercado Pago da loja estão erradas.');
        }

        $causa = collect($r->json('cause', []))->pluck('description')->filter()->implode(' ');

        throw new FalhaPagamento('O Mercado Pago recusou: '.($causa ?: ($r->json('message') ?: "HTTP {$r->status()}")));
    }
}
