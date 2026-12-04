<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Item de uma entrada. Não tem loja_id próprio: é sempre acessado pela Entrada,
 * que já é filtrada pela loja.
 */
class EntradaItem extends Model
{
    protected $table = 'entrada_itens';

    protected $fillable = ['variacao_id', 'quantidade', 'custo_unitario'];

    protected function casts(): array
    {
        return ['custo_unitario' => 'decimal:2'];
    }

    public function variacao(): BelongsTo
    {
        return $this->belongsTo(Variacao::class);
    }
}
