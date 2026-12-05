<?php

namespace App\Plataforma;

use App\Models\EventoPlataforma;
use App\Models\Loja;
use App\Models\Operador;
use Illuminate\Support\Facades\DB;

/**
 * Suspende e reativa lojas. Loja suspensa: ninguém dela entra, e quem estiver
 * logado sai na próxima tela. Nenhum dado é apagado.
 */
class SituacaoLoja
{
    /**
     * @param  string  $por  "plataforma" (operador) ou "cobranca" (mensalidade vencida: volta sozinha quando pagar)
     */
    public function suspender(Loja $loja, string $motivo, ?Operador $operador = null, string $por = 'plataforma'): void
    {
        DB::transaction(function () use ($loja, $motivo, $operador, $por) {
            $loja->update(['ativa' => false, 'suspensa_em' => now(), 'motivo_suspensao' => $motivo, 'suspensa_por' => $por]);
            EventoPlataforma::registrar($loja, 'suspensa', $motivo, $operador);
        });
    }

    public function reativar(Loja $loja, ?Operador $operador = null, ?string $detalhe = null): void
    {
        DB::transaction(function () use ($loja, $operador, $detalhe) {
            $loja->update(['ativa' => true, 'suspensa_em' => null, 'motivo_suspensao' => null, 'suspensa_por' => null]);
            EventoPlataforma::registrar($loja, 'reativada', $detalhe, $operador);
        });
    }
}
