<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Loja;
use App\Models\Operador;
use App\Models\User;
use App\Support\LojaAtual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlataformaTest extends TestCase
{
    use RefreshDatabase;

    private Operador $operador;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operador = Operador::create(['nome' => 'Arthur', 'email' => 'arthur@alinhavo.test', 'password' => 'senha-muito-segura']);
    }

    private function novaLoja(array $extra = []): array
    {
        return [
            'nome' => 'Boutique Bela',
            'cnpj' => '11.222.333/0001-81',
            'plano' => 'loja_fisica',
            'admin_nome' => 'Bela Souza',
            'admin_email' => 'Bela@Boutique.test',
            'admin_senha' => 'senha-inicial',
            'categorias_moda' => true,
            ...$extra,
        ];
    }

    public function test_painel_exige_operador(): void
    {
        $this->get('/plataforma/lojas')->assertRedirect('/plataforma/entrar');

        // Administrador de loja não é operador.
        $loja = Loja::factory()->create();
        $admin = User::factory()->administrador()->for($loja)->create();
        $this->actingAs($admin)->get('/plataforma/lojas')->assertRedirect('/plataforma/entrar');
    }

    public function test_operador_entra_e_sai(): void
    {
        $this->post('/plataforma/entrar', ['email' => 'arthur@alinhavo.test', 'password' => 'errada'])->assertSessionHasErrors('email');
        $this->assertGuest('plataforma');

        $this->post('/plataforma/entrar', ['email' => 'ARTHUR@alinhavo.test', 'password' => 'senha-muito-segura'])
            ->assertRedirect('/plataforma/lojas');
        $this->assertAuthenticatedAs($this->operador, 'plataforma');
        $this->assertGuest('web');

        $this->post('/plataforma/sair')->assertRedirect('/plataforma/entrar');
        $this->assertGuest('plataforma');
    }

    public function test_operador_inativo_nao_entra(): void
    {
        $this->operador->update(['ativo' => false]);

        $this->post('/plataforma/entrar', ['email' => 'arthur@alinhavo.test', 'password' => 'senha-muito-segura'])->assertSessionHasErrors('email');
        $this->assertGuest('plataforma');
    }

    public function test_cadastra_loja_com_administrador_e_categorias(): void
    {
        $this->actingAs($this->operador, 'plataforma')
            ->post('/plataforma/lojas', $this->novaLoja())
            ->assertRedirect();

        $loja = Loja::where('nome', 'Boutique Bela')->firstOrFail();
        $this->assertSame('11222333000181', $loja->cnpj);
        $this->assertTrue($loja->ativa);

        $admin = $loja->usuarios()->firstOrFail();
        $this->assertSame('bela@boutique.test', $admin->email);
        $this->assertTrue($admin->eAdministrador());
        $this->assertTrue(Hash::check('senha-inicial', $admin->password));

        $categorias = app(LojaAtual::class)->comLoja($loja->id, fn () => Categoria::pluck('nome')->all());
        $this->assertContains('Jeans', $categorias);
        $this->assertCount(6, $categorias);

        $this->assertDatabaseHas('eventos_plataforma', ['loja_id' => $loja->id, 'acao' => 'criada', 'operador_id' => $this->operador->id]);

        // O administrador já entra.
        $this->post('/login', ['email' => 'bela@boutique.test', 'password' => 'senha-inicial'])->assertRedirect('/inicio');
    }

    public function test_cadastro_valida_cnpj_e_email_repetidos(): void
    {
        $existente = Loja::factory()->create(['cnpj' => '11222333000181']);
        User::factory()->for($existente)->create(['email' => 'bela@boutique.test']);

        $this->actingAs($this->operador, 'plataforma')
            ->post('/plataforma/lojas', $this->novaLoja())
            ->assertSessionHasErrors(['cnpj', 'admin_email']);

        $this->actingAs($this->operador, 'plataforma')
            ->post('/plataforma/lojas', $this->novaLoja(['cnpj' => '11.222.333/0001-00', 'admin_email' => 'x@y.test']))
            ->assertSessionHasErrors('cnpj');

        $this->assertSame(1, Loja::count());
    }

    public function test_sem_categorias_quando_desmarcado(): void
    {
        $this->actingAs($this->operador, 'plataforma')->post('/plataforma/lojas', $this->novaLoja(['categorias_moda' => false, 'cnpj' => '']));

        $loja = Loja::where('nome', 'Boutique Bela')->firstOrFail();
        $this->assertNull($loja->cnpj);
        $this->assertSame(0, app(LojaAtual::class)->semEscopo(fn () => Categoria::where('loja_id', $loja->id)->count()));
    }

    public function test_lista_lojas_com_busca(): void
    {
        $a = Loja::factory()->create(['nome' => 'Moda Ana']);
        Loja::factory()->create(['nome' => 'Calçados Beto', 'ativa' => false]);
        User::factory()->for($a)->create(['email' => 'dona@modaana.test']);

        $this->actingAs($this->operador, 'plataforma')->get('/plataforma/lojas')
            ->assertInertia(fn (Assert $p) => $p->component('plataforma/lojas/index')
                ->has('lojas.data', 2)
                ->where('totais.ativas', 1)
                ->where('totais.suspensas', 1));

        $this->actingAs($this->operador, 'plataforma')->get('/plataforma/lojas?busca=modaana')
            ->assertInertia(fn (Assert $p) => $p->has('lojas.data', 1)->where('lojas.data.0.nome', 'Moda Ana'));

        $this->actingAs($this->operador, 'plataforma')->get('/plataforma/lojas?situacao=suspensas')
            ->assertInertia(fn (Assert $p) => $p->has('lojas.data', 1)->where('lojas.data.0.nome', 'Calçados Beto'));
    }

    public function test_suspender_tira_a_loja_do_sistema_e_reativar_devolve(): void
    {
        $loja = Loja::factory()->create();
        $vendedor = User::factory()->for($loja)->create();
        $outraLoja = Loja::factory()->create();
        $outro = User::factory()->for($outraLoja)->create();

        $this->actingAs($this->operador, 'plataforma')
            ->post("/plataforma/lojas/{$loja->id}/suspender", ['motivo' => ''])
            ->assertSessionHasErrors('motivo');

        $this->actingAs($this->operador, 'plataforma')
            ->post("/plataforma/lojas/{$loja->id}/suspender", ['motivo' => 'Mensalidade de novembro em aberto'])
            ->assertSessionHas('sucesso');

        $loja->refresh();
        $this->assertFalse($loja->ativa);
        $this->assertNotNull($loja->suspensa_em);

        // Quem estava logado sai na próxima tela, com a mensagem certa.
        $this->actingAs($vendedor->fresh(), 'web')->get('/inicio')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'O acesso desta loja está suspenso. Fale com o suporte do Alinhavo.']);

        // E não entra de novo.
        $this->post('/login', ['email' => $vendedor->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'O acesso desta loja está suspenso. Fale com o suporte do Alinhavo.']);

        // As outras lojas seguem normais.
        $this->actingAs($outro, 'web')->get('/inicio')->assertOk();

        $this->actingAs($this->operador, 'plataforma')->post("/plataforma/lojas/{$loja->id}/reativar")->assertSessionHas('sucesso');
        $this->assertTrue($loja->fresh()->ativa);
        $this->assertNull($loja->fresh()->motivo_suspensao);
        $this->actingAs($vendedor->fresh(), 'web')->get('/inicio')->assertOk();

        $this->assertSame(['reativada', 'suspensa'], $loja->eventos()->pluck('acao')->all());
    }

    public function test_detalhe_da_loja_e_troca_de_senha(): void
    {
        $loja = Loja::factory()->create();
        $usuario = User::factory()->for($loja)->create();
        $deOutra = User::factory()->for(Loja::factory())->create();

        $this->actingAs($this->operador, 'plataforma')->get("/plataforma/lojas/{$loja->id}")
            ->assertInertia(fn (Assert $p) => $p->component('plataforma/lojas/show')->has('usuarios', 1)->where('numeros.vendas30', 0));

        $this->actingAs($this->operador, 'plataforma')
            ->put("/plataforma/lojas/{$loja->id}/usuarios/{$usuario->id}/senha", ['senha' => 'nova-senha-1'])
            ->assertSessionHas('sucesso');
        $this->assertTrue(Hash::check('nova-senha-1', $usuario->fresh()->password));

        // Usuário de outra loja não pode ser alterado por essa rota.
        $this->actingAs($this->operador, 'plataforma')
            ->put("/plataforma/lojas/{$loja->id}/usuarios/{$deOutra->id}/senha", ['senha' => 'nova-senha-1'])
            ->assertNotFound();
    }

    public function test_comando_cria_operador(): void
    {
        $this->artisan('alinhavo:criar-operador', ['--nome' => 'Ana', '--email' => 'Ana@Alinhavo.test', '--senha' => 'curta'])->assertFailed();
        $this->artisan('alinhavo:criar-operador', ['--nome' => 'Ana', '--email' => 'Ana@Alinhavo.test', '--senha' => 'uma-senha-bem-longa'])->assertSuccessful();

        $this->assertTrue(Operador::where('email', 'ana@alinhavo.test')->exists());
    }
}
