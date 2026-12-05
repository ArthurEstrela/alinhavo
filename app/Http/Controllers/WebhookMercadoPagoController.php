<?php

namespace App\Http\Controllers;

use App\Models\Loja;
use App\Models\Pedido;
use App\Site\Pagamento\GatewayPagamento;
use App\Site\SituacaoPedido;
use App\Support\LojaAtual;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Aviso de pagamento do Mercado Pago (um endereço por loja). O aviso só diz "mudou o
 * pagamento X": a situação de verdade vem da consulta com o token da loja, então um
 * aviso falso não aprova pedido nenhum.
 */
class WebhookMercadoPagoController extends Controller
{
    public function __invoke(Request $request, Loja $loja, GatewayPagamento $gateway, SituacaoPedido $situacao, LojaAtual $lojaAtual): JsonResponse
    {
        $tipo = $request->input('type') ?? $request->query('topic') ?? $request->query('type');
        $id = $request->input('data.id') ?? $request->query('data_id') ?? $request->query('id');

        if (! in_array($tipo, ['payment', 'payment.updated', 'payment.created'], true) || ! is_scalar($id) || $id === '') {
            return response()->json(['ok' => true, 'ignorado' => true]);
        }

        try {
            $lojaAtual->comLoja($loja->id, function () use ($loja, $id, $gateway, $situacao) {
                $r = $gateway->consultar($loja, (string) $id);
                if (! preg_match('/^pedido-(\d+)$/', (string) $r->externalReference, $m)) {
                    return;
                }
                $pedido = Pedido::with('itens')->find((int) $m[1]); // escopo da loja: pedido de outra loja não aparece
                if ($pedido !== null) {
                    $situacao->aplicar($pedido, $r);
                }
            });
        } catch (Throwable $e) {
            Log::warning("Aviso do Mercado Pago (loja {$loja->id}, pagamento {$id}): {$e->getMessage()}");

            return response()->json(['ok' => false], 500); // o Mercado Pago tenta de novo
        }

        return response()->json(['ok' => true]);
    }
}
