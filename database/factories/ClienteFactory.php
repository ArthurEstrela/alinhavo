<?php

namespace Database\Factories;

use App\Models\Cliente;
use App\Models\Loja;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cliente>
 */
class ClienteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'loja_id' => Loja::factory(),
            'nome' => fake()->name(),
            'cpf' => fake()->unique()->cpf(false),
            'telefone' => fake()->cellphoneNumber(),
            'email' => fake()->optional()->safeEmail(),
        ];
    }
}
