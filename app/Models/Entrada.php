<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Entrada de mercadoria (RF11, RF25): manual ou a partir de uma nota.
 */
class Entrada extends Model
{
    use PertenceALoja;

    protected $table = 'entradas';

    protected $fillable = ['origem', 'fornecedor_id', 'usuario_id', 'observacao'];

    public function itens(): HasMany
    {
        return $this->hasMany(EntradaItem::class);
    }

    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function nota(): HasOne
    {
        return $this->hasOne(NotaEntrada::class);
    }
}
