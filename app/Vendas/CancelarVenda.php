<?php

namespace App\Vendas;

use App\Enums\TipoMovimentacao;
use App\Estoque\Estoque;
use App\Models\User;
use App\Models\Venda;
use Illuminate\Support\Facades\DB;

/**
 * RF48 e RF27: só o administrador cancela; as peças voltam para o estoque.
 */
class CancelarVenda
{
    public function __construct(private Estoque $estoque) {}

    public function executar(Venda $venda, User $administrador, string $motivo): void
    {
        DB::transaction(function () use ($venda, $administrador, $motivo) {
            $venda = Venda::query()->lockForUpdate()->findOrFail($venda->id);

            if ($venda->cancelada()) {
                throw new VendaInvalida('Esta venda já foi cancelada.');
            }

            foreach ($venda->itens()->get() as $item) {
                $this->estoque->movimentar(
                    $item->variacao_id, $item->quantidade, TipoMovimentacao::CancelamentoVenda,
                    "Venda {$venda->numeroFormatado()} cancelada: {$motivo}", $venda, $administrador->id,
                );
            }

            $venda->update([
                'situacao' => 'cancelada',
                'cancelada_em' => now(),
                'cancelada_por' => $administrador->id,
                'motivo_cancelamento' => $motivo,
            ]);
        });
    }
}
