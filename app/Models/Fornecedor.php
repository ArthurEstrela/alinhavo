<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use App\Support\Documento;
use Database\Factories\FornecedorFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Fornecedor extends Model
{
    /** @use HasFactory<FornecedorFactory> */
    use HasFactory, PertenceALoja;

    protected $table = 'fornecedores';

    protected $fillable = ['cnpj', 'razao_social', 'nome_fantasia', 'telefone', 'email', 'ativo'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    protected function cnpj(): Attribute
    {
        return Attribute::make(set: fn (?string $valor) => Documento::limparCnpj($valor));
    }

    public function cnpjFormatado(): string
    {
        return Documento::formatarCnpj($this->cnpj);
    }

    public function produtos(): HasMany
    {
        return $this->hasMany(Produto::class);
    }
}
