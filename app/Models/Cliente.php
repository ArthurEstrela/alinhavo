<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use App\Support\Documento;
use Database\Factories\ClienteFactory;
use Illuminate\Database\Eloquent\Builder;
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

    protected function casts(): array
    {
        return ['anonimizado_em' => 'datetime'];
    }

    protected function cpf(): Attribute
    {
        return Attribute::make(set: fn (?string $valor) => $valor === null ? null : Documento::limparCpf($valor));
    }

    public function cpfFormatado(): string
    {
        return $this->cpf ? Documento::formatarCpf($this->cpf) : '';
    }

    public function anonimizado(): bool
    {
        return ($this->attributes['anonimizado_em'] ?? null) !== null;
    }

    /** Clientes que ainda têm dados pessoais (os anonimizados não aparecem em buscas). */
    public function scopeIdentificados(Builder $query): void
    {
        $query->whereNull('anonimizado_em');
    }

    public function vales(): HasMany
    {
        return $this->hasMany(Vale::class);
    }

    public function vendas(): HasMany
    {
        return $this->hasMany(Venda::class);
    }
}
