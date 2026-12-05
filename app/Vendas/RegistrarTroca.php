<?php

namespace App\Vendas;

use App\Caixa\CaixaInvalido;
use App\Caixa\ControleCaixa;
use App\Enums\TipoMovimentacao;
use App\Estoque\Estoque;
use App\Models\Loja;
use App\Models\Troca;
use App\Models\TrocaItem;
use App\Models\User;
use App\Models\Vale;
use App\Models\Venda;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Troca ou devolução no balcão: as peças voltam ao estoque e o cliente leva um
 * vale-troca (padrão) ou, com o administrador, o dinheiro de volta.
 */
class RegistrarTroca
{
    public function __construct(private Estoque $estoque, private ControleCaixa $caixa) {}

    /**
     * @param  array<int|string, int|string>  $quantidades  venda_item_id => quantidade
     *
     * @throws VendaInvalida
     */
    public function executar(Venda $venda, User $usuario, array $quantidades, string $destino, string $motivo, ?string $observacao = null): Troca
    {
        $loja = Loja::findOrFail($venda->loja_id);

        if ($venda->cancelada()) {
            throw new VendaInvalida('Esta venda foi cancelada.');
        }
        if ($venda->canal === 'site') {
            throw new VendaInvalida('Venda do site: a devolução é feita pelo pedido, que devolve o pagamento.');
        }
        if (! array_key_exists($motivo, Troca::MOTIVOS)) {
            throw new VendaInvalida('Escolha o motivo.');
        }
        if (! in_array($destino, ['vale', 'dinheiro'], true)) {
            throw new VendaInvalida('Escolha vale-troca ou dinheiro.');
        }
        if ($destino === 'dinheiro' && ! $usuario->eAdministrador()) {
            throw new VendaInvalida('Só o administrador devolve em dinheiro. Para o vendedor, gere um vale-troca.');
        }
        if (! $usuario->eAdministrador() && $venda->created_at->lt(now()->subDays($loja->prazo_troca_dias)->startOfDay())) {
            throw new VendaInvalida("Passou o prazo de troca da loja ({$loja->prazo_troca_dias} dias). Chame o administrador.");
        }

        $quantidades = array_filter(array_map('intval', $quantidades), fn ($q) => $q > 0);
        if ($quantidades === []) {
            throw new VendaInvalida('Escolha pelo menos uma peça.');
        }

        for ($tentativa = 1; ; $tentativa++) {
            try {
                return DB::transaction(function () use ($venda, $loja, $usuario, $quantidades, $destino, $motivo, $observacao) {
                    $venda = Venda::with('itens.variacao.produto')->lockForUpdate()->findOrFail($venda->id);
                    $jaDevolvido = TrocaItem::whereIn('venda_item_id', $venda->itens->pluck('id'))
                        ->selectRaw('venda_item_id, SUM(quantidade) as q')->groupBy('venda_item_id')->pluck('q', 'venda_item_id');

                    // Desconto da venda repartido pelas peças: devolve o que o cliente pagou de verdade.
                    $subtotal = Centavos::de($venda->subtotal);
                    $desconto = Centavos::de($venda->desconto);

                    $linhas = [];
                    $total = 0;
                    foreach ($quantidades as $itemId => $q) {
                        $item = $venda->itens->firstWhere('id', (int) $itemId);
                        if ($item === null) {
                            throw new VendaInvalida('Peça que não é desta venda.');
                        }
                        $resta = $item->quantidade - (int) ($jaDevolvido[$item->id] ?? 0);
                        $nome = trim($item->variacao->produto->nome.' '.$item->variacao->descricao());
                        if ($q > $resta) {
                            throw new VendaInvalida($resta === 0 ? "{$nome} já foi devolvida." : "Dá para devolver no máximo {$resta} de {$nome}.");
                        }
                        $preco = Centavos::de($item->preco_unitario);
                        $unitario = $subtotal > 0 ? (int) round($preco - $desconto * $preco / $subtotal) : $preco;
                        $linhas[] = [$item, $q, $unitario];
                        $total += $unitario * $q;
                    }

                    $troca = Troca::create([
                        'numero' => (int) Troca::withoutGlobalScope('loja')->where('loja_id', $loja->id)->max('numero') + 1,
                        'venda_id' => $venda->id,
                        'cliente_id' => $venda->cliente_id,
                        'user_id' => $usuario->id,
                        'destino' => $destino,
                        'motivo' => $motivo,
                        'observacao' => $observacao,
                        'valor' => Centavos::reais($total),
                    ]);

                    foreach ($linhas as [$item, $q, $unitario]) {
                        $troca->itens()->create([
                            'venda_item_id' => $item->id,
                            'variacao_id' => $item->variacao_id,
                            'quantidade' => $q,
                            'valor_unitario' => Centavos::reais($unitario),
                            'total' => Centavos::reais($unitario * $q),
                        ]);
                        $this->estoque->movimentar($item->variacao_id, $q, TipoMovimentacao::Troca, "Troca {$troca->numeroFormatado()} da venda {$venda->numeroFormatado()}", $troca, $usuario->id);
                    }

                    // Dinheiro de volta sai da gaveta: entra no caixa como devolução.
                    if ($destino === 'dinheiro' && $loja->controle_caixa) {
                        try {
                            $this->caixa->movimentar($usuario, 'devolucao', $total, "Troca {$troca->numeroFormatado()} da venda {$venda->numeroFormatado()}", $troca);
                        } catch (CaixaInvalido $e) {
                            throw new VendaInvalida($e->getMessage());
                        }
                    }

                    if ($destino === 'vale') {
                        Vale::create([
                            'codigo' => Vale::novoCodigo($loja->id),
                            'troca_id' => $troca->id,
                            'cliente_id' => $venda->cliente_id,
                            'valor' => Centavos::reais($total),
                            'saldo' => Centavos::reais($total),
                            'validade' => now()->addDays($loja->validade_vale_dias)->toDateString(),
                        ]);
                    }

                    return $troca->load('vale', 'itens');
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($tentativa >= 3) {
                    throw $e;
                }
            }
        }
    }
}
