<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Caixa da loja: da abertura (com o troco) ao fechamento (com a conferência). */
class Caixa extends Model
{
    use PertenceALoja;

    protected $fillable = [
        'numero', 'aberto_por', 'aberto_em', 'troco_inicial', 'observacao_abertura',
        'fechado_por', 'fechado_em', 'esperado', 'contado', 'diferenca_dinheiro', 'observacao_fechamento',
    ];

    protected function casts(): array
    {
        return [
            'aberto_em' => 'datetime',
            'fechado_em' => 'datetime',
            'troco_inicial' => 'decimal:2',
            'esperado' => 'array',
            'contado' => 'array',
            'diferenca_dinheiro' => 'decimal:2',
        ];
    }

    /** @param  Builder<Caixa>  $q */
    public function scopeEmAberto(Builder $q): void
    {
        $q->whereNull('fechado_em');
    }

    public function aberto(): bool
    {
        return $this->fechado_em === null;
    }

    public function abertoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aberto_por');
    }

    public function fechadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fechado_por');
    }

    public function movimentos(): HasMany
    {
        return $this->hasMany(CaixaMovimento::class);
    }

    public function vendas(): HasMany
    {
        return $this->hasMany(Venda::class);
    }

    public function numeroFormatado(): string
    {
        return str_pad((string) $this->numero, 4, '0', STR_PAD_LEFT);
    }
}
