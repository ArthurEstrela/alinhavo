<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrocaItem extends Model
{
    protected $table = 'troca_itens';

    protected $fillable = ['venda_item_id', 'variacao_id', 'quantidade', 'valor_unitario', 'total'];

    protected function casts(): array
    {
        return ['quantidade' => 'integer', 'valor_unitario' => 'decimal:2', 'total' => 'decimal:2'];
    }

    public function variacao(): BelongsTo
    {
        return $this->belongsTo(Variacao::class);
    }
}
