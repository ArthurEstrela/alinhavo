<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use App\Support\Documento;
use Database\Factories\ClienteFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cliente extends Model
{
    /** @use HasFactory<ClienteFactory> */
    use HasFactory, PertenceALoja;

    protected $table = 'clientes';

    protected $fillable = ['nome', 'cpf', 'telefone', 'email'];

    protected function cpf(): Attribute
    {
        return Attribute::make(set: fn (?string $valor) => Documento::limparCpf($valor));
    }

    public function cpfFormatado(): string
    {
        return Documento::formatarCpf($this->cpf);
    }

    public function vendas(): HasMany
    {
        return $this->hasMany(Venda::class);
    }
}
