<?php

namespace Database\Factories;

use App\Models\Categoria;
use App\Models\Loja;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Categoria>
 */
class CategoriaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'loja_id' => Loja::factory(),
            'nome' => fake()->unique()->words(2, true),
            'atributo1' => 'Tamanho',
            'atributo2' => 'Cor',
            'grade' => ['P', 'M', 'G', 'GG'],
            'usa_validade' => false,
            'ativa' => true,
        ];
    }
}
