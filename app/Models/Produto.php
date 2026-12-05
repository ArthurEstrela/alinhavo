<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use App\Models\Concerns\TemSlug;
use App\Support\CodigoBarras;
use Database\Factories\ProdutoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Produto extends Model
{
    /** @use HasFactory<ProdutoFactory> */
    use HasFactory, PertenceALoja, TemSlug;

    protected $table = 'produtos';

    protected $fillable = [
        'codigo', 'categoria_id', 'fornecedor_id', 'nome', 'descricao', 'ncm',
        'preco_custo', 'preco_venda', 'exibir_no_site', 'ativo', 'estoque_minimo', 'destaque', 'slug', 'peso_gramas',
    ];

    protected function casts(): array
    {
        return [
            'preco_custo' => 'decimal:2',
            'preco_venda' => 'decimal:2',
            'exibir_no_site' => 'boolean',
            'destaque' => 'boolean',
            'ativo' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // RF07: código interno sequencial por loja.
        static::creating(function (Produto $produto) {
            if ($produto->codigo === null) {
                // A restrição única (loja_id, codigo) no banco impede repetição em caso de corrida.
                $ultimo = static::query()->withoutGlobalScope('loja')->where('loja_id', $produto->loja_id)->max('codigo');
                $produto->codigo = ((int) $ultimo) + 1;
            }
        });
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class);
    }

    public function fotos(): HasMany
    {
        return $this->hasMany(ProdutoFoto::class)->orderBy('ordem')->orderBy('id');
    }

    public function variacoes(): HasMany
    {
        return $this->hasMany(Variacao::class)->orderBy('id');
    }

    /**
     * RF29: mínimo do produto ou, sem valor, o padrão da loja.
     */
    public function estoqueMinimo(Loja $loja): int
    {
        return $this->estoque_minimo ?? $loja->estoque_minimo_padrao;
    }

    /**
     * Produtos com alguma variação ativa abaixo do mínimo (RF29).
     */
    public function scopeComEstoqueBaixo(Builder $query, Loja $loja): void
    {
        $query->whereHas('variacoes', fn (Builder $v) => $v
            ->where('ativa', true)
            ->whereRaw('variacoes.quantidade < COALESCE(produtos.estoque_minimo, ?)', [$loja->estoque_minimo_padrao]));
    }

    public function scopeComEstoqueZerado(Builder $query): void
    {
        $query->whereHas('variacoes', fn (Builder $v) => $v->where('ativa', true)->where('quantidade', 0));
    }

    public function codigoFormatado(): string
    {
        return str_pad((string) $this->codigo, 5, '0', STR_PAD_LEFT);
    }

    /**
     * RF10: busca por nome, código interno, código de barras (da variação) ou categoria.
     */
    public function scopeBuscar(Builder $query, ?string $termo): Builder
    {
        $termo = trim((string) $termo);

        if ($termo === '') {
            return $query;
        }

        $digitos = CodigoBarras::limpar($termo);

        return $query->where(function (Builder $q) use ($termo, $digitos) {
            $q->whereLike('nome', "%{$termo}%")
                ->orWhereHas('categoria', fn (Builder $c) => $c->whereLike('nome', "%{$termo}%"));

            if ($digitos !== '' && $digitos === $termo) {
                if (strlen($digitos) <= 9) {
                    $q->orWhere('codigo', (int) $digitos);
                }

                $q->orWhereHas('variacoes', fn (Builder $v) => $v->where(
                    fn (Builder $w) => $w->where('ean', $digitos)->orWhere('codigo_barras', $digitos)
                ));
            }
        });
    }
}
