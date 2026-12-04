<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Quantas peças de um item da nota vão para uma variação. Acessado sempre
 * pela nota, que já é filtrada pela loja.
 */
class NotaItemDestino extends Model
{
    protected $table = 'nota_item_destinos';

    protected $fillable = ['variacao_id', 'quantidade'];

    protected function casts(): array
    {
        return ['quantidade' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(NotaEntradaItem::class, 'nota_entrada_item_id');
    }

    public function variacao(): BelongsTo
    {
        return $this->belongsTo(Variacao::class);
    }
}
