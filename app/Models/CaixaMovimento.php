<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Dinheiro que entra (suprimento) ou sai (sangria, devolução) da gaveta sem ser venda. */
class CaixaMovimento extends Model
{
    use PertenceALoja;

    public const TIPOS = [
        'sangria' => 'Sangria',
        'suprimento' => 'Suprimento',
        'devolucao' => 'Devolução em dinheiro',
    ];

    protected $fillable = ['caixa_id', 'tipo', 'valor', 'motivo', 'user_id', 'origem_type', 'origem_id'];

    protected function casts(): array
    {
        return ['valor' => 'decimal:2'];
    }

    public function caixa(): BelongsTo
    {
        return $this->belongsTo(Caixa::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function origem(): MorphTo
    {
        return $this->morphTo();
    }

    public function saida(): bool
    {
        return $this->tipo !== 'suprimento';
    }
}
