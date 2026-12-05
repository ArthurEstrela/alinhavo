<?php

namespace Database\Factories;

use App\Enums\Plano;
use App\Models\Loja;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Loja>
 */
class LojaFactory extends Factory
{
    public function definition(): array
    {
        $nome = fake()->unique()->company();

        return [
            'nome' => $nome,
            'razao_social' => $nome.' Ltda',
            'cnpj' => null,
            'slug' => Str::slug($nome).'-'.Str::lower(Str::random(4)),
            'plano' => Plano::LojaFisica,
            'ativa' => true,
            // Já com os termos aceitos; use semAceite() para testar o aceite.
            'termos_versao' => config('alinhavo.termos.versao'),
            // Sem controle de caixa para os testes venderem direto; use comCaixa() para testá-lo.
            'controle_caixa' => false,
        ];
    }

    public function comCaixa(): static
    {
        return $this->state(['controle_caixa' => true]);
    }

    public function semAceite(): static
    {
        return $this->state(['termos_versao' => null]);
    }

    public function inativa(): static
    {
        return $this->state(fn () => ['ativa' => false]);
    }
}
