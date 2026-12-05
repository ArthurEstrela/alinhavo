<?php

namespace App\Vendas;

use App\Enums\TipoMovimentacao;
use App\Estoque\Estoque;
use App\Fiscal\Nfce\EmitirNfce;
use App\Fiscal\Nfce\NfceInvalida;
use App\Models\User;
use App\Models\Vale;
use App\Models\Venda;
use Illuminate\Support\Facades\DB;

/**
 * RF48 e RF27: só o administrador cancela; as peças voltam para o estoque.
 */
class CancelarVenda
{
    public function __construct(private Estoque $estoque, private EmitirNfce $nfce) {}

    public function executar(Venda $venda, User $administrador, string $motivo): void
    {
        if ($venda->cancelada()) {
            throw new VendaInvalida('Esta venda já foi cancelada.');
        }
        if ($venda->trocas()->exists()) {
            throw new VendaInvalida('Esta venda já teve troca ou devolução: não dá para cancelar. Faça a devolução das peças que faltam.');
        }
        if ($venda->canal === 'site') {
            throw new VendaInvalida('Venda do site: cancele pelo pedido, que devolve o pagamento e as peças.');
        }

        // RF75: com NFC-e autorizada, primeiro cancela na SEFAZ (prazo de 30 minutos, em geral).
        if ($nota = $venda->nota()->first()) {
            try {
                $this->nfce->cancelar($nota, "Venda cancelada: {$motivo}");
            } catch (NfceInvalida $e) {
                throw new VendaInvalida($e->getMessage());
            }
        }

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

            // Vale-troca usado nesta venda: o saldo volta.
            foreach ($venda->pagamentos()->whereNotNull('vale_id')->get() as $p) {
                $vale = Vale::lockForUpdate()->find($p->vale_id);
                $vale?->update(['saldo' => Centavos::reais(Centavos::de($vale->saldo) + Centavos::de($p->valor))]);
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
