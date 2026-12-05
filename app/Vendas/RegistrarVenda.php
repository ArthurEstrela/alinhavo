<?php

namespace App\Vendas;

use App\Enums\FormaPagamento;
use App\Enums\TipoMovimentacao;
use App\Estoque\Estoque;
use App\Estoque\EstoqueInsuficiente;
use App\Models\Caixa;
use App\Models\Cliente;
use App\Models\User;
use App\Models\Vale;
use App\Models\Variacao;
use App\Models\Venda;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Venda no balcão (RF41–RF51, RF26, RF30).
 *
 * Preço e custo vêm sempre do cadastro, nunca da tela. Tudo acontece numa
 * transação: se uma peça acabou no meio (o site vendeu, outro caixa vendeu),
 * a venda inteira volta e nada sai do estoque.
 */
class RegistrarVenda
{
    public function __construct(private Estoque $estoque) {}

    /**
     * @param  array<int, array{variacao_id: int, quantidade: int}>  $itens
     * @param  array<int, array{forma: string, valor: float|string, recebido?: float|string|null, parcelas?: int|null}>  $pagamentos
     */
    public function executar(
        User $operador,
        array $itens,
        array $pagamentos,
        int $desconto = 0,
        ?int $clienteId = null,
        ?int $vendedorId = null,
        ?string $observacao = null,
    ): Venda {
        $loja = $operador->loja;

        // Mesma peça lida duas vezes vira uma linha só.
        $quantidades = [];
        foreach ($itens as $item) {
            $quantidades[(int) $item['variacao_id']] = ($quantidades[(int) $item['variacao_id']] ?? 0) + (int) $item['quantidade'];
        }
        if ($quantidades === [] || min($quantidades) < 1) {
            throw new VendaInvalida('A venda não tem peças.');
        }

        $variacoes = Variacao::query()
            ->with('produto')
            ->whereIn('id', array_keys($quantidades))
            ->where('ativa', true)
            ->whereHas('produto', fn ($q) => $q->where('ativo', true))
            ->get()
            ->keyBy('id');

        if ($variacoes->count() !== count($quantidades)) {
            throw new VendaInvalida('Alguma peça não foi encontrada ou está inativa. Leia as peças de novo.');
        }

        $subtotal = 0;
        foreach ($quantidades as $id => $q) {
            $subtotal += Centavos::de($variacoes[$id]->produto->preco_venda) * $q;
        }

        // RF46: desconto do vendedor tem limite; o administrador não.
        if ($desconto < 0 || $desconto > $subtotal) {
            throw new VendaInvalida('Desconto inválido.');
        }
        if (! $operador->eAdministrador()) {
            $limite = (int) floor($subtotal * (float) $loja->desconto_maximo_vendedor / 100);
            if ($desconto > $limite) {
                throw new VendaInvalida('O desconto passa do limite do vendedor ('.rtrim(rtrim((string) $loja->desconto_maximo_vendedor, '0'), '.').'% = '.Centavos::formatar($limite).'). Chame o administrador.');
            }
        }
        $total = $subtotal - $desconto;

        [$linhasPagamento, $troco] = $this->conferirPagamentos($pagamentos, $total, (int) $loja->parcelas_maximas);

        if ($clienteId && ! Cliente::query()->whereKey($clienteId)->exists()) {
            throw new VendaInvalida('Cliente não encontrado.');
        }

        $vendedorId ??= $operador->id;
        if (! $loja->usuarios()->whereKey($vendedorId)->where('ativo', true)->exists()) {
            throw new VendaInvalida('Vendedor não encontrado.');
        }

        for ($tentativa = 1; ; $tentativa++) {
            try {
                return DB::transaction(function () use ($operador, $loja, $quantidades, $variacoes, $subtotal, $desconto, $total, $troco, $linhasPagamento, $clienteId, $vendedorId, $observacao) {
                    // Controle de caixa: a venda entra no caixa aberto. A leitura travada
                    // segura o fechamento até a venda terminar (e vendas não esperam umas pelas outras).
                    $caixaId = null;
                    if ($loja->controle_caixa) {
                        $caixaId = Caixa::emAberto()->sharedLock()->value('id');
                        if ($caixaId === null) {
                            throw new VendaInvalida('O caixa está fechado. Abra o caixa para vender.');
                        }
                    }

                    $venda = Venda::create([
                        'caixa_id' => $caixaId,
                        'numero' => (int) Venda::withoutGlobalScope('loja')->where('loja_id', $loja->id)->max('numero') + 1,
                        'cliente_id' => $clienteId,
                        'vendedor_id' => $vendedorId,
                        'registrada_por' => $operador->id,
                        'subtotal' => Centavos::reais($subtotal),
                        'desconto' => Centavos::reais($desconto),
                        'total' => Centavos::reais($total),
                        'troco' => Centavos::reais($troco),
                        'observacao' => $observacao,
                    ]);

                    foreach ($quantidades as $id => $q) {
                        $produto = $variacoes[$id]->produto;
                        $venda->itens()->create([
                            'variacao_id' => $id,
                            'quantidade' => $q,
                            'preco_unitario' => $produto->preco_venda,
                            'custo_unitario' => $produto->preco_custo,
                            'total' => Centavos::reais(Centavos::de($produto->preco_venda) * $q),
                        ]);

                        try {
                            $this->estoque->movimentar($id, -$q, TipoMovimentacao::Venda, "Venda {$venda->numeroFormatado()}", $venda, $operador->id);
                        } catch (EstoqueInsuficiente $e) {
                            $nome = trim($produto->nome.' '.$variacoes[$id]->descricao());
                            throw new VendaInvalida("Sem estoque de {$nome}: ".($e->disponivel === 0 ? 'acabou' : "só há {$e->disponivel}").'.');
                        }
                    }

                    $venda->pagamentos()->createMany($linhasPagamento);

                    // Vale-troca: baixa o saldo com o vale travado (dois caixas não usam o mesmo saldo).
                    foreach ($linhasPagamento as $p) {
                        if ($p['vale_id'] !== null) {
                            $vale = Vale::lockForUpdate()->findOrFail($p['vale_id']);
                            if (Centavos::de($vale->saldo) < Centavos::de($p['valor'])) {
                                throw new VendaInvalida("O vale-troca {$vale->codigo} não tem mais saldo para isso.");
                            }
                            $vale->update(['saldo' => Centavos::reais(Centavos::de($vale->saldo) - Centavos::de($p['valor']))]);
                        }
                    }

                    return $venda;
                });
            } catch (UniqueConstraintViolationException $e) {
                // Dois caixas fecharam venda no mesmo instante e pegaram o mesmo número.
                if ($tentativa >= 3) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Soma dos pagamentos = total. No dinheiro, o que o cliente entregou a mais vira troco.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     */
    private function conferirPagamentos(array $pagamentos, int $total, int $parcelasMaximas): array
    {
        $linhas = [];
        $soma = 0;
        $troco = 0;

        foreach ($pagamentos as $p) {
            $forma = FormaPagamento::tryFrom((string) ($p['forma'] ?? ''));
            $valor = Centavos::de($p['valor'] ?? 0);

            if (! $forma || $valor <= 0) {
                throw new VendaInvalida('Forma de pagamento ou valor inválido.');
            }

            $recebido = null;
            if ($forma === FormaPagamento::Dinheiro) {
                $recebido = isset($p['recebido']) && $p['recebido'] !== '' && $p['recebido'] !== null ? Centavos::de($p['recebido']) : $valor;
                if ($recebido < $valor) {
                    throw new VendaInvalida('O dinheiro recebido é menor que o valor pago em dinheiro.');
                }
                $troco += $recebido - $valor;
            }

            $valeId = null;
            if ($forma === FormaPagamento::Vale) {
                $vale = Vale::where('codigo', Vale::normalizar($p['vale'] ?? ''))->first(); // escopo da loja
                if ($vale === null) {
                    throw new VendaInvalida('Vale-troca não encontrado.');
                }
                $situacao = $vale->situacao();
                if ($situacao !== 'ativo') {
                    throw new VendaInvalida("O vale-troca {$vale->codigo} está ".($situacao === 'usado' ? 'sem saldo' : $situacao).'.');
                }
                if ($valor > Centavos::de($vale->saldo)) {
                    throw new VendaInvalida("O vale-troca {$vale->codigo} tem só ".Centavos::formatar(Centavos::de($vale->saldo)).'.');
                }
                $valeId = $vale->id;
            }

            $parcelas = $forma === FormaPagamento::Credito ? max(1, (int) ($p['parcelas'] ?? 1)) : 1;
            if ($parcelas > $parcelasMaximas) {
                throw new VendaInvalida("No crédito, no máximo {$parcelasMaximas}x.");
            }

            $soma += $valor;
            $linhas[] = [
                'forma' => $forma,
                'valor' => Centavos::reais($valor),
                'recebido' => $recebido !== null ? Centavos::reais($recebido) : null,
                'parcelas' => $parcelas,
                'vale_id' => $valeId,
            ];
        }

        if ($soma !== $total) {
            throw new VendaInvalida($soma < $total
                ? 'Falta receber '.Centavos::formatar($total - $soma).'.'
                : 'Os pagamentos passam do total em '.Centavos::formatar($soma - $total).'. No dinheiro, informe o valor recebido para calcular o troco.');
        }

        return [$linhas, $troco];
    }
}
