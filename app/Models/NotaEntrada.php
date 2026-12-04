<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use App\Support\Documento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * NF-e de fornecedor lida pelo sistema (RF12, RF13, RF19, RF20).
 */
class NotaEntrada extends Model
{
    use PertenceALoja;

    protected $table = 'notas_entrada';

    protected $fillable = [
        'chave', 'numero', 'serie', 'emitida_em', 'emitente_cnpj', 'emitente_nome', 'destinatario_cnpj',
        'fornecedor_id', 'valor_total', 'situacao', 'origem', 'entrada_id', 'usuario_id', 'xml', 'conferida_em', 'conferida_por',
    ];

    protected $hidden = ['xml'];

    protected function casts(): array
    {
        return [
            'emitida_em' => 'datetime',
            'conferida_em' => 'datetime',
            'valor_total' => 'decimal:2',
        ];
    }

    public function itens(): HasMany
    {
        return $this->hasMany(NotaEntradaItem::class)->orderBy('numero_item');
    }

    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class);
    }

    public function entrada(): BelongsTo
    {
        return $this->belongsTo(Entrada::class);
    }

    public function conferente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conferida_por');
    }

    /**
     * Rotas /notas/{nota}/itens/{item}: o item precisa ser desta nota.
     */
    public function resolveChildRouteBinding($childType, $value, $field)
    {
        return $childType === 'item'
            ? $this->itens()->where($field ?? 'id', $value)->firstOrFail()
            : parent::resolveChildRouteBinding($childType, $value, $field);
    }

    public function pendente(): bool
    {
        return $this->situacao === 'pendente';
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function chaveFormatada(): string
    {
        return trim(chunk_split($this->chave, 4, ' '));
    }

    public function emitenteCnpjFormatado(): string
    {
        return Documento::formatarCnpj($this->emitente_cnpj);
    }
}
