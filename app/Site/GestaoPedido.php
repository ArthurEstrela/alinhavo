<?php

namespace App\Site;

use App\Models\Loja;
use App\Models\Pedido;
use App\Models\User;
use App\Site\Frete\EmissorEtiqueta;
use App\Site\Frete\FalhaFrete;
use App\Site\Pagamento\FalhaPagamento;
use App\Site\Pagamento\GatewayPagamento;

/**
 * RF74: o caminho do pedido na loja. Pago → em separação → enviado (com etiqueta e
 * rastreio) ou pronto para retirar → entregue. Cancelar devolve o dinheiro e as peças.
 */
class GestaoPedido
{
    public function __construct(
        private SituacaoPedido $situacao,
        private GatewayPagamento $gateway,
        private EmissorEtiqueta $etiquetas,
    ) {}

    public function separar(Pedido $pedido, User $quem): void
    {
        $this->exigir($pedido, ['pago']);
        $pedido->update(['situacao' => 'em_separacao']);
        $pedido->registrar('em_separacao', null, $quem->id);
    }

    /** @throws PedidoInvalido */
    public function gerarEtiqueta(Loja $loja, Pedido $pedido, User $quem): void
    {
        $this->exigir($pedido, ['pago', 'em_separacao']);
        if ($pedido->entrega !== 'envio' || ! $pedido->frete_servico) {
            throw new PedidoInvalido('Este pedido é para retirar na loja.');
        }
        if ($pedido->etiqueta_id) {
            throw new PedidoInvalido('A etiqueta já foi gerada.');
        }

        try {
            $etiqueta = $this->etiquetas->gerar($loja, $pedido);
        } catch (FalhaFrete $e) {
            throw new PedidoInvalido($e->getMessage());
        }

        $pedido->update(['etiqueta_id' => $etiqueta['id'], 'etiqueta_url' => $etiqueta['url'], 'situacao' => 'em_separacao']);
        $pedido->registrar('em_separacao', 'Etiqueta gerada no Melhor Envio', $quem->id);
    }

    /** @throws PedidoInvalido */
    public function enviar(Loja $loja, Pedido $pedido, User $quem, ?string $rastreio = null): void
    {
        $this->exigir($pedido, ['pago', 'em_separacao']);
        if ($pedido->entrega !== 'envio') {
            throw new PedidoInvalido('Este pedido é para retirar na loja.');
        }

        $rastreio = $rastreio ? strtoupper(preg_replace('/\s+/', '', $rastreio)) : null;
        if (! $rastreio && $pedido->etiqueta_id) {
            $rastreio = rescue(fn () => $this->etiquetas->rastreio($loja, $pedido->etiqueta_id), null, false);
        }

        $pedido->update(['situacao' => 'enviado', 'enviado_em' => now(), 'rastreio' => $rastreio]);
        $pedido->registrar('enviado', $rastreio ? "Rastreio {$rastreio}" : null, $quem->id);
        AvisosDoPedido::cliente($pedido, 'enviado');
    }

    public function prontoParaRetirar(Pedido $pedido, User $quem): void
    {
        $this->exigir($pedido, ['pago', 'em_separacao']);
        if ($pedido->entrega !== 'retirada') {
            throw new PedidoInvalido('Este pedido é para enviar.');
        }
        $pedido->update(['situacao' => 'pronto_retirada']);
        $pedido->registrar('pronto_retirada', null, $quem->id);
        AvisosDoPedido::cliente($pedido, 'pronto_retirada');
    }

    public function entregue(Pedido $pedido, User $quem): void
    {
        $this->exigir($pedido, ['enviado', 'pronto_retirada']);
        $pedido->update(['situacao' => 'entregue', 'entregue_em' => now()]);
        $pedido->registrar('entregue', $pedido->entrega === 'retirada' ? 'Retirado na loja' : null, $quem->id);
    }

    /**
     * Cancela ou registra a devolução: devolve o pagamento no Mercado Pago (se pago) e as peças ao estoque.
     *
     * @throws PedidoInvalido
     */
    public function cancelar(Loja $loja, Pedido $pedido, User $quem, string $motivo): void
    {
        if (in_array($pedido->situacao, ['cancelado', 'expirado'], true)) {
            throw new PedidoInvalido('Este pedido já foi cancelado.');
        }

        try {
            if ($pedido->aguardandoPagamento() && $pedido->mp_pagamento_id) {
                $this->gateway->cancelar($loja, $pedido->mp_pagamento_id);
            } elseif ($pedido->pago_em && $pedido->mp_pagamento_id && ! $pedido->estornado) {
                $this->gateway->estornar($loja, $pedido->mp_pagamento_id);
                $pedido->update(['estornado' => true]);
                $pedido->registrar($pedido->situacao, 'Valor devolvido ao cliente pelo Mercado Pago', $quem->id);
            }
        } catch (FalhaPagamento $e) {
            throw new PedidoInvalido('Não foi possível devolver o pagamento: '.$e->getMessage().' Nada foi cancelado.');
        }

        $this->situacao->cancelar($pedido, $motivo, 'cancelado', $quem->id);
    }

    /**
     * @param  array<int, string>  $situacoes
     */
    private function exigir(Pedido $pedido, array $situacoes): void
    {
        if (! in_array($pedido->situacao, $situacoes, true)) {
            throw new PedidoInvalido('Este pedido está "'.$pedido->rotuloSituacao().'": essa ação não vale agora.');
        }
    }
}
