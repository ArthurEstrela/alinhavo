<?php

namespace App\Estoque;

use App\Enums\TipoMovimentacao;
use App\Models\Entrada;
use App\Models\Variacao;
use Illuminate\Support\Facades\DB;

/**
 * Entrada de mercadoria (RF11, RF25): grava a entrada, os itens e soma o estoque
 * de cada variação, tudo numa transação só.
 */
class RegistrarEntrada
{
    public function __construct(private Estoque $estoque) {}

    /**
     * @param  array<int, array{variacao_id: int, quantidade: int, custo_unitario?: float|null}>  $itens
     */
    public function executar(
        array $itens,
        ?int $fornecedorId = null,
        ?string $observacao = null,
        string $origem = 'manual',
        ?int $usuarioId = null,
    ): Entrada {
        $usuarioId ??= auth()->id();
        $tipo = $origem === 'nota' ? TipoMovimentacao::EntradaNota : TipoMovimentacao::EntradaManual;

        return DB::transaction(function () use ($itens, $fornecedorId, $observacao, $origem, $usuarioId, $tipo) {
            $entrada = Entrada::create([
                'origem' => $origem,
                'fornecedor_id' => $fornecedorId,
                'usuario_id' => $usuarioId,
                'observacao' => $observacao,
            ]);

            // Garante que todas as variações são desta loja (o escopo filtra as de outras).
            $validas = Variacao::query()->whereIn('id', array_column($itens, 'variacao_id'))->pluck('id')->all();

            foreach ($itens as $item) {
                if (! in_array($item['variacao_id'], $validas, true)) {
                    throw new \InvalidArgumentException('Variação não encontrada nesta loja.');
                }

                $entrada->itens()->create([
                    'variacao_id' => $item['variacao_id'],
                    'quantidade' => $item['quantidade'],
                    'custo_unitario' => $item['custo_unitario'] ?? null,
                ]);

                $this->estoque->movimentar(
                    $item['variacao_id'], $item['quantidade'], $tipo, null, $entrada, $usuarioId,
                    $item['lote'] ?? null, $item['validade'] ?? null,
                );
            }

            return $entrada;
        });
    }
}
