<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class Fatura extends Model
{
    protected $fillable = [
        'loja_id', 'assinatura_id', 'referencia', 'valor', 'vencimento', 'situacao', 'paga_em', 'forma_pagamento',
        'gateway', 'gateway_id', 'link_pagamento', 'observacao', 'avisos',
    ];

    protected function casts(): array
    {
        return [
            'valor' => 'decimal:2',
            'vencimento' => 'date',
            'paga_em' => 'datetime',
            'avisos' => 'array',
        ];
    }

    public function loja(): BelongsTo
    {
        return $this->belongsTo(Loja::class);
    }

    public function assinatura(): BelongsTo
    {
        return $this->belongsTo(Assinatura::class);
    }

    public function aberta(): bool
    {
        return $this->situacao === 'aberta';
    }

    public function vencida(?Carbon $hoje = null): bool
    {
        return $this->aberta() && $this->vencimento->lt(($hoje ?? now())->copy()->startOfDay());
    }

    public function diasDeAtraso(?Carbon $hoje = null): int
    {
        return $this->vencida($hoje) ? (int) $this->vencimento->diffInDays(($hoje ?? now())->copy()->startOfDay()) : 0;
    }

    /** "Abril/2027" */
    public function rotuloReferencia(): string
    {
        $meses = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
        [$ano, $mes] = explode('-', $this->referencia);

        return $meses[(int) $mes - 1].'/'.$ano;
    }

    public function jaAvisou(string $aviso): bool
    {
        return in_array($aviso, $this->avisos ?? [], true);
    }

    public function marcarAviso(string $aviso): void
    {
        $this->forceFill(['avisos' => array_values(array_unique([...($this->avisos ?? []), $aviso]))])->save();
    }

    /**
     * @return array<string, mixed>
     */
    public function paraTela(): array
    {
        return [
            'id' => $this->id,
            'referencia' => $this->rotuloReferencia(),
            'valor' => (float) $this->valor,
            'vencimento' => $this->vencimento->format('d/m/Y'),
            'situacao' => $this->vencida() ? 'vencida' : $this->situacao,
            'diasDeAtraso' => $this->diasDeAtraso(),
            'pagaEm' => $this->paga_em?->format('d/m/Y'),
            'forma' => $this->forma_pagamento,
            'link' => $this->link_pagamento,
            'observacao' => $this->observacao,
        ];
    }
}
