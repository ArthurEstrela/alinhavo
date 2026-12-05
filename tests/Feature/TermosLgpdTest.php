<?php

namespace Tests\Feature;

use App\Enums\TipoMovimentacao;
use App\Estoque\Estoque;
use App\Models\Cliente;
use App\Models\Loja;
use App\Models\Produto;
use App\Models\User;
use App\Models\Variacao;
use App\Models\Venda;
use App\Support\LojaAtual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

class TermosLgpdTest extends TestCase
{
    use RefreshDatabase;

    private Loja $loja;

    private User $admin;

    private User $vendedor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loja = Loja::factory()->create();
        $this->admin = User::factory()->administrador()->for($this->loja)->create();
        $this->vendedor = User::factory()->for($this->loja)->create();
    }

    private function naLoja(\Closure $f): mixed
    {
        return app(LojaAtual::class)->comLoja($this->loja->id, $f);
    }

    // Termos -------------------------------------------------------------------

    public function test_paginas_publicas_dos_termos(): void
    {
        config(['alinhavo.termos.empresa' => 'Alinhavo Sistemas Ltda', 'alinhavo.cobranca.carencia' => 10]);

        $this->get('/termos')->assertInertia(fn (Assert $p) => $p->component('legal/documento')
            ->where('titulo', 'Termos de Uso')
            ->where('html', fn (string $h) => str_contains($h, 'Alinhavo Sistemas Ltda') && str_contains($h, '10 dias depois do vencimento'))
            ->where('rascunho', true));

        $this->get('/privacidade')->assertInertia(fn (Assert $p) => $p->where('titulo', 'Política de Privacidade'));
    }

    public function test_administrador_aceita_os_termos_antes_de_usar(): void
    {
        $this->loja->update(['termos_versao' => null]);

        $this->actingAs($this->admin)->get('/produtos')->assertRedirect('/termos/aceite');
        // O vendedor continua vendendo.
        $this->actingAs($this->vendedor)->get('/caixa')->assertOk();

        $this->actingAs($this->admin)->post('/termos/aceite', [])->assertSessionHasErrors('aceito');
        $this->actingAs($this->vendedor)->post('/termos/aceite', ['aceito' => true])->assertForbidden();

        $this->actingAs($this->admin)
            ->withSession(['url.intended' => url('/produtos')])
            ->post('/termos/aceite', ['aceito' => true], ['User-Agent' => 'Teste/1.0'])
            ->assertRedirect('/produtos');

        $this->assertSame(config('alinhavo.termos.versao'), $this->loja->fresh()->termos_versao);
        $this->assertDatabaseHas('aceites_termos', ['loja_id' => $this->loja->id, 'user_id' => $this->admin->id, 'navegador' => 'Teste/1.0']);
        $this->actingAs($this->admin)->get('/produtos')->assertOk();

        // Versão nova: aceita de novo.
        config(['alinhavo.termos.versao' => '2027-06-01']);
        $this->actingAs($this->admin)->get('/produtos')->assertRedirect('/termos/aceite');
        $this->actingAs($this->admin)->get('/termos/aceite')->assertInertia(fn (Assert $p) => $p->component('legal/aceite')->where('atualizacao', true));
    }

    // LGPD: clientes -------------------------------------------------------------

    private function clienteComCompra(): Cliente
    {
        $cliente = $this->naLoja(fn () => Cliente::create(['nome' => 'Maria Souza', 'cpf' => '529.982.247-25', 'telefone' => '64999990000', 'email' => 'maria@email.com']));
        $produto = Produto::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Camiseta', 'preco_venda' => 49.90]);
        $variacao = Variacao::factory()->create(['produto_id' => $produto->id, 'valor1' => 'M', 'valor2' => 'Preta']);
        $this->naLoja(fn () => app(Estoque::class)->movimentar($variacao, 3, TipoMovimentacao::EntradaManual, usuarioId: $this->admin->id));

        $this->actingAs($this->vendedor)->post('/vendas', [
            'itens' => [['variacao_id' => $variacao->id, 'quantidade' => 1]],
            'pagamentos' => [['forma' => 'pix', 'valor' => '49.90']],
            'cliente_id' => $cliente->id,
        ])->assertSessionHasNoErrors();

        return $cliente;
    }

    public function test_copia_dos_dados_do_cliente(): void
    {
        $cliente = $this->clienteComCompra();

        $this->actingAs($this->vendedor)->get("/clientes/{$cliente->id}/dados")->assertForbidden();

        $r = $this->actingAs($this->admin)->get("/clientes/{$cliente->id}/dados")->assertOk();
        $this->assertStringContainsString('attachment', $r->headers->get('Content-Disposition'));
        $r->assertJsonPath('cliente.cpf', '529.982.247-25')
            ->assertJsonPath('compras.0.total', 49.9)
            ->assertJsonPath('compras.0.itens.0.descricao', 'Camiseta M · Preta')
            ->assertJsonPath('compras.0.pagamentos.0.forma', 'Pix');
    }

    public function test_excluir_dados_pessoais_mantem_a_venda_sem_identificacao(): void
    {
        $cliente = $this->clienteComCompra();
        $outro = $this->naLoja(fn () => Cliente::create(['nome' => 'João', 'cpf' => '111.444.777-35', 'telefone' => '64988887777']));

        $this->actingAs($this->vendedor)->delete("/clientes/{$cliente->id}/dados", ['confirmacao' => 'EXCLUIR'])->assertForbidden();
        $this->actingAs($this->admin)->delete("/clientes/{$cliente->id}/dados", ['confirmacao' => 'sim'])->assertSessionHasErrors('confirmacao');

        $this->actingAs($this->admin)->delete("/clientes/{$cliente->id}/dados", ['confirmacao' => 'EXCLUIR'])->assertRedirect('/clientes');
        $this->actingAs($this->admin)->delete("/clientes/{$outro->id}/dados", ['confirmacao' => 'EXCLUIR'])->assertRedirect('/clientes');

        $cliente->refresh();
        $this->assertSame('Cliente excluído', $cliente->nome);
        $this->assertNull($cliente->cpf);
        $this->assertNull($cliente->telefone);
        $this->assertNull($cliente->email);
        $this->assertNotNull($cliente->anonimizado_em);

        // A venda continua, ligada ao cliente sem dados.
        $this->assertSame($cliente->id, $this->naLoja(fn () => Venda::firstOrFail()->cliente_id));

        // Some das buscas.
        $this->actingAs($this->admin)->get('/clientes')->assertInertia(fn (Assert $p) => $p->has('clientes.data', 0));
        $this->actingAs($this->vendedor)->getJson('/caixa/clientes?busca=Cliente')->assertExactJson([]);

        // Não dá para editar nem exportar de novo.
        $this->actingAs($this->admin)->put("/clientes/{$cliente->id}", ['nome' => 'Maria', 'cpf' => '529.982.247-25', 'telefone' => '64999990000'])->assertStatus(410);
        $this->actingAs($this->admin)->get("/clientes/{$cliente->id}/dados")->assertStatus(410);

        // O CPF fica livre para um cadastro novo, se a pessoa voltar.
        $this->actingAs($this->vendedor)->post('/clientes', ['nome' => 'Maria Souza', 'cpf' => '529.982.247-25', 'telefone' => '64999990000'])->assertSessionHasNoErrors();
    }

    // Portabilidade ---------------------------------------------------------------

    public function test_exporta_os_dados_da_loja_num_zip(): void
    {
        $cliente = $this->clienteComCompra();
        $this->naLoja(fn () => Cliente::create(['nome' => 'Ana Lima', 'cpf' => '111.444.777-35', 'telefone' => '64988887777']));
        $this->actingAs($this->admin)->delete("/clientes/{$cliente->id}/dados", ['confirmacao' => 'EXCLUIR']);

        // Dados de outra loja não podem vazar.
        $outra = Loja::factory()->create();
        app(LojaAtual::class)->comLoja($outra->id, fn () => Cliente::create(['nome' => 'Cliente de outra loja', 'cpf' => '390.533.447-05', 'telefone' => '1']));

        $this->actingAs($this->vendedor)->get('/loja/exportar')->assertForbidden();

        $r = $this->actingAs($this->admin)->get('/loja/exportar')->assertOk();
        $zip = new ZipArchive;
        $zip->open($r->baseResponse->getFile()->getPathname());

        $clientes = $zip->getFromName('clientes.csv');
        $this->assertStringStartsWith("\u{FEFF}Nome;CPF;Telefone", $clientes);
        $this->assertStringContainsString('Ana Lima', $clientes);
        $this->assertStringNotContainsString('Cliente excluído', $clientes);
        $this->assertStringNotContainsString('outra loja', $clientes);
        $this->assertStringContainsString('Camiseta;', $zip->getFromName('produtos.csv'));
        $this->assertStringContainsString('49,90', $zip->getFromName('vendas.csv'));
        $this->assertNotFalse($zip->getFromName('vendas_itens.csv'));
        $this->assertNotFalse($zip->getFromName('fornecedores.csv'));
        $zip->close();
    }
}
