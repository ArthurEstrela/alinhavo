<?php

namespace Tests\Feature;

use App\Enums\TipoMovimentacao;
use App\Estoque\Estoque;
use App\Models\Cliente;
use App\Models\Loja;
use App\Models\Movimentacao;
use App\Models\Produto;
use App\Models\Troca;
use App\Models\User;
use App\Models\Vale;
use App\Models\Variacao;
use App\Models\Venda;
use App\Support\LojaAtual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrocaTest extends TestCase
{
    use RefreshDatabase;

    private Loja $loja;

    private User $admin;

    private User $vendedor;

    private Variacao $camisetaM;

    private Variacao $calca38;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loja = Loja::factory()->create(['desconto_maximo_vendedor' => 10, 'prazo_troca_dias' => 30, 'validade_vale_dias' => 90]);
        $this->admin = User::factory()->administrador()->for($this->loja)->create();
        $this->vendedor = User::factory()->for($this->loja)->create();

        $camiseta = Produto::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Camiseta básica', 'preco_custo' => 25, 'preco_venda' => 50]);
        $calca = Produto::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Calça jeans', 'preco_custo' => 70, 'preco_venda' => 150]);
        $this->camisetaM = Variacao::factory()->create(['produto_id' => $camiseta->id, 'valor1' => 'M', 'valor2' => 'Preta']);
        $this->calca38 = Variacao::factory()->create(['produto_id' => $calca->id, 'valor1' => '38', 'valor2' => 'Azul']);

        $this->naLoja(function () {
            app(Estoque::class)->movimentar($this->camisetaM, 5, TipoMovimentacao::EntradaManual, usuarioId: $this->admin->id);
            app(Estoque::class)->movimentar($this->calca38, 3, TipoMovimentacao::EntradaManual, usuarioId: $this->admin->id);
        });
    }

    private function naLoja(\Closure $f): mixed
    {
        return app(LojaAtual::class)->comLoja($this->loja->id, $f);
    }

    /** Venda de 2 camisetas (100) + 1 calça (150) = 250, com desconto opcional. */
    private function venda(string $desconto = '0', ?User $quem = null): Venda
    {
        $total = number_format(250 - (float) $desconto, 2, '.', '');
        $this->actingAs($quem ?? $this->admin)->post('/vendas', [
            'itens' => [['variacao_id' => $this->camisetaM->id, 'quantidade' => 2], ['variacao_id' => $this->calca38->id, 'quantidade' => 1]],
            'pagamentos' => [['forma' => 'pix', 'valor' => $total]],
            'desconto' => $desconto,
        ])->assertSessionHasNoErrors();

        return $this->naLoja(fn () => Venda::with('itens')->latest('id')->firstOrFail());
    }

    private function itemDe(Venda $venda, Variacao $v): int
    {
        return $venda->itens->firstWhere('variacao_id', $v->id)->id;
    }

    private function trocar(Venda $venda, array $itens, string $destino = 'vale', ?User $quem = null)
    {
        return $this->actingAs($quem ?? $this->vendedor)->post("/vendas/{$venda->id}/troca", [
            'itens' => $itens, 'destino' => $destino, 'motivo' => 'tamanho',
        ]);
    }

    public function test_troca_gera_vale_e_devolve_ao_estoque(): void
    {
        $venda = $this->venda();
        $this->assertSame(3, (int) $this->camisetaM->fresh()->quantidade);

        $this->trocar($venda, [$this->itemDe($venda, $this->camisetaM) => 1])->assertSessionHasNoErrors()->assertRedirect();

        $troca = $this->naLoja(fn () => Troca::with('vale', 'itens')->firstOrFail());
        $this->assertSame(1, $troca->numero);
        $this->assertSame('50.00', $troca->valor);
        $this->assertSame('vale', $troca->destino);
        $this->assertSame('50.00', $troca->vale->saldo);
        $this->assertMatchesRegularExpression('/^VT[A-Z0-9]{6}$/', $troca->vale->codigo);
        $this->assertSame(now()->addDays(90)->toDateString(), $troca->vale->validade->toDateString());
        $this->assertSame(4, (int) $this->camisetaM->fresh()->quantidade, 'Peça volta ao estoque');
        $this->assertTrue($this->naLoja(fn () => Movimentacao::where('tipo', TipoMovimentacao::Troca)->exists()));
    }

    public function test_valor_devolvido_desconta_o_desconto_da_venda(): void
    {
        // 10% de desconto (25 em 250): a calça de 150 volta valendo 135.
        $venda = $this->venda('25');
        $this->trocar($venda, [$this->itemDe($venda, $this->calca38) => 1])->assertSessionHasNoErrors();

        $this->assertSame('135.00', $this->naLoja(fn () => Troca::firstOrFail())->valor);
    }

    public function test_nao_devolve_mais_do_que_vendeu(): void
    {
        $venda = $this->venda();
        $camiseta = $this->itemDe($venda, $this->camisetaM);

        $this->trocar($venda, [$camiseta => 3])->assertSessionHasErrors('troca');
        $this->trocar($venda, [$camiseta => 2])->assertSessionHasNoErrors();
        $this->trocar($venda, [$camiseta => 1])->assertSessionHasErrors('troca');
        $this->assertSame(1, $this->naLoja(fn () => Troca::count()));
    }

    public function test_dinheiro_de_volta_so_admin_e_prazo_so_vale_para_vendedor(): void
    {
        $venda = $this->venda();
        $calca = $this->itemDe($venda, $this->calca38);

        $this->trocar($venda, [$calca => 1], 'dinheiro')->assertSessionHasErrors('troca');

        $this->travel(31)->days();
        $this->trocar($venda, [$calca => 1])->assertSessionHasErrors('troca');
        $this->trocar($venda, [$calca => 1], 'dinheiro', $this->admin)->assertSessionHasNoErrors();

        $troca = $this->naLoja(fn () => Troca::firstOrFail());
        $this->assertSame('dinheiro', $troca->destino);
        $this->assertNull($this->naLoja(fn () => Vale::first()));
    }

    public function test_vale_paga_venda_no_caixa_e_saldo_fica_para_depois(): void
    {
        $venda = $this->venda();
        $this->trocar($venda, [$this->itemDe($venda, $this->calca38) => 1]); // vale de 150
        $vale = $this->naLoja(fn () => Vale::firstOrFail());

        // Camisa de 50 paga com o vale (código digitado em minúsculas e com espaço).
        $this->actingAs($this->vendedor)->post('/vendas', [
            'itens' => [['variacao_id' => $this->camisetaM->id, 'quantidade' => 1]],
            'pagamentos' => [['forma' => 'vale', 'valor' => '50.00', 'vale' => ' '.strtolower($vale->codigo)]],
        ])->assertSessionHasNoErrors();

        $this->assertSame('100.00', $vale->fresh()->saldo);
        $nova = $this->naLoja(fn () => Venda::with('pagamentos')->latest('id')->firstOrFail());
        $this->assertSame($vale->id, $nova->pagamentos[0]->vale_id);

        // Mais do que o saldo: recusa.
        $this->actingAs($this->vendedor)->post('/vendas', [
            'itens' => [['variacao_id' => $this->calca38->id, 'quantidade' => 1]],
            'pagamentos' => [['forma' => 'vale', 'valor' => '150.00', 'vale' => $vale->codigo]],
        ])->assertSessionHasErrors();
        $this->assertSame('100.00', $vale->fresh()->saldo);

        // Cancelar a venda paga com vale devolve o saldo.
        $this->actingAs($this->admin)->post("/vendas/{$nova->id}/cancelar", ['motivo' => 'desistiu'])->assertSessionHasNoErrors();
        $this->assertSame('150.00', $vale->fresh()->saldo);
    }

    public function test_vale_vencido_cancelado_ou_sem_codigo_e_recusado(): void
    {
        $venda = $this->venda();
        $this->trocar($venda, [$this->itemDe($venda, $this->calca38) => 1]);
        $vale = $this->naLoja(fn () => Vale::firstOrFail());
        $pagar = fn (?string $codigo) => $this->actingAs($this->vendedor)->post('/vendas', [
            'itens' => [['variacao_id' => $this->camisetaM->id, 'quantidade' => 1]],
            'pagamentos' => [['forma' => 'vale', 'valor' => '50.00', 'vale' => $codigo]],
        ]);

        $pagar(null)->assertSessionHasErrors();
        $pagar('VTNAOEXISTE')->assertSessionHasErrors();

        $this->actingAs($this->vendedor)->post("/vales/{$vale->id}/cancelar")->assertForbidden();
        $this->actingAs($this->admin)->post("/vales/{$vale->id}/cancelar")->assertSessionHasNoErrors();
        $pagar($vale->codigo)->assertSessionHasErrors();

        $vale->update(['cancelado_em' => null, 'validade' => now()->subDay()->toDateString()]);
        $pagar($vale->codigo)->assertSessionHasErrors();
        $this->assertSame('150.00', $vale->fresh()->saldo);
    }

    public function test_vale_de_outra_loja_nao_vale(): void
    {
        $outra = Loja::factory()->create();
        $codigo = app(LojaAtual::class)->comLoja($outra->id, fn () => Vale::create([
            'codigo' => 'VTOUTRA1', 'valor' => 500, 'saldo' => 500, 'validade' => now()->addYear()->toDateString(),
        ])->codigo);

        $this->actingAs($this->vendedor)->post('/vendas', [
            'itens' => [['variacao_id' => $this->camisetaM->id, 'quantidade' => 1]],
            'pagamentos' => [['forma' => 'vale', 'valor' => '50.00', 'vale' => $codigo]],
        ])->assertSessionHasErrors();
        $this->actingAs($this->vendedor)->getJson('/caixa/vale?codigo='.$codigo)->assertNotFound();
    }

    public function test_venda_com_troca_nao_pode_ser_cancelada(): void
    {
        $venda = $this->venda();
        $this->trocar($venda, [$this->itemDe($venda, $this->calca38) => 1]);

        $this->actingAs($this->admin)->post("/vendas/{$venda->id}/cancelar", ['motivo' => 'x'])->assertSessionHasErrors();
        $this->assertFalse($venda->fresh()->cancelada());
    }

    public function test_telas_de_troca_vale_e_busca_pelo_numero(): void
    {
        $venda = $this->venda(quem: $this->admin);
        $cliente = $this->naLoja(fn () => Cliente::factory()->create(['loja_id' => $this->loja->id]));
        $venda->update(['cliente_id' => $cliente->id]);

        // Vendedor acha a venda de outro pelo número do comprovante.
        $this->actingAs($this->vendedor)->get('/trocas/venda?numero='.$venda->numero)->assertRedirect("/vendas/{$venda->id}/troca");
        $this->actingAs($this->vendedor)->get("/vendas/{$venda->id}/troca")->assertInertia(fn (Assert $p) => $p
            ->component('vendas/troca')->has('venda.itens', 2)->where('venda.itens.0.resta', 2));

        $this->trocar($venda, [$this->itemDe($venda, $this->calca38) => 1])->assertRedirect();
        $troca = $this->naLoja(fn () => Troca::with('vale')->firstOrFail());
        $this->assertSame($cliente->id, $troca->vale->cliente_id);

        $this->actingAs($this->vendedor)->get("/trocas/{$troca->id}")->assertInertia(fn (Assert $p) => $p
            ->component('trocas/show')->where('troca.vale.codigo', $troca->vale->codigo));
        $this->actingAs($this->vendedor)->get('/trocas?busca='.$troca->vale->codigo)->assertInertia(fn (Assert $p) => $p
            ->component('trocas/index')->where('vale.saldo', 150)->where('valesAtivos', 1));
        $this->actingAs($this->vendedor)->getJson('/caixa/vale?codigo='.$troca->vale->codigo)->assertOk()->assertJsonPath('situacao', 'ativo');
        $this->actingAs($this->admin)->get("/vendas/{$venda->id}")->assertInertia(fn (Assert $p) => $p->has('venda.trocas', 1));
        $this->actingAs($this->admin)->get("/clientes/{$cliente->id}/editar")->assertInertia(fn (Assert $p) => $p->has('vales', 1));
    }
}
