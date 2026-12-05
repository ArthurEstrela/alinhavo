<?php

namespace App\Site\Frete;

use App\Models\Loja;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Melhor Envio (API v2) com o token da conta da própria loja. Cota Correios PAC/SEDEX
 * e as transportadoras que a loja ativou no painel do Melhor Envio.
 */
class MelhorEnvio implements CotadorFrete
{
    public static function http(Loja $loja): PendingRequest
    {
        if (blank($loja->me_token)) {
            throw new FalhaFrete('A loja ainda não ligou a conta do Melhor Envio.');
        }

        $base = $loja->me_sandbox ? 'https://sandbox.melhorenvio.com.br/api/v2' : 'https://melhorenvio.com.br/api/v2';

        return Http::baseUrl($base)
            ->withToken($loja->me_token)
            ->withHeaders(['User-Agent' => 'Alinhavo ('.(config('alinhavo.termos.email') ?: 'contato@alinhavo.com.br').')'])
            ->acceptJson()
            ->timeout(12);
    }

    public function cotar(Loja $loja, string $cepOrigem, string $cepDestino, array $volumes): array
    {
        $resposta = self::http($loja)->post('/me/shipment/calculate', [
            'from' => ['postal_code' => $cepOrigem],
            'to' => ['postal_code' => $cepDestino],
            'products' => array_map(fn ($v) => [
                'id' => (string) $v['id'],
                'width' => $v['largura'],
                'height' => $v['altura'],
                'length' => $v['comprimento'],
                'weight' => round($v['peso'] / 1000, 3), // kg
                'insurance_value' => round($v['valor'], 2),
                'quantity' => $v['quantidade'],
            ], $volumes),
            'options' => ['receipt' => false, 'own_hand' => false],
        ]);

        if (! $resposta->successful()) {
            throw new FalhaFrete($resposta->status() === 401 ? 'O token do Melhor Envio venceu ou está errado.' : 'Não foi possível calcular o frete agora.');
        }

        return collect($resposta->json())
            ->filter(fn ($s) => is_array($s) && empty($s['error']) && isset($s['id'], $s['custom_price']))
            ->map(fn ($s) => new OpcaoFrete(
                (int) $s['id'],
                (string) $s['name'],
                (string) ($s['company']['name'] ?? ''),
                (float) $s['custom_price'],
                isset($s['custom_delivery_time']) ? (int) $s['custom_delivery_time'] : null,
            ))
            ->sortBy('preco')->values()->all();
    }
}
