<?php

namespace Tests\Feature;

use App\Enums\TipoMovimentacao;
use App\Estoque\Estoque;
use App\Models\Cliente;
use App\Models\Loja;
use App\Models\Movimentacao;
use App\Models\Produto;
use App\Models\User;
use App\Models\Variacao;
use App\Models\Venda;
use App\Support\LojaAtual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VendaTest extends TestCase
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

        $this->loja = Loja::factory()->create(['desconto_maximo_vendedor' => 10, 'parcelas_maximas' => 4]);
        $this->admin = User::factory()->administrador()->for($this->loja)->create();
        $this->vendedor = User::factory()->for($this->loja)->create();

        $camiseta = Produto::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Camiseta básica', 'preco_custo' => 24.90, 'preco_venda' => 49.90]);
        $calca = Produto::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Calça jeans', 'preco_custo' => 69.90, 'preco_venda' => 139.90]);
        $this->camisetaM = Variacao::factory()->create(['produto_id' => $camiseta->id, 'valor1' => 'M', 'valor2' => 'Preta', 'ean' => '7891000001011']);
        $this->calca38 = Variacao::factory()->create(['produto_id' => $calca->id, 'valor1' => '38', 'valor2' => 'Azul']);

        app(LojaAtual::class)->comLoja($this->loja->id, function () {
            app(Estoque::class)->movimentar($this->camisetaM, 5, TipoMovimentacao::EntradaManual, usuarioId: $this->admin->id);
            app(Estoque::class)->movimentar($this->calca38, 1, TipoMovimentacao::EntradaManual, usuarioId: $this->admin->id);
        });
    }

    private function naLoja(\Closure $f): mixed
    {
        return app(LojaAtual::class)->comLoja($this->loja->id, $f);
    }

    private function vender(array $dados, ?User $quem = null)
    {
        return $this->actingAs($quem ?? $this->vendedor)->post('/vendas', $dados);
    }

    private function saldo(Variacao $v): int
    {
        return (int) $v->fresh()->quantidade;
    }

    public function test_venda_em_dinheiro_com_troco_baixa_o_estoque(): void
    {
        // 2 camisetas (99,80) + 1 calça (139,90) = 239,70; cliente dá 250.
        $this->vender([
            'itens' => [['variacao_id' => $this->camisetaM->id, 'quantidade' => 2], ['variacao_id' => $this->calca38->id, 'quantidade' => 1]],
            'pagamentos' => [['forma' => 'dinheiro', 'valor' => '239.70', 'recebido' => '250']],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $venda = $this->naLoja(fn () => Venda::with('itens', 'pagamentos')->firstOrFail());
        $this->assertSame(1, $venda->numero);
        $this->assertSame('239.70', $venda->total);
        $this->assertSame('10.30', $venda->troco);
        $this->assertSame($this->vendedor->id, $venda->vendedor_id);
        $this->assertSame('24.90', $venda->itens[0]->custo_unitario, 'Custo guardado para a margem');
        $this->assertSame(3, $this->saldo($this->camisetaM));
        $this->assertSame(0, $this->saldo($this->calca38));
        $this->assertSame(2, $this->naLoja(fn () => Movimentacao::where('tipo', 'venda')->count()));
    }

    public function test_pagamento_dividido_pix_e_credito_parcelado(): void
    {
        $this->vender([
            'itens' => [['variacao_id' => $this->calca38->id, 'quantidade' => 1]],
            'pagamentos' => [['forma' => 'pix', 'valor' => '39.90'], ['forma' => 'credito', 'valor' => '100.00', 'parcelas' => 3]],
        ])->assertSessionHasNoErrors();

        $pagamentos = $this->naLoja(fn () => Venda::firstOrFail()->pagamentos);
        $this->assertSame(3, $pagamentos[1]->parcelas);
    }

    public function test_pagamento_tem_que_fechar_com_o_total(): void
    {
        $itens = [['variacao_id' => $this->camisetaM->id, 'quantidade' => 1]];

        $this->vender(['itens' => $itens, 'pagamentos' => [['forma' => 'pix', 'valor' => '40']]])
            ->assertSessionHasErrors(['venda' => 'Falta receber R$ 9,90.']);
        $this->vender(['itens' => $itens, 'pagamentos' => [['forma' => 'debito', 'valor' => '60']]])
            ->assertSessionHasErrors('venda');
        $this->vender(['itens' => $itens, 'pagamentos' => [['forma' => 'credito', 'valor' => '49.90', 'parcelas' => 5]]])
            ->assertSessionHasErrors(['venda' => 'No crédito, no máximo 4x.']);

        $this->assertSame(5, $this->saldo($this->camisetaM));
    }

    public function test_desconto_do_vendedor_tem_limite_e_o_do_admin_nao(): void
    {
        $itens = [['variacao_id' => $this->camisetaM->id, 'quantidade' => 2]]; // 99,80; 10% = 9,98

        $this->vender(['itens' => $itens, 'desconto' => '9.98', 'pagamentos' => [['forma' => 'pix', 'valor' => '89.82']]])->assertSessionHasNoErrors();
        $this->vender(['itens' => $itens, 'desconto' => '10', 'pagamentos' => [['forma' => 'pix', 'valor' => '89.80']]])
            ->assertSessionHasErrors(['venda' => 'O desconto passa do limite do vendedor (10% = R$ 9,98). Chame o administrador.']);
        $this->vender(['itens' => $itens, 'desconto' => '49.80', 'pagamentos' => [['forma' => 'pix', 'valor' => '50']]], $this->admin)->assertSessionHasNoErrors();
    }

    public function test_sem_estoque_a_venda_inteira_volta(): void
    {
        $this->vender([
            'itens' => [['variacao_id' => $this->camisetaM->id, 'quantidade' => 1], ['variacao_id' => $this->calca38->id, 'quantidade' => 2]],
            'pagamentos' => [['forma' => 'pix', 'valor' => '329.70']],
        ])->assertSessionHasErrors(['venda' => 'Sem estoque de Calça jeans 38 · Azul: só há 1.']);

        $this->assertSame(5, $this->saldo($this->camisetaM), 'A camiseta não saiu');
        $this->assertSame(0, $this->naLoja(fn () => Venda::count()));
    }

    public function test_mesma_peca_lida_duas_vezes_vira_uma_linha(): void
    {
        $this->vender([
            'itens' => [['variacao_id' => $this->camisetaM->id, 'quantidade' => 1], ['variacao_id' => $this->camisetaM->id, 'quantidade' => 1]],
            'pagamentos' => [['forma' => 'pix', 'valor' => '99.80']],
        ])->assertSessionHasNoErrors();

        $this->assertCount(1, $this->naLoja(fn () => Venda::firstOrFail()->itens));
    }

    public function test_peca_de_outra_loja_e_recusada(): void
    {
        $alheia = Variacao::factory()->create(['produto_id' => Produto::factory()->create()->id]);

        $this->vender(['itens' => [['variacao_id' => $alheia->id, 'quantidade' => 1]], 'pagamentos' => [['forma' => 'pix', 'valor' => '49.90']]])
            ->assertSessionHasErrors('venda');
    }

    public function test_numero_da_venda_e_sequencial_por_loja(): void
    {
        $dados = ['itens' => [['variacao_id' => $this->camisetaM->id, 'quantidade' => 1]], 'pagamentos' => [['forma' => 'pix', 'valor' => '49.90']]];
        $this->vender($dados);
        $this->vender($dados);

        $outraLoja = Loja::factory()->create();
        $outroAdmin = User::factory()->administrador()->for($outraLoja)->create();
        $v = Variacao::factory()->create(['produto_id' => Produto::factory()->create(['loja_id' => $outraLoja->id, 'preco_venda' => 10])->id]);
        app(LojaAtual::class)->comLoja($outraLoja->id, fn () => app(Estoque::class)->movimentar($v, 1, TipoMovimentacao::EntradaManual, usuarioId: $outroAdmin->id));
        $this->vender(['itens' => [['variacao_id' => $v->id, 'quantidade' => 1]], 'pagamentos' => [['forma' => 'pix', 'valor' => '10']]], $outroAdmin)->assertSessionHasNoErrors();

        $this->assertSame([1, 2], $this->naLoja(fn () => Venda::orderBy('id')->pluck('numero')->all()));
        $this->assertSame([1], app(LojaAtual::class)->comLoja($outraLoja->id, fn () => Venda::pluck('numero')->all()));
    }

    public function test_cancelar_so_admin_e_as_pecas_voltam(): void
    {
        $this->vender(['itens' => [['variacao_id' => $this->camisetaM->id, 'quantidade' => 2]], 'pagamentos' => [['forma' => 'pix', 'valor' => '99.80']]]);
        $venda = $this->naLoja(fn () => Venda::firstOrFail());

        $this->actingAs($this->vendedor)->post("/vendas/{$venda->id}/cancelar", ['motivo' => 'Desistiu'])->assertForbidden();
        $this->actingAs($this->admin)->post("/vendas/{$venda->id}/cancelar", [])->assertSessionHasErrors('motivo');
        $this->actingAs($this->admin)->post("/vendas/{$venda->id}/cancelar", ['motivo' => 'Cliente desistiu'])->assertSessionHasNoErrors();

        $this->assertSame(5, $this->saldo($this->camisetaM));
        $this->assertSame('cancelada', $venda->fresh()->situacao);
        $this->assertSame(1, $this->naLoja(fn () => Movimentacao::where('tipo', 'cancelamento_venda')->count()));

        $this->actingAs($this->admin)->post("/vendas/{$venda->id}/cancelar", ['motivo' => 'De novo'])
            ->assertSessionHasErrors(['venda' => 'Esta venda já foi cancelada.']);
        $this->assertSame(5, $this->saldo($this->camisetaM));
    }

    public function test_vendedor_ve_so_as_proprias_vendas(): void
    {
        $dados = ['itens' => [['variacao_id' => $this->camisetaM->id, 'quantidade' => 1]], 'pagamentos' => [['forma' => 'pix', 'valor' => '49.90']]];
        $this->vender($dados, $this->admin);
        $this->vender($dados);
        $daAdmin = $this->naLoja(fn () => Venda::where('vendedor_id', $this->admin->id)->firstOrFail());

        $this->actingAs($this->vendedor)->get('/vendas')->assertInertia(fn ($p) => $p->has('vendas.data', 1)->where('resumo.total', 49.9));
        $this->actingAs($this->admin)->get('/vendas')->assertInertia(fn ($p) => $p->has('vendas.data', 2)->where('resumo.quantidade', 2));
        $this->actingAs($this->vendedor)->get("/vendas/{$daAdmin->id}")->assertForbidden();
    }

    public function test_busca_do_caixa_por_codigo_de_barras_e_nome(): void
    {
        $this->actingAs($this->vendedor);

        $this->getJson('/caixa/buscar?termo=7891000001011')->assertJsonPath('exato.variacaoId', $this->camisetaM->id)->assertJsonPath('exato.preco', 49.9)->assertJsonPath('exato.estoque', 5);
        $this->getJson('/caixa/buscar?termo='.$this->calca38->fresh()->codigo_barras)->assertJsonPath('exato.variacaoId', $this->calca38->id);
        $this->getJson('/caixa/buscar?termo=calça')->assertJsonPath('exato', null)->assertJsonPath('lista.0.produto', 'Calça jeans');
    }

    public function test_cadastro_rapido_de_cliente_no_caixa(): void
    {
        $this->actingAs($this->vendedor)->from('/caixa')->post('/clientes', [
            'nome' => 'Fernanda Rocha', 'cpf' => '529.982.247-25', 'telefone' => '(64) 99233-8871', 'caixa' => true,
        ])->assertRedirect('/caixa')->assertSessionHas('clienteCriado.nome', 'Fernanda Rocha');

        $cliente = $this->naLoja(fn () => Cliente::firstOrFail());
        $this->vender(['itens' => [['variacao_id' => $this->camisetaM->id, 'quantidade' => 1]], 'cliente_id' => $cliente->id, 'pagamentos' => [['forma' => 'pix', 'valor' => '49.90']]])
            ->assertSessionHasNoErrors();
        $this->assertSame($cliente->id, $this->naLoja(fn () => Venda::firstOrFail()->cliente_id));
    }

    public function test_telas_do_caixa_e_comprovante(): void
    {
        $this->actingAs($this->vendedor)->get('/caixa')->assertInertia(fn ($p) => $p->component('vendas/caixa')->where('descontoMaximo', 10)->has('vendedores', 2));
        $this->actingAs($this->admin)->get('/caixa')->assertInertia(fn ($p) => $p->where('descontoMaximo', 100));

        $this->vender(['itens' => [['variacao_id' => $this->camisetaM->id, 'quantidade' => 1]], 'pagamentos' => [['forma' => 'dinheiro', 'valor' => '49.90', 'recebido' => '50']]]);
        $venda = $this->naLoja(fn () => Venda::firstOrFail());

        $this->actingAs($this->vendedor)->get("/vendas/{$venda->id}/comprovante")->assertInertia(fn ($p) => $p
            ->component('vendas/comprovante')
            ->where('venda.numero', '000001')
            ->where('venda.troco', 0.1)
            ->where('venda.itens.0.variacao', 'M · Preta'));
    }
}
