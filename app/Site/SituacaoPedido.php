<?php

namespace App\Site;

use App\Enums\FormaPagamento;
use App\Enums\TipoMovimentacao;
use App\Estoque\Estoque;
use App\Models\Loja;
use App\Models\Pedido;
use App\Models\Venda;
use App\Site\Pagamento\GatewayPagamento;
use App\Site\Pagamento\RespostaPagamento;
use App\Support\LojaAtual;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * O que acontece com o pedido conforme o pagamento: pago vira venda do canal "site"
 * (RF58, as peças já saíram do estoque na reserva); recusado, cancelado ou vencido
 * devolve as peças (RF59, RF60).
 */
class SituacaoPedido
{
    public function __construct(private Estoque $estoque, private GatewayPagamento $gateway) {}

    public function aplicar(Pedido $pedido, RespostaPagamento $r, bool $avisar = true): void
    {
        $pedido->update(['mp_pagamento_id' => $r->id, 'mp_status' => $r->status, 'mp_detalhe' => $r->detalhe]);

        if ($r->aprovado()) {
            $this->confirmar($pedido, $r->parcelas);
        } elseif ($r->recusado() && $pedido->aguardandoPagamento()) {
            $this->cancelar($pedido, 'Pagamento '.($r->status === 'rejected' ? 'recusado' : 'cancelado').' pelo Mercado Pago', 'cancelado', avisar: $avisar);
        } elseif (in_array($r->status, ['refunded', 'charged_back'], true) && ! in_array($pedido->situacao, ['cancelado', 'expirado'], true)) {
            $pedido->registrar($pedido->situacao, $r->status === 'refunded' ? 'O Mercado Pago avisou que o pagamento foi devolvido.' : 'O cliente contestou a compra no cartão (chargeback).');
        } elseif ($r->status === 'in_process' && $pedido->aguardandoPagamento()) {
            // Cartão em análise: o Mercado Pago responde em até 2 dias.
            $pedido->update(['reserva_ate' => now()->addDays(3)]);
        }
    }

    public function confirmar(Pedido $pedido, ?int $parcelas = null): void
    {
        $confirmou = DB::transaction(function () use ($pedido, $parcelas) {
            $pedido = Pedido::whereKey($pedido->id)->lockForUpdate()->first();
            if ($pedido->venda_id !== null || ! in_array($pedido->situacao, ['aguardando_pagamento', 'expirado', 'cancelado'], true)) {
                return false;
            }

            // Pagou depois de vencer a reserva: as peças precisam voltar a sair do estoque.
            if (! $pedido->aguardandoPagamento()) {
                foreach ($pedido->itens as $item) {
                    $this->estoque->movimentar($item->variacao_id, -$item->quantidade, TipoMovimentacao::VendaSite, "Pedido {$pedido->numeroFormatado()} pago depois do prazo", $pedido);
                }
            }

            $venda = $this->criarVenda($pedido, $parcelas);
            $pedido->update(['situacao' => 'pago', 'pago_em' => now(), 'venda_id' => $venda->id, 'parcelas' => $parcelas ?? $pedido->parcelas, 'cancelado_em' => null, 'motivo_cancelamento' => null]);
            $pedido->registrar('pago', $pedido->forma_pagamento === 'pix' ? 'Pix confirmado' : 'Cartão aprovado');

            return true;
        });

        if ($confirmou) {
            $pedido->refresh();
            AvisosDoPedido::cliente($pedido, 'pago');
            AvisosDoPedido::lojaPedidoPago($pedido);
        }
    }

    public function cancelar(Pedido $pedido, string $motivo, string $situacao = 'cancelado', ?int $usuarioId = null, bool $avisar = true): void
    {
        $cancelou = DB::transaction(function () use ($pedido, $motivo, $situacao, $usuarioId) {
            $pedido = Pedido::whereKey($pedido->id)->lockForUpdate()->first();
            if (in_array($pedido->situacao, ['cancelado', 'expirado'], true)) {
                return false;
            }

            foreach ($pedido->itens as $item) {
                $this->estoque->movimentar($item->variacao_id, $item->quantidade, TipoMovimentacao::CancelamentoSite, "Pedido {$pedido->numeroFormatado()}: {$motivo}", $pedido, $usuarioId);
            }

            if ($pedido->venda_id) {
                Venda::whereKey($pedido->venda_id)->update(['situacao' => 'cancelada', 'cancelada_em' => now(), 'cancelada_por' => $usuarioId, 'motivo_cancelamento' => $motivo]);
            }

            $pedido->update(['situacao' => $situacao, 'cancelado_em' => now(), 'motivo_cancelamento' => $motivo]);
            $pedido->registrar($situacao, $motivo, $usuarioId);

            return true;
        });

        if ($cancelou && $avisar) {
            AvisosDoPedido::cliente($pedido->refresh(), $situacao);
        }
    }

    /**
     * Rotina: Pix que não foi pago no prazo. Antes de devolver as peças, pergunta ao
     * Mercado Pago (o aviso pode ter se perdido).
     */
    public function expirarVencidos(): int
    {
        $expirados = 0;

        Pedido::withoutGlobalScope('loja')->with('itens')
            ->where('situacao', 'aguardando_pagamento')->where('reserva_ate', '<', now())
            ->get()->each(function (Pedido $pedido) use (&$expirados) {
                $loja = Loja::find($pedido->loja_id);
                app(LojaAtual::class)->comLoja($loja->id, function () use ($pedido, $loja, &$expirados) {
                    try {
                        if ($pedido->mp_pagamento_id) {
                            $r = $this->gateway->consultar($loja, $pedido->mp_pagamento_id);
                            if ($r->aprovado()) {
                                $this->aplicar($pedido, $r);

                                return;
                            }
                            $this->gateway->cancelar($loja, $pedido->mp_pagamento_id);
                        }
                    } catch (Throwable $e) {
                        Log::warning("Pedido {$pedido->id}: não consegui consultar/cancelar no Mercado Pago: {$e->getMessage()}");
                    }

                    $this->cancelar($pedido, 'O pagamento não foi feito no prazo', 'expirado');
                    $expirados++;
                });
            });

        return $expirados;
    }

    private function criarVenda(Pedido $pedido, ?int $parcelas): Venda
    {
        for ($tentativa = 1; ; $tentativa++) {
            try {
                return DB::transaction(function () use ($pedido, $parcelas) {
                    $venda = Venda::create([
                        'numero' => (int) Venda::withoutGlobalScope('loja')->where('loja_id', $pedido->loja_id)->max('numero') + 1,
                        'canal' => 'site',
                        'cliente_id' => $pedido->cliente_id,
                        'vendedor_id' => null,
                        'registrada_por' => null,
                        'subtotal' => $pedido->subtotal,
                        'desconto' => 0,
                        'total' => $pedido->subtotal,
                        'troco' => 0,
                        'observacao' => "Pedido do site {$pedido->numeroFormatado()}".((float) $pedido->frete > 0 ? ' · frete R$ '.number_format((float) $pedido->frete, 2, ',', '.') : ''),
                    ]);

                    foreach ($pedido->itens as $item) {
                        $venda->itens()->create([
                            'variacao_id' => $item->variacao_id,
                            'quantidade' => $item->quantidade,
                            'preco_unitario' => $item->preco_unitario,
                            'custo_unitario' => $item->custo_unitario,
                            'total' => $item->total,
                        ]);
                    }

                    $venda->pagamentos()->create([
                        'forma' => $pedido->forma_pagamento === 'pix' ? FormaPagamento::Pix : FormaPagamento::Credito,
                        'valor' => $pedido->subtotal,
                        'parcelas' => $pedido->forma_pagamento === 'pix' ? 1 : ($parcelas ?? $pedido->parcelas),
                    ]);

                    return $venda;
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($tentativa >= 3) {
                    throw $e;
                }
            }
        }
    }
}
