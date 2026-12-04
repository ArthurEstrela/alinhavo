<?php

namespace Database\Factories;

use App\Models\Fornecedor;
use App\Models\Loja;
use App\Support\Documento;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Fornecedor>
 */
class FornecedorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'loja_id' => Loja::factory(),
            'cnpj' => self::cnpjValido(),
            'razao_social' => fake()->company().' Ltda',
            'nome_fantasia' => fake()->company(),
            'telefone' => '(64) 3333-0000',
            'email' => fake()->safeEmail(),
            'ativo' => true,
        ];
    }

    public static function cnpjValido(): string
    {
        return Documento::completarCnpj(str_pad((string) fake()->unique()->numberBetween(1, 99999999), 8, '0', STR_PAD_LEFT).'0001');
    }
}
