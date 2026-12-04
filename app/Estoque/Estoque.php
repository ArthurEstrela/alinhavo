<?php

namespace App\Estoque;

use App\Enums\TipoMovimentacao;
use App\Models\Movimentacao;
use App\Models\Variacao;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Única porta de entrada para mudar saldo de estoque.
 *
 * A baixa é uma atualização condicional no banco ("só tira se tiver"), então
 * duas vendas da mesma última peça ao mesmo tempo (balcão e site) nunca deixam
 * o saldo negativo: a segunda recebe EstoqueInsuficiente (RF30).
 */
class Estoque
{
    /**
     * @param  int  $quantidade  positiva para entrar, negativa para sair
     */
    public function movimentar(
        Variacao|int $variacao,
        int $quantidade,
        TipoMovimentacao $tipo,
        ?string $motivo = null,
        ?Model $origem = null,
        ?int $usuarioId = null,
        ?string $lote = null,
        ?string $validade = null,
    ): Movimentacao {
        if ($quantidade === 0) {
            throw new InvalidArgumentException('A quantidade da movimentação não pode ser zero.');
        }

        $variacaoId = $variacao instanceof Variacao ? $variacao->id : $variacao;

        return DB::transaction(function () use ($variacaoId, $quantidade, $tipo, $motivo, $origem, $usuarioId, $lote, $validade) {
            $consulta = Variacao::query()->whereKey($variacaoId);

            if ($quantidade < 0) {
                $consulta->where('quantidade', '>=', -$quantidade);
            }

            $alteradas = $consulta->increment('quantidade', $quantidade);

            if ($alteradas === 0) {
                $disponivel = Variacao::query()->whereKey($variacaoId)->value('quantidade');

                if ($disponivel === null) {
                    throw (new ModelNotFoundException)->setModel(Variacao::class, [$variacaoId]);
                }

                throw new EstoqueInsuficiente($variacaoId, (int) $disponivel, -$quantidade);
            }

            return Movimentacao::create([
                'variacao_id' => $variacaoId,
                'tipo' => $tipo,
                'quantidade' => $quantidade,
                'saldo' => (int) Variacao::query()->whereKey($variacaoId)->value('quantidade'),
                'motivo' => $motivo,
                'usuario_id' => $usuarioId ?? auth()->id(),
                'origem_type' => $origem?->getMorphClass(),
                'origem_id' => $origem?->getKey(),
                'lote' => $lote,
                'validade' => $validade,
            ]);
        });
    }

    /**
     * Ajuste por contagem: informa quanto há de fato e o sistema lança a diferença.
     * Devolve null quando a contagem bate com o saldo.
     */
    public function definirQuantidade(Variacao|int $variacao, int $contado, string $motivo, ?int $usuarioId = null): ?Movimentacao
    {
        if ($contado < 0) {
            throw new InvalidArgumentException('A quantidade contada não pode ser negativa.');
        }

        $variacaoId = $variacao instanceof Variacao ? $variacao->id : $variacao;

        return DB::transaction(function () use ($variacaoId, $contado, $motivo, $usuarioId) {
            $atual = (int) Variacao::query()->whereKey($variacaoId)->lockForUpdate()->value('quantidade');
            $diferenca = $contado - $atual;

            return $diferenca === 0
                ? null
                : $this->movimentar($variacaoId, $diferenca, TipoMovimentacao::Ajuste, $motivo, null, $usuarioId);
        });
    }
}
