<?php

namespace Tests\Feature;

use App\Caixa\ControleCaixa;
use App\Enums\TipoMovimentacao;
use App\Estoque\Estoque;
use App\Models\Caixa;
use App\Models\CaixaMovimento;
use App\Models\Loja;
use App\Models\Produto;
use App\Models\User;
use App\Models\Variacao;
use App\Models\Venda;
use App\Support\LojaAtual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CaixaTest extends TestCase
{
    use RefreshDatabase;

    private Loja $loja;

    private User $admin;

    private User $vendedor;

    private Variacao $peca;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loja = Loja::factory()->comCaixa()->create(['prazo_troca_dias' => 30]);
        $this->admin = User::factory()->administrador()->for($this->loja)->create();
        $this->vendedor = User::factory()->for($this->loja)->create();

        $produto = Produto::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Camiseta', 'preco_custo' => 10, 'preco_venda' => 50]);
        $this->peca = Variacao::factory()->create(['produto_id' => $produto->id, 'valor1' => 'M', 'valor2' => 'Preta']);
        $this->naLoja(fn () => app(Estoque::class)->movimentar($this->peca, 50, TipoMovimentacao::EntradaManual, usuarioId: $this->admin->id));
    }

    private function naLoja(\Closure $f): mixed
    {
        return app(LojaAtual::class)->comLoja($this->loja->id, $f);
    }

    private function abrir(string $troco = '100.00', ?User $quem = null)
    {
        return $this->actingAs($quem ?? $this->vendedor)->post('/caixa/abrir', ['troco' => $troco]);
    }

    /** Vende peças de R$ 50 numa forma só. */
    private function vender(string $forma, int $pecas = 1, ?string $recebido = null)
    {
        return $this->actingAs($this->vendedor)->post('/vendas', [
            'itens' => [['variacao_id' => $this->peca->id, 'quantidade' => $pecas]],
            'pagamentos' => [array_filter(['forma' => $forma, 'valor' => number_format(50 * $pecas, 2, '.', ''), 'recebido' => $recebido])],
        ]);
    }

    private function caixa(): Caixa
    {
        return $this->naLoja(fn () => Caixa::latest('id')->firstOrFail());
    }

    private function ultimaVenda(): Venda
    {
        return $this->naLoja(fn () => Venda::latest('id')->firstOrFail());
    }

    public function test_so_vende_com_o_caixa_aberto_e_a_venda_entra_no_caixa(): void
    {
        $this->actingAs($this->vendedor)->get('/caixa')->assertInertia(fn (Assert $p) => $p->component('vendas/caixa')->where('caixa', null));
        $this->vender('pix')->assertSessionHasErrors();
        $this->assertSame(0, $this->naLoja(fn () => Venda::count()));

        $this->abrir()->assertSessionHasNoErrors();
        $this->abrir()->assertSessionHasErrors('caixa');
        $caixa = $this->caixa();
        $this->assertSame(1, $caixa->numero);
        $this->assertSame('100.00', $caixa->troco_inicial);

        $this->actingAs($this->vendedor)->get('/caixa')->assertInertia(fn (Assert $p) => $p->where('caixa.id', $caixa->id));
        $this->vender('pix')->assertSessionHasNoErrors();
        $this->assertSame($caixa->id, $this->ultimaVenda()->caixa_id);
    }

    public function test_loja_sem_controle_vende_direto(): void
    {
        $this->loja->update(['controle_caixa' => false]);

        $this->actingAs($this->vendedor)->get('/caixa')->assertInertia(fn (Assert $p) => $p->where('caixa', false));
        $this->vender('pix')->assertSessionHasNoErrors();
        $this->assertNull($this->ultimaVenda()->caixa_id);
    }

    public function test_fechamento_confere_o_esperado_de_cada_forma(): void
    {
        $this->abrir('100.00');
        $this->vender('dinheiro', 1, '100.00')->assertSessionHasNoErrors(); // R$ 50 com troco de 50
        $this->vender('pix', 2)->assertSessionHasNoErrors();               // R$ 100
        $this->vender('credito')->assertSessionHasNoErrors();             // R$ 50
        $this->actingAs($this->vendedor)->post('/caixa/movimento', ['tipo' => 'suprimento', 'valor' => '20', 'motivo' => 'Moedas'])->assertSessionHasNoErrors();
        $this->actingAs($this->vendedor)->post('/caixa/movimento', ['tipo' => 'sangria', 'valor' => '40', 'motivo' => 'Depósito'])->assertSessionHasNoErrors();
        $this->actingAs($this->vendedor)->post('/caixa/movimento', ['tipo' => 'sangria', 'valor' => '500', 'motivo' => 'Demais'])->assertSessionHasErrors('caixa');
        $this->actingAs($this->vendedor)->post('/caixa/movimento', ['tipo' => 'sangria', 'valor' => '10', 'motivo' => ''])->assertSessionHasErrors('motivo');

        // Dinheiro esperado: 100 + 50 + 20 − 40 = 130. Contou 128: falta de 2.
        $caixa = $this->caixa();
        $this->actingAs($this->vendedor)->post("/caixas/{$caixa->id}/fechar", [
            'contado' => ['dinheiro' => '128.00', 'pix' => '100.00', 'debito' => null, 'credito' => '50.00'],
            'observacao' => 'Faltou moeda',
        ])->assertRedirect("/caixas/{$caixa->id}");

        $caixa->refresh();
        $this->assertFalse($caixa->aberto());
        $this->assertSame('-2.00', $caixa->diferenca_dinheiro);
        $this->assertSame('130.00', $caixa->esperado['dinheiro']);
        $this->assertSame('100.00', $caixa->esperado['pix']);
        $this->assertSame('50.00', $caixa->esperado['credito']);
        $this->assertNull($caixa->contado['debito']);

        // Fechado: não vende, não fecha de novo, não movimenta.
        $this->vender('pix')->assertSessionHasErrors();
        $this->actingAs($this->vendedor)->post("/caixas/{$caixa->id}/fechar", ['contado' => ['dinheiro' => '0']])->assertSessionHasErrors('caixa');
        $this->actingAs($this->vendedor)->post('/caixa/movimento', ['tipo' => 'suprimento', 'valor' => '5', 'motivo' => 'x'])->assertSessionHasErrors('caixa');

        $this->actingAs($this->vendedor)->get("/caixas/{$caixa->id}")->assertInertia(fn (Assert $p) => $p
            ->component('caixas/show')->where('caixa.diferenca', -2)->where('caixa.qtdVendas', 3)->where('caixa.formas.0.esperado', 130));
        $this->actingAs($this->admin)->get('/caixas')->assertInertia(fn (Assert $p) => $p->has('caixas.data', 1)->where('caixas.data.0.diferenca', -2));
    }

    public function test_vendedor_fecha_sem_ver_o_esperado(): void
    {
        $this->abrir();
        $this->vender('dinheiro');
        $caixa = $this->caixa();

        $this->actingAs($this->vendedor)->get("/caixas/{$caixa->id}/fechar")->assertInertia(fn (Assert $p) => $p
            ->component('caixas/fechar')->where('caixa.cego', true)->where('caixa.vendido', null)
            ->where('caixa.formas.0.esperado', null)->where('caixa.formas.0.vendas', null));
        $this->actingAs($this->admin)->get("/caixas/{$caixa->id}/fechar")->assertInertia(fn (Assert $p) => $p
            ->where('caixa.cego', false)->where('caixa.formas.0.esperado', 150));

        // Caixa aberto e histórico: só o administrador acompanha.
        $this->actingAs($this->vendedor)->get("/caixas/{$caixa->id}")->assertForbidden();
        $this->actingAs($this->vendedor)->get('/caixas')->assertForbidden();
        $this->actingAs($this->admin)->get("/caixas/{$caixa->id}")->assertOk();
    }

    public function test_venda_cancelada_sai_das_contas_ou_devolve_da_gaveta_de_hoje(): void
    {
        $this->abrir('100.00');
        $this->vender('dinheiro');
        $this->vender('dinheiro');
        [$primeira, $segunda] = $this->naLoja(fn () => Venda::orderBy('id')->get()->all());

        // No mesmo caixa: a venda cancelada só sai das contas.
        $this->actingAs($this->admin)->post("/vendas/{$primeira->id}/cancelar", ['motivo' => 'Desistiu'])->assertSessionHasNoErrors();
        $caixa1 = $this->caixa();
        $this->actingAs($this->admin)->post("/caixas/{$caixa1->id}/fechar", ['contado' => ['dinheiro' => '150.00']]);
        $this->assertSame('150.00', $caixa1->fresh()->esperado['dinheiro']);
        $this->assertSame('0.00', $caixa1->fresh()->diferenca_dinheiro);

        // Caixa de ontem fechado: precisa de um caixa aberto para devolver o dinheiro.
        $this->actingAs($this->admin)->post("/vendas/{$segunda->id}/cancelar", ['motivo' => 'Defeito'])->assertSessionHasErrors();
        $this->assertFalse($segunda->fresh()->cancelada());

        $this->abrir('30.00');
        $this->actingAs($this->admin)->post("/vendas/{$segunda->id}/cancelar", ['motivo' => 'Defeito'])->assertSessionHasErrors(); // gaveta só tem 30
        $this->actingAs($this->vendedor)->post('/caixa/movimento', ['tipo' => 'suprimento', 'valor' => '20', 'motivo' => 'Troco']);
        $this->actingAs($this->admin)->post("/vendas/{$segunda->id}/cancelar", ['motivo' => 'Defeito'])->assertSessionHasNoErrors();

        $caixa2 = $this->caixa();
        $devolucao = $this->naLoja(fn () => CaixaMovimento::where('tipo', 'devolucao')->firstOrFail());
        $this->assertSame($caixa2->id, $devolucao->caixa_id);
        $this->assertSame('50.00', $devolucao->valor);
        $this->assertSame(0, app(ControleCaixa::class)->resumo($caixa2)['esperado']['dinheiro']);
        $this->assertSame('150.00', $caixa1->fresh()->esperado['dinheiro'], 'O fechamento de ontem não muda');
    }

    public function test_troca_com_dinheiro_de_volta_sai_da_gaveta(): void
    {
        $this->abrir('0.00');
        $this->vender('pix');
        $venda = $this->naLoja(fn () => Venda::with('itens')->latest('id')->firstOrFail());
        $item = $venda->itens[0]->id;

        // Gaveta vazia: não tem como devolver em dinheiro.
        $this->actingAs($this->admin)->post("/vendas/{$venda->id}/troca", ['itens' => [$item => 1], 'destino' => 'dinheiro', 'motivo' => 'defeito'])
            ->assertSessionHasErrors('troca');

        $this->actingAs($this->admin)->post('/caixa/movimento', ['tipo' => 'suprimento', 'valor' => '50', 'motivo' => 'Troco']);
        $this->actingAs($this->admin)->post("/vendas/{$venda->id}/troca", ['itens' => [$item => 1], 'destino' => 'dinheiro', 'motivo' => 'defeito'])
            ->assertSessionHasNoErrors();

        $mov = $this->naLoja(fn () => CaixaMovimento::where('tipo', 'devolucao')->firstOrFail());
        $this->assertSame('50.00', $mov->valor);
        $this->assertSame(0, app(ControleCaixa::class)->resumo($this->caixa())['esperado']['dinheiro']);
    }

    public function test_caixa_e_por_loja(): void
    {
        $outra = Loja::factory()->comCaixa()->create();
        $vendedorOutra = User::factory()->for($outra)->create();
        $this->actingAs($vendedorOutra)->post('/caixa/abrir', ['troco' => '10'])->assertSessionHasNoErrors();

        // O caixa aberto da outra loja não serve aqui.
        $this->vender('pix')->assertSessionHasErrors();
        $outroCaixa = app(LojaAtual::class)->comLoja($outra->id, fn () => Caixa::firstOrFail());
        $this->actingAs($this->admin)->get("/caixas/{$outroCaixa->id}")->assertNotFound();
        $this->actingAs($this->vendedor)->post("/caixas/{$outroCaixa->id}/fechar", ['contado' => ['dinheiro' => '10']])->assertNotFound();
    }
}
