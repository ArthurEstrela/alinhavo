<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use App\Support\CodigoBarras;
use Database\Factories\VariacaoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Uma combinação de atributos de um produto (ex.: Polo piquet · Preta · M).
 * É o que tem estoque e o que vai para a etiqueta.
 */
class Variacao extends Model
{
    /** @use HasFactory<VariacaoFactory> */
    use HasFactory, PertenceALoja;

    protected $table = 'variacoes';

    protected $fillable = ['produto_id', 'valor1', 'valor2', 'ean', 'ativa'];

    protected function casts(): array
    {
        return [
            'ativa' => 'boolean',
            'quantidade' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Toda variação ganha um código de barras interno para a etiqueta.
        static::created(function (Variacao $variacao) {
            $variacao->forceFill(['codigo_barras' => CodigoBarras::interno($variacao->id)])->saveQuietly();
        });
    }

    public function movimentacoes(): HasMany
    {
        return $this->hasMany(Movimentacao::class);
    }

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class);
    }

    /**
     * Código impresso na etiqueta: o do fabricante, se houver; senão o interno.
     */
    public function codigoEtiqueta(): string
    {
        return $this->ean ?: $this->codigo_barras;
    }

    public function descricao(): string
    {
        return collect([$this->valor1, $this->valor2])->filter()->implode(' · ') ?: 'Única';
    }
}
