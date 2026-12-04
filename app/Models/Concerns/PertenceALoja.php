<?php

namespace App\Models\Concerns;

use App\Models\Loja;
use App\Support\LojaAtual;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Use em todo modelo com dados de uma loja (produtos, estoque, vendas...).
 *
 * - Consultas só enxergam a loja atual (escopo global "loja").
 * - Sem loja definida, a consulta não devolve nada.
 * - Ao criar, o loja_id é preenchido com a loja atual.
 */
trait PertenceALoja
{
    public static function bootPertenceALoja(): void
    {
        static::addGlobalScope('loja', function (Builder $query) {
            $loja = app(LojaAtual::class);

            if ($loja->ignorandoEscopo()) {
                return;
            }

            $coluna = $query->getModel()->qualifyColumn('loja_id');

            if (! $loja->definida()) {
                $query->whereRaw('1 = 0');

                return;
            }

            $query->where($coluna, $loja->id());
        });

        static::creating(function (Model $model) {
            if ($model->getAttribute('loja_id') !== null) {
                return;
            }

            $loja = app(LojaAtual::class);

            if (! $loja->definida()) {
                throw new LogicException('Não é possível criar '.class_basename($model).' sem uma loja definida.');
            }

            $model->setAttribute('loja_id', $loja->id());
        });
    }

    public function loja(): BelongsTo
    {
        return $this->belongsTo(Loja::class);
    }
}
