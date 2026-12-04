<?php

namespace App\Models;

use App\Enums\FormaPagamento;
use Illuminate\Database\Eloquent\Model;

class VendaPagamento extends Model
{
    protected $table = 'venda_pagamentos';

    protected $fillable = ['forma', 'valor', 'recebido', 'parcelas'];

    protected function casts(): array
    {
        return [
            'forma' => FormaPagamento::class,
            'valor' => 'decimal:2',
            'recebido' => 'decimal:2',
            'parcelas' => 'integer',
        ];
    }
}
