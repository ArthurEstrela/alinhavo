<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Mensalidade da loja. Não usa o escopo por loja: quem mexe aqui é a rotina de
 * cobrança e o painel da plataforma, que enxergam todas as lojas.
 */
class Assinatura extends Model
{
    protected $fillable = ['loja_id', 'valor_mensal', 'dia_vencimento', 'inicio_cobranca', 'situacao', 'gateway_cliente_id', 'cancelada_em'];

    protected function casts(): array
    {
        return [
            'valor_mensal' => 'decimal:2',
            'dia_vencimento' => 'integer',
            'inicio_cobranca' => 'date',
            'cancelada_em' => 'datetime',
        ];
    }

    public function loja(): BelongsTo
    {
        return $this->belongsTo(Loja::class);
    }

    public function faturas(): HasMany
    {
        return $this->hasMany(Fatura::class)->orderByDesc('vencimento');
    }

    public function ativa(): bool
    {
        return $this->situacao === 'ativa';
    }

    public function gratisAte(): ?Carbon
    {
        return $this->inicio_cobranca->isFuture() ? $this->inicio_cobranca : null;
    }

    /** Vencimento no mês de $data, com o dia da assinatura. */
    public function vencimentoNoMes(Carbon $data): Carbon
    {
        return $data->copy()->startOfMonth()->day(min($this->dia_vencimento, $data->daysInMonth))->startOfDay();
    }
}
