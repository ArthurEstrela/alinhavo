<?php

namespace Tests\Feature;

use App\Models\Loja;
use App\Models\User;
use App\Notifications\LojaCadastrada;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SiteTest extends TestCase
{
    use RefreshDatabase;

    private function dados(array $extra = []): array
    {
        return [
            'nome' => 'Boutique Bela',
            'cnpj' => '',
            'telefone' => '(64) 99999-0000',
            'plano' => 'loja_fisica',
            'admin_nome' => 'Bela Souza',
            'admin_email' => 'bela@boutique.test',
            'admin_senha' => 'senha-segura',
            'senha_confirmacao' => 'senha-segura',
            'aceito' => true,
            'site' => '',
            ...$extra,
        ];
    }

    public function test_pagina_de_vendas_para_visitante(): void
    {
        config(['alinhavo.cobranca.precos.loja_fisica' => 199, 'alinhavo.cobranca.teste_dias' => 14]);

        $this->get('/')->assertInertia(fn (Assert $p) => $p->component('site/inicio')
            ->where('planos.0.preco', 199)
            ->where('testeDias', 14)
            ->where('cadastroAberto', true));

        $usuario = User::factory()->for(Loja::factory())->create();
        $this->actingAs($usuario)->get('/')->assertRedirect('/inicio');
    }

    public function test_cadastro_cria_a_loja_com_teste_gratis_e_ja_entra(): void
    {
        Notification::fake();
        config(['alinhavo.vendas.avisar_email' => 'arthur@alinhavo.test', 'alinhavo.cobranca.teste_dias' => 14]);
        $this->travelTo(Carbon::parse('2027-05-03 10:00'));

        $this->post('/cadastro', $this->dados())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/inicio')
            ->assertSessionHas('sucesso', 'Bem-vindo(a) ao Alinhavo! Seu teste grátis vai até 17/05/2027.');

        $loja = Loja::where('nome', 'Boutique Bela')->firstOrFail();
        $admin = $loja->usuarios()->firstOrFail();
        $this->assertAuthenticatedAs($admin, 'web');
        $this->assertTrue($admin->eAdministrador());
        $this->assertSame('64999990000', $loja->telefone);
        $this->assertSame('2027-05-17', $loja->assinatura->inicio_cobranca->toDateString());
        $this->assertSame(config('alinhavo.termos.versao'), $loja->termos_versao, 'aceitou os termos no cadastro');
        $this->assertDatabaseHas('aceites_termos', ['loja_id' => $loja->id, 'user_id' => $admin->id]);
        Notification::assertSentOnDemand(LojaCadastrada::class);

        // Entra direto, sem pedir o aceite de novo, com os primeiros passos.
        $this->get('/inicio')->assertInertia(fn (Assert $p) => $p->component('inicio')
            ->has('primeirosPassos', 5)
            ->where('primeirosPassos.0.feito', false));
    }

    public function test_cadastro_valida(): void
    {
        $this->post('/cadastro', $this->dados(['aceito' => false, 'senha_confirmacao' => 'outra']))
            ->assertSessionHasErrors(['aceito', 'senha_confirmacao']);

        User::factory()->for(Loja::factory())->create(['email' => 'bela@boutique.test']);
        $this->post('/cadastro', $this->dados())->assertSessionHasErrors('admin_email');

        $this->post('/cadastro', $this->dados(['admin_email' => 'outra@boutique.test', 'cnpj' => '11.222.333/0001-00']))->assertSessionHasErrors('cnpj');

        $this->assertSame(1, Loja::count());
        $this->assertGuest('web');
    }

    public function test_robo_que_preenche_o_campo_escondido_nao_cadastra(): void
    {
        $this->post('/cadastro', $this->dados(['site' => 'http://spam.test']))->assertSessionHasErrors('nome');

        $this->assertSame(0, Loja::count());
    }

    public function test_cadastro_fechado(): void
    {
        config(['alinhavo.vendas.cadastro_aberto' => false]);

        $this->get('/cadastro')->assertNotFound();
        $this->post('/cadastro', $this->dados())->assertNotFound();
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('cadastroAberto', false));
    }
}
