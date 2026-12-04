<?php

namespace Database\Factories;

use App\Models\Categoria;
use App\Models\Loja;
use App\Models\Produto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Produto>
 */
class ProdutoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'loja_id' => Loja::factory(),
            'categoria_id' => fn (array $atributos) => Categoria::factory()->create(['loja_id' => $atributos['loja_id']])->id,
            'nome' => ucfirst(fake()->words(3, true)),
            'ncm' => '61091000',
            'preco_custo' => 24.90,
            'preco_venda' => 49.90,
            'ativo' => true,
        ];
    }
}
