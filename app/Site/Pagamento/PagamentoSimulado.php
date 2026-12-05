<?php

namespace App\Site\Pagamento;

use App\Models\Loja;
use App\Models\Pedido;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Pagamento de mentira para desenvolvimento e demonstração. O Pix fica pendente até
 * alguém usar "Simular pagamento" na página do pedido; cartão terminado em 0002 é recusado.
 */
class PagamentoSimulado implements GatewayPagamento
{
    public static function aprovar(string $id): void
    {
        Cache::put("pagamento-simulado:{$id}", 'approved', now()->addDay());
    }

    public function pix(Loja $loja, Pedido $pedido, Carbon $expira): RespostaPagamento
    {
        $id = 'SIM-'.$pedido->id.'-'.random_int(1000, 9999);
        Cache::put("pagamento-simulado:{$id}", 'pending', now()->addDay());

        return new RespostaPagamento($id, 'pending', 'pending_waiting_transfer', "pedido-{$pedido->id}",
            '00020126580014BR.GOV.BCB.PIX0136SIMULADO-SEM-VALOR520400005303986540'.number_format((float) $pedido->total, 2, '.', '').'5802BR5913ALINHAVO TESTE6007ORIZONA62070503***6304ABCD',
            null); // sem imagem: a página desenha o QR a partir do código
    }

    public function cartao(Loja $loja, Pedido $pedido, array $cartao): RespostaPagamento
    {
        $id = 'SIM-'.$pedido->id.'-'.random_int(1000, 9999);
        $recusado = str_ends_with((string) ($cartao['token'] ?? ''), '0002');
        Cache::put("pagamento-simulado:{$id}", $recusado ? 'rejected' : 'approved', now()->addDay());

        return new RespostaPagamento($id, $recusado ? 'rejected' : 'approved', $recusado ? 'cc_rejected_insufficient_amount' : 'accredited',
            "pedido-{$pedido->id}", parcelas: (int) ($cartao['installments'] ?? 1));
    }

    public function consultar(Loja $loja, string $id): RespostaPagamento
    {
        return new RespostaPagamento($id, Cache::get("pagamento-simulado:{$id}", 'cancelled'));
    }

    public function cancelar(Loja $loja, string $id): void
    {
        Cache::put("pagamento-simulado:{$id}", 'cancelled', now()->addDay());
    }

    public function estornar(Loja $loja, string $id): void
    {
        Cache::put("pagamento-simulado:{$id}", 'refunded', now()->addDay());
    }
}
