<?php

namespace App\Site;

use App\Enums\TipoMovimentacao;
use App\Estoque\Estoque;
use App\Models\Cliente;
use App\Models\Loja;
use App\Models\Pedido;
use App\Models\Variacao;
use App\Site\Frete\OpcaoFrete;
use App\Site\Pagamento\FalhaPagamento;
use App\Site\Pagamento\GatewayPagamento;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Fecha o pedido do site (RF68–RF71): confere o estoque de novo, reserva as peças
 * (saem do estoque na hora, RF59), liga ao cliente pelo CPF (RF69) e cobra no Mercado Pago.
 */
class FecharPedido
{
    public function __construct(private Estoque $estoque, private GatewayPagamento $gateway, private SituacaoPedido $situacao) {}

    /**
     * @param  array<string, mixed>  $dados  nome, cpf, email, telefone, forma, e o endereço quando é envio
     * @param  array<string, mixed>|null  $cartao  dados do Card Payment Brick
     *
     * @throws PedidoInvalido
     */
    public function executar(Loja $loja, Sacola $sacola, array $dados, OpcaoFrete $frete, ?array $cartao = null): Pedido
    {
        if ($sacola->linhas()->isEmpty()) {
            throw new PedidoInvalido('A sacola está vazia.');
        }
        $parcelas = $dados['forma'] === 'cartao' ? max(1, min((int) ($cartao['installments'] ?? 1), (int) $loja->parcelas_maximas)) : 1;
        if ($cartao !== null) {
            $cartao['installments'] = $parcelas;
        }

        $pedido = $this->reservar($loja, $sacola, $dados, $frete, $parcelas);

        try {
            $resposta = $dados['forma'] === 'pix'
                ? $this->gateway->pix($loja, $pedido, $pedido->reserva_ate)
                : $this->gateway->cartao($loja, $pedido, $cartao ?? []);
        } catch (FalhaPagamento $e) {
            $this->situacao->cancelar($pedido, 'Não foi possível criar o pagamento', avisar: false);
            throw new PedidoInvalido($e->getMessage());
        } catch (Throwable $e) {
            $this->situacao->cancelar($pedido, 'Erro ao falar com o Mercado Pago', avisar: false);
            report($e);
            throw new PedidoInvalido('Não foi possível falar com o Mercado Pago agora. Tente de novo em instantes.');
        }

        $pedido->update(['pix_copia_cola' => $resposta->pixCopiaCola, 'pix_qr_base64' => $resposta->pixQrBase64]);
        $this->situacao->aplicar($pedido, $resposta, avisar: false); // recusa na hora: a pessoa vê na tela
        $pedido->refresh();

        if ($pedido->situacao === 'cancelado') {
            throw new PedidoInvalido(self::motivoRecusa($resposta->detalhe));
        }

        $sacola->limpar();
        if ($pedido->aguardandoPagamento()) {
            AvisosDoPedido::cliente($pedido, 'recebido');
        }

        return $pedido;
    }

    private function reservar(Loja $loja, Sacola $sacola, array $dados, OpcaoFrete $frete, int $parcelas): Pedido
    {
        for ($tentativa = 1; ; $tentativa++) {
            try {
                return DB::transaction(function () use ($loja, $sacola, $dados, $frete, $parcelas) {
                    $linhas = $sacola->linhas();
                    $variacoes = Variacao::with('produto')->whereKey($linhas->pluck('variacao.id'))->lockForUpdate()->get()->keyBy('id');

                    $subtotal = 0;
                    foreach ($linhas as $l) {
                        $v = $variacoes[$l['variacao']->id] ?? null;
                        $nome = trim($l['variacao']->produto->nome.' '.$l['variacao']->descricao());
                        $disponivel = $v ? max(0, (int) $v->quantidade - (int) $loja->estoque_seguranca) : 0;
                        if (! $v || ! $v->ativa || ! $v->produto->ativo || ! $v->produto->exibir_no_site || $disponivel < $l['quantidade']) {
                            throw new PedidoInvalido($disponivel === 0 ? "{$nome} acabou." : "Só temos {$disponivel} de {$nome}.");
                        }
                        $subtotal += (int) round((float) $v->produto->preco_venda * 100) * $l['quantidade'];
                    }
                    $subtotal /= 100;

                    $endereco = $frete->servico === 0 ? array_fill_keys(['cep', 'logradouro', 'numero_endereco', 'complemento', 'bairro', 'cidade', 'uf'], null)
                        : collect($dados)->only(['cep', 'logradouro', 'numero_endereco', 'complemento', 'bairro', 'cidade', 'uf'])->all();

                    $pedido = Pedido::create([
                        'numero' => (int) Pedido::withoutGlobalScope('loja')->where('loja_id', $loja->id)->max('numero') + 1,
                        'token' => Str::random(40),
                        'cliente_id' => $this->cliente($dados)->id,
                        'situacao' => 'aguardando_pagamento',
                        'nome' => $dados['nome'],
                        'cpf' => $dados['cpf'],
                        'email' => Str::lower($dados['email']),
                        'telefone' => $dados['telefone'] ?? null,
                        'entrega' => $frete->servico === 0 ? 'retirada' : 'envio',
                        ...$endereco,
                        'frete_servico' => $frete->servico ?: null,
                        'frete_nome' => $frete->servico === 0 ? 'Retirar na loja' : trim("{$frete->empresa} {$frete->nome}"),
                        'frete_prazo' => $frete->prazo,
                        'subtotal' => $subtotal,
                        'frete' => $frete->preco,
                        'total' => round($subtotal + $frete->preco, 2),
                        'forma_pagamento' => $dados['forma'],
                        'parcelas' => $parcelas,
                        'reserva_ate' => now()->addMinutes($dados['forma'] === 'pix' ? (int) $loja->reserva_pix_minutos : 30),
                    ]);

                    foreach ($linhas as $l) {
                        $v = $variacoes[$l['variacao']->id];
                        $preco = (float) $v->produto->preco_venda;
                        $pedido->itens()->create([
                            'variacao_id' => $v->id,
                            'descricao' => trim($v->produto->nome.' '.($v->descricao() !== 'Única' ? $v->descricao() : '')),
                            'quantidade' => $l['quantidade'],
                            'preco_unitario' => $preco,
                            'custo_unitario' => $v->produto->preco_custo,
                            'total' => round($preco * $l['quantidade'], 2),
                        ]);
                        $this->estoque->movimentar($v, -$l['quantidade'], TipoMovimentacao::VendaSite, "Pedido do site {$pedido->numeroFormatado()} (reserva)", $pedido);
                    }

                    $pedido->registrar('aguardando_pagamento', $dados['forma'] === 'pix' ? 'Pedido feito: aguardando o Pix' : 'Pedido feito: cartão enviado ao Mercado Pago');

                    return $pedido->load('itens');
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($tentativa >= 3) {
                    throw $e;
                }
            }
        }
    }

    /** RF69: o mesmo cliente da loja física, achado pelo CPF. */
    private function cliente(array $dados): Cliente
    {
        $cliente = Cliente::identificados()->where('cpf', $dados['cpf'])->first();

        if ($cliente === null) {
            return Cliente::create([
                'nome' => $dados['nome'],
                'cpf' => $dados['cpf'],
                'telefone' => $dados['telefone'] ?? null,
                'email' => Str::lower($dados['email']),
            ]);
        }

        // Completa o que faltava, sem trocar o que a loja já tem.
        $cliente->fill(array_filter([
            'email' => $cliente->email ? null : Str::lower($dados['email']),
            'telefone' => $cliente->telefone ? null : ($dados['telefone'] ?? null),
        ]))->save();

        return $cliente;
    }

    public static function motivoRecusa(?string $detalhe): string
    {
        return match ($detalhe) {
            'cc_rejected_insufficient_amount' => 'O cartão não tem limite para essa compra.',
            'cc_rejected_bad_filled_security_code' => 'O código de segurança do cartão está errado.',
            'cc_rejected_bad_filled_date' => 'A validade do cartão está errada.',
            'cc_rejected_bad_filled_other', 'cc_rejected_bad_filled_card_number' => 'Confira os dados do cartão.',
            'cc_rejected_call_for_authorize' => 'O banco pediu para você autorizar a compra. Ligue para o banco e tente de novo.',
            'cc_rejected_card_disabled' => 'O cartão está bloqueado. Ligue para o banco ou use outro cartão.',
            'cc_rejected_duplicated_payment' => 'Esse pagamento já foi feito. Confira seu e-mail.',
            'cc_rejected_high_risk', 'cc_rejected_blacklist' => 'O pagamento foi recusado por segurança. Tente outro cartão ou o Pix.',
            'cc_rejected_max_attempts' => 'Muitas tentativas com esse cartão. Use outro cartão ou o Pix.',
            default => 'O pagamento foi recusado. Tente outro cartão ou pague com Pix.',
        };
    }
}
