<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Venda extends Model
{
    use PertenceALoja;

    protected $table = 'vendas';

    protected $fillable = [
        'caixa_id', 'numero', 'canal', 'cliente_id', 'vendedor_id', 'registrada_por', 'situacao', 'subtotal', 'desconto',
        'total', 'troco', 'observacao', 'cancelada_em', 'cancelada_por', 'motivo_cancelamento',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'desconto' => 'decimal:2',
            'total' => 'decimal:2',
            'troco' => 'decimal:2',
            'cancelada_em' => 'datetime',
        ];
    }

    public function itens(): HasMany
    {
        return $this->hasMany(VendaItem::class)->orderBy('id');
    }

    public function pagamentos(): HasMany
    {
        return $this->hasMany(VendaPagamento::class)->orderBy('id');
    }

    public function nota(): HasOne
    {
        return $this->hasOne(NotaConsumidor::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendedor_id');
    }

    public function operador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrada_por');
    }

    public function trocas(): HasMany
    {
        return $this->hasMany(Troca::class);
    }

    public function canceladaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelada_por');
    }

    public function caixa(): BelongsTo
    {
        return $this->belongsTo(Caixa::class);
    }

    public function cancelada(): bool
    {
        return $this->situacao === 'cancelada';
    }

    public function numeroFormatado(): string
    {
        return str_pad((string) $this->numero, 6, '0', STR_PAD_LEFT);
    }
}
