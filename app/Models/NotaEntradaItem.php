<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotaEntradaItem extends Model
{
    protected $table = 'notas_entrada_itens';

    protected $fillable = [
        'numero_item', 'codigo_fornecedor', 'ean', 'descricao', 'ncm', 'cfop', 'unidade',
        'quantidade', 'valor_unitario', 'valor_total', 'lote', 'validade', 'ignorado',
    ];

    protected function casts(): array
    {
        return [
            'quantidade' => 'decimal:4',
            'valor_unitario' => 'decimal:6',
            'valor_total' => 'decimal:2',
            'validade' => 'date',
            'ignorado' => 'boolean',
        ];
    }

    public function nota(): BelongsTo
    {
        return $this->belongsTo(NotaEntrada::class, 'nota_entrada_id');
    }

    public function destinos(): HasMany
    {
        return $this->hasMany(NotaItemDestino::class)->orderBy('id');
    }

    /**
     * Custo de cada peça: o valor do item dividido pelas peças que de fato entram
     * (a nota pode vir em dúzia, pacote etc.).
     */
    public function custoPorPeca(?int $pecas = null): float
    {
        $pecas ??= (int) round((float) $this->quantidade);

        return $pecas > 0 ? round((float) $this->valor_total / $pecas, 2) : 0.0;
    }
}
