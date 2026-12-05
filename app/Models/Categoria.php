<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use App\Models\Concerns\TemSlug;
use Database\Factories\CategoriaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Define como os produtos variam: nome dos atributos (ex.: Tamanho e Cor),
 * a grade do primeiro atributo (P, M, G, GG) e se controla validade.
 */
class Categoria extends Model
{
    /** @use HasFactory<CategoriaFactory> */
    use HasFactory, PertenceALoja, TemSlug;

    protected $table = 'categorias';

    protected $fillable = ['nome', 'atributo1', 'atributo2', 'grade', 'usa_validade', 'ativa', 'slug'];

    protected function casts(): array
    {
        return [
            'grade' => 'array',
            'usa_validade' => 'boolean',
            'ativa' => 'boolean',
        ];
    }

    public function produtos(): HasMany
    {
        return $this->hasMany(Produto::class);
    }
}
