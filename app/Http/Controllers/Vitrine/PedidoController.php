<?php

namespace App\Http\Controllers\Vitrine;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Site\Catalogo;
use App\Site\Frete\ConfigFrete;
use App\Site\Pagamento\GatewayPagamento;
use App\Site\Pagamento\PagamentoSimulado;
use App\Site\SituacaoPedido;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Página do pedido para quem comprou (endereço secreto, sem login). */
class PedidoController extends Controller
{
    private function pedido(string $token): Pedido
    {
        return Pedido::where('token', $token)->with('itens')->firstOrFail();
    }

    public function show(Request $request, string $token): View
    {
        $pedido = $this->pedido($token);
        $loja = $request->attributes->get('loja');

        return view('vitrine.pedido', [
            'menu' => (new Catalogo($loja))->menu(),
            'pedido' => $pedido,
            'retirada' => ConfigFrete::de($loja)['retirada_texto'],
            'simulada' => config('alinhavo.site.integracoes') === 'simulada',
        ]);
    }

    /** A página do Pix pergunta a cada poucos segundos se já pagou. */
    public function situacao(Request $request, string $token, GatewayPagamento $gateway, SituacaoPedido $situacao): JsonResponse
    {
        $pedido = $this->pedido($token);

        // Sem esperar o aviso do Mercado Pago: consulta direto, no máximo a cada 10 s.
        if ($pedido->aguardandoPagamento() && $pedido->mp_pagamento_id && cache()->add("consulta-pedido:{$pedido->id}", 1, 10)) {
            rescue(fn () => $situacao->aplicar($pedido, $gateway->consultar($request->attributes->get('loja'), $pedido->mp_pagamento_id)), report: false);
            $pedido->refresh();
        }

        return response()->json(['situacao' => $pedido->situacao]);
    }

    public function simular(Request $request, string $token, GatewayPagamento $gateway, SituacaoPedido $situacao): RedirectResponse
    {
        abort_unless(config('alinhavo.site.integracoes') === 'simulada', 404);
        $pedido = $this->pedido($token);
        abort_unless($pedido->aguardandoPagamento() && $pedido->mp_pagamento_id, 409);

        PagamentoSimulado::aprovar($pedido->mp_pagamento_id);
        $situacao->aplicar($pedido, $gateway->consultar($request->attributes->get('loja'), $pedido->mp_pagamento_id));

        return back();
    }
}
