<?php

namespace Tests\Feature;

use App\Enums\Perfil;
use App\Models\Loja;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UsuarioTest extends TestCase
{
    use RefreshDatabase;

    private Loja $loja;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loja = Loja::factory()->create();
        $this->admin = User::factory()->administrador()->for($this->loja)->create();
    }

    // RF01 ------------------------------------------------------------------

    public function test_usuario_inativo_nao_entra(): void
    {
        $inativo = User::factory()->inativo()->for($this->loja)->create();

        $this->post('/login', ['email' => $inativo->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Seu acesso está inativo. Fale com o administrador da loja.']);

        $this->assertGuest();
    }

    public function test_senha_errada_nao_revela_se_o_usuario_esta_inativo(): void
    {
        $inativo = User::factory()->inativo()->for($this->loja)->create();

        $this->post('/login', ['email' => $inativo->email, 'password' => 'errada'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
    }

    public function test_usuario_de_loja_inativa_nao_entra(): void
    {
        $lojaInativa = Loja::factory()->inativa()->create();
        $usuario = User::factory()->for($lojaInativa)->create();

        $this->post('/login', ['email' => $usuario->email, 'password' => 'password']);

        $this->assertGuest();
    }

    public function test_usuario_inativado_durante_a_sessao_e_desconectado(): void
    {
        $vendedor = User::factory()->for($this->loja)->create();

        $this->actingAs($vendedor)->get('/inicio')->assertOk();

        $vendedor->update(['ativo' => false]);

        $this->actingAs($vendedor)->get('/inicio')->assertRedirect('/login');
        $this->assertGuest();
    }

    // RF02 ------------------------------------------------------------------

    public function test_vendedor_nao_acessa_usuarios(): void
    {
        $vendedor = User::factory()->for($this->loja)->create();

        $this->actingAs($vendedor)->get('/usuarios')->assertForbidden();
        $this->actingAs($vendedor)->post('/usuarios', [])->assertForbidden();
    }

    // RF03 ------------------------------------------------------------------

    public function test_admin_ve_so_os_usuarios_da_propria_loja(): void
    {
        $colega = User::factory()->for($this->loja)->create(['name' => 'Colega da Loja']);
        User::factory()->for(Loja::factory())->create(['name' => 'Usuário de Outra Loja']);

        $this->actingAs($this->admin)->get('/usuarios')
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->component('usuarios/index')
                ->has('usuarios', 2)
                ->where('usuarios', fn ($usuarios) => collect($usuarios)->pluck('nome')->contains('Colega da Loja')
                    && ! collect($usuarios)->pluck('nome')->contains('Usuário de Outra Loja')));
    }

    public function test_admin_nao_edita_usuario_de_outra_loja(): void
    {
        $deOutraLoja = User::factory()->for(Loja::factory())->create();

        $this->actingAs($this->admin)->get("/usuarios/{$deOutraLoja->id}/editar")->assertNotFound();
        $this->actingAs($this->admin)->patch("/usuarios/{$deOutraLoja->id}/situacao")->assertNotFound();
        $this->assertTrue($deOutraLoja->fresh()->ativo);
    }

    public function test_admin_cadastra_vendedor_na_propria_loja(): void
    {
        $this->actingAs($this->admin)->post('/usuarios', [
            'name' => 'Patrícia Gomes',
            'email' => 'patricia@loja.test',
            'perfil' => 'vendedor',
            'password' => 'senha-segura',
            'password_confirmation' => 'senha-segura',
        ])->assertRedirect('/usuarios');

        $nova = User::where('email', 'patricia@loja.test')->firstOrFail();
        $this->assertSame($this->loja->id, $nova->loja_id);
        $this->assertSame(Perfil::Vendedor, $nova->perfil);
        $this->assertTrue(Hash::check('senha-segura', $nova->password));
    }

    public function test_editar_sem_informar_senha_mantem_a_senha(): void
    {
        $vendedor = User::factory()->for($this->loja)->create();

        $this->actingAs($this->admin)->put("/usuarios/{$vendedor->id}", [
            'name' => 'Nome Novo',
            'email' => $vendedor->email,
            'perfil' => 'vendedor',
            'password' => '',
            'password_confirmation' => '',
        ])->assertRedirect('/usuarios');

        $vendedor->refresh();
        $this->assertSame('Nome Novo', $vendedor->name);
        $this->assertTrue(Hash::check('password', $vendedor->password));
    }

    public function test_admin_inativa_e_reativa_vendedor(): void
    {
        $vendedor = User::factory()->for($this->loja)->create();

        $this->actingAs($this->admin)->patch("/usuarios/{$vendedor->id}/situacao");
        $this->assertFalse($vendedor->fresh()->ativo);

        $this->actingAs($this->admin)->patch("/usuarios/{$vendedor->id}/situacao");
        $this->assertTrue($vendedor->fresh()->ativo);
    }

    public function test_admin_nao_inativa_o_proprio_acesso(): void
    {
        $this->actingAs($this->admin)->patch("/usuarios/{$this->admin->id}/situacao")
            ->assertSessionHasErrors('situacao');

        $this->assertTrue($this->admin->fresh()->ativo);
    }

    public function test_loja_nao_fica_sem_administrador_ativo(): void
    {
        // Um segundo admin tenta rebaixar o único outro admin depois de ser inativado.
        $outroAdmin = User::factory()->administrador()->for($this->loja)->create();
        $this->actingAs($outroAdmin)->patch("/usuarios/{$this->admin->id}/situacao");
        $this->assertFalse($this->admin->fresh()->ativo);

        // Agora só sobra $outroAdmin ativo: ele não pode se rebaixar a vendedor.
        $this->actingAs($outroAdmin)->put("/usuarios/{$outroAdmin->id}", [
            'name' => $outroAdmin->name,
            'email' => $outroAdmin->email,
            'perfil' => 'vendedor',
        ])->assertSessionHasErrors('perfil');

        $this->assertSame(Perfil::Administrador, $outroAdmin->fresh()->perfil);
    }

    public function test_email_ja_usado_e_recusado(): void
    {
        $this->actingAs($this->admin)->post('/usuarios', [
            'name' => 'Repetido',
            'email' => $this->admin->email,
            'perfil' => 'vendedor',
            'password' => 'senha-segura',
            'password_confirmation' => 'senha-segura',
        ])->assertSessionHasErrors('email');
    }

    // Comando de criação de loja ---------------------------------------------

    public function test_comando_cria_loja_com_administrador(): void
    {
        $this->artisan('alinhavo:criar-loja', [
            '--nome' => 'Loja Nova',
            '--cnpj' => '12.ABC.345/01DE-35',
            '--plano' => 'loja_fisica',
            '--admin-nome' => 'Dona da Loja',
            '--admin-email' => 'dona@lojanova.test',
            '--admin-senha' => 'senha-segura',
        ])->assertSuccessful();

        $loja = Loja::where('nome', 'Loja Nova')->firstOrFail();
        $this->assertSame('12ABC34501DE35', $loja->cnpj, 'CNPJ guardado limpo, como em todo o sistema');
        $this->assertSame('loja-nova', $loja->slug);

        $this->artisan('alinhavo:criar-loja', [
            '--nome' => 'Outra', '--cnpj' => '12.345.678/0001-00', '--plano' => 'loja_fisica',
            '--admin-nome' => 'X', '--admin-email' => 'x@outra.test', '--admin-senha' => 'senha-segura',
        ])->assertFailed();
        $this->assertTrue($loja->usuarios()->firstOrFail()->eAdministrador());
    }
}
