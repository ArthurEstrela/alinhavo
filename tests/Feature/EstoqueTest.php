<?php

namespace Tests\Feature;

use App\Enums\TipoMovimentacao;
use App\Estoque\Estoque;
use App\Estoque\EstoqueInsuficiente;
use App\Estoque\RegistrarEntrada;
use App\Models\Loja;
use App\Models\Movimentacao;
use App\Models\Produto;
use App\Models\User;
use App\Models\Variacao;
use App\Support\LojaAtual;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EstoqueTest extends TestCase
{
    use RefreshDatabase;

    private Loja $loja;

    private User $admin;

    private Variacao $variacao;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loja = Loja::factory()->create();
        $this->admin = User::factory()->administrador()->for($this->loja)->create();
        $produto = Produto::factory()->create(['loja_id' => $this->loja->id]);
        $this->variacao = Variacao::factory()->create(['produto_id' => $produto->id]);
        app(LojaAtual::class)->definir($this->loja->id);
        $this->actingAs($this->admin);
    }

    private function saldo(): int
    {
        return (int) $this->variacao->fresh()->quantidade;
    }

    public function test_entrada_soma_e_registra_movimentacao_com_saldo(): void
    {
        app(Estoque::class)->movimentar($this->variacao, 5, TipoMovimentacao::EntradaManual);
        $mov = app(Estoque::class)->movimentar($this->variacao, 3, TipoMovimentacao::EntradaManual);

        $this->assertSame(8, $this->saldo());
        $this->assertSame(8, $mov->saldo);
        $this->assertSame($this->admin->id, $mov->usuario_id);
        $this->assertSame($this->loja->id, $mov->loja_id);
        $this->assertSame(2, Movimentacao::count());
    }

    public function test_baixa_nunca_deixa_o_estoque_negativo(): void
    {
        app(Estoque::class)->movimentar($this->variacao, 1, TipoMovimentacao::EntradaManual);
        app(Estoque::class)->movimentar($this->variacao, -1, TipoMovimentacao::Venda);

        try {
            // Segunda venda da mesma última peça (ex.: o site vendeu junto com o balcão).
            app(Estoque::class)->movimentar($this->variacao, -1, TipoMovimentacao::VendaSite);
            $this->fail('Deveria recusar a baixa sem saldo.');
        } catch (EstoqueInsuficiente $e) {
            $this->assertSame(0, $e->disponivel);
        }

        $this->assertSame(0, $this->saldo());
        $this->assertSame(2, Movimentacao::count(), 'A tentativa recusada não deixa movimentação.');
    }

    public function test_ajuste_por_contagem_lanca_so_a_diferenca(): void
    {
        app(Estoque::class)->movimentar($this->variacao, 10, TipoMovimentacao::EntradaManual);

        $mov = app(Estoque::class)->definirQuantidade($this->variacao, 7, 'contagem');
        $this->assertSame(-3, $mov->quantidade);
        $this->assertSame(TipoMovimentacao::Ajuste, $mov->tipo);
        $this->assertSame(7, $this->saldo());

        $this->assertNull(app(Estoque::class)->definirQuantidade($this->variacao, 7, 'contagem'));
    }

    public function test_nao_movimenta_variacao_de_outra_loja(): void
    {
        $outra = Variacao::factory()->create(['produto_id' => Produto::factory()->create()->id]);

        $this->expectException(ModelNotFoundException::class);
        app(Estoque::class)->movimentar($outra->id, 5, TipoMovimentacao::EntradaManual);
    }

    public function test_entrada_manual_grava_itens_e_soma_estoque(): void
    {
        $outra = Variacao::factory()->create(['produto_id' => $this->variacao->produto_id]);

        $entrada = app(RegistrarEntrada::class)->executar([
            ['variacao_id' => $this->variacao->id, 'quantidade' => 4, 'custo_unitario' => 24.9],
            ['variacao_id' => $outra->id, 'quantidade' => 2],
        ], observacao: 'Compra na feira');

        $this->assertSame(4, $this->saldo());
        $this->assertSame(2, (int) $outra->fresh()->quantidade);
        $this->assertCount(2, $entrada->itens);
        $this->assertSame(2, Movimentacao::where('origem_type', $entrada->getMorphClass())->where('origem_id', $entrada->id)->count());
    }

    // Telas --------------------------------------------------------------------------

    public function test_ajuste_pela_tela_exige_motivo_e_registra(): void
    {
        $url = "/estoque/{$this->variacao->produto_id}/ajuste";

        $this->post($url, ['variacao_id' => $this->variacao->id, 'quantidade' => 4])
            ->assertSessionHasErrors('motivo');

        $this->post($url, ['variacao_id' => $this->variacao->id, 'quantidade' => 4, 'motivo' => 'contagem'])
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(4, $this->saldo());
    }

    public function test_vendedor_ve_estoque_mas_nao_ajusta_nem_lanca_entrada(): void
    {
        $vendedor = User::factory()->for($this->loja)->create();

        $this->actingAs($vendedor)->get('/estoque')->assertOk();
        $this->actingAs($vendedor)->get("/estoque/{$this->variacao->produto_id}")->assertOk();
        $this->actingAs($vendedor)
            ->post("/estoque/{$this->variacao->produto_id}/ajuste", ['variacao_id' => $this->variacao->id, 'quantidade' => 4, 'motivo' => 'contagem'])
            ->assertForbidden();
        $this->actingAs($vendedor)->get('/entradas/nova')->assertForbidden();
        $this->actingAs($vendedor)->get('/notas')->assertForbidden();
    }

    public function test_entrada_manual_pela_tela(): void
    {
        $this->post('/entradas', [
            'observacao' => 'Reposição',
            'itens' => [['variacao_id' => $this->variacao->id, 'quantidade' => 6, 'custo_unitario' => '24,90']],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(6, $this->saldo());
    }

    public function test_entrada_recusa_variacao_de_outra_loja(): void
    {
        $outra = Variacao::factory()->create(['produto_id' => Produto::factory()->create()->id]);

        $this->post('/entradas', ['itens' => [['variacao_id' => $outra->id, 'quantidade' => 6]]])
            ->assertSessionHasErrors('itens.0.variacao_id');

        $this->assertSame(0, (int) Variacao::withoutGlobalScopes()->find($outra->id)->quantidade);
    }

    public function test_lista_de_estoque_filtra_abaixo_do_minimo(): void
    {
        $this->loja->update(['estoque_minimo_padrao' => 3]);
        app(Estoque::class)->movimentar($this->variacao, 10, TipoMovimentacao::EntradaManual);
        $baixo = Produto::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Saia midi']);
        $v = Variacao::factory()->create(['produto_id' => $baixo->id]);
        app(Estoque::class)->movimentar($v, 1, TipoMovimentacao::EntradaManual);

        $this->get('/estoque?filtro=baixo')->assertInertia(fn ($p) => $p
            ->component('estoque/index')
            ->has('produtos.data', 1)
            ->where('produtos.data.0.nome', 'Saia midi'));
    }
}
