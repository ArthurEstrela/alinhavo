<?php

namespace App\Vendas;

use App\Caixa\CaixaInvalido;
use App\Caixa\ControleCaixa;
use App\Enums\FormaPagamento;
use App\Enums\TipoMovimentacao;
use App\Estoque\Estoque;
use App\Fiscal\Nfce\EmitirNfce;
use App\Fiscal\Nfce\NfceInvalida;
use App\Models\Caixa;
use App\Models\Loja;
use App\Models\User;
use App\Models\Vale;
use App\Models\Venda;
use Illuminate\Support\Facades\DB;

/**
 * RF48 e RF27: só o administrador cancela; as peças voltam para o estoque.
 */
class CancelarVenda
{
    public function __construct(private Estoque $estoque, private EmitirNfce $nfce, private ControleCaixa $caixa) {}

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

        // Venda de um caixa já fechado: o dinheiro volta ao cliente da gaveta de hoje.
        // (No caixa ainda aberto, a venda cancelada simplesmente sai das contas.)
        $devolver = $this->dinheiroADevolver($venda);
        if ($devolver > 0) {
            $aberto = $this->caixa->aberto();
            if ($aberto === null) {
                throw new VendaInvalida('Abra o caixa: os '.Centavos::formatar($devolver).' em dinheiro desta venda saem da gaveta de hoje.');
            }
            $naGaveta = $this->caixa->resumo($aberto)['esperado']['dinheiro'];
            if ($devolver > $naGaveta) {
                throw new VendaInvalida('A gaveta não tem '.Centavos::formatar($devolver).' para devolver (pelas contas, tem '.Centavos::formatar($naGaveta).'). Faça um suprimento antes.');
            }
        }

        // RF75: com NFC-e autorizada, primeiro cancela na SEFAZ (prazo de 30 minutos, em geral).
        if ($nota = $venda->nota()->first()) {
            try {
                $this->nfce->cancelar($nota, "Venda cancelada: {$motivo}");
            } catch (NfceInvalida $e) {
                throw new VendaInvalida($e->getMessage());
            }
        }

        DB::transaction(function () use ($venda, $administrador, $motivo, $devolver) {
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

            if ($devolver > 0) {
                try {
                    $this->caixa->movimentar($administrador, 'devolucao', $devolver, "Venda {$venda->numeroFormatado()} cancelada", $venda);
                } catch (CaixaInvalido $e) {
                    throw new VendaInvalida($e->getMessage());
                }
            }

            $venda->update([
                'situacao' => 'cancelada',
                'cancelada_em' => now(),
                'cancelada_por' => $administrador->id,
                'motivo_cancelamento' => $motivo,
            ]);
        });
    }

    /** Dinheiro (espécie) desta venda que sai da gaveta atual, se o controle de caixa estiver ligado. */
    private function dinheiroADevolver(Venda $venda): int
    {
        if (! Loja::whereKey($venda->loja_id)->value('controle_caixa')) {
            return 0;
        }
        if ($venda->caixa_id !== null && Caixa::whereKey($venda->caixa_id)->emAberto()->exists()) {
            return 0;
        }

        return Centavos::de($venda->pagamentos()->where('forma', FormaPagamento::Dinheiro)->sum('valor'));
    }
}
