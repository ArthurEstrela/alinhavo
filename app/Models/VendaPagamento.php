<?php

namespace App\Models;

use App\Enums\FormaPagamento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendaPagamento extends Model
{
    protected $table = 'venda_pagamentos';

    protected $fillable = ['forma', 'valor', 'recebido', 'parcelas', 'vale_id'];

    protected function casts(): array
    {
        return [
            'forma' => FormaPagamento::class,
            'valor' => 'decimal:2',
            'recebido' => 'decimal:2',
            'parcelas' => 'integer',
        ];
    }

    public function venda(): BelongsTo
    {
        return $this->belongsTo(Venda::class);
    }

    public function vale(): BelongsTo
    {
        return $this->belongsTo(Vale::class);
    }
}
