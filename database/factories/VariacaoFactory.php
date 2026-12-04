<?php

namespace Database\Factories;

use App\Models\Produto;
use App\Models\Variacao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Variacao>
 */
class VariacaoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'produto_id' => Produto::factory(),
            'loja_id' => fn (array $atributos) => Produto::withoutGlobalScopes()->findOrFail($atributos['produto_id'])->loja_id,
            'valor1' => fake()->randomElement(['P', 'M', 'G', 'GG']),
            'valor2' => fake()->unique()->safeColorName(),
            'ean' => null,
            'ativa' => true,
        ];
    }
}
