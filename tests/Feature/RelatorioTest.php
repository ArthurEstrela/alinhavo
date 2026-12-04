<?php

namespace Tests\Feature;

use App\Estoque\RegistrarEntrada;
use App\Models\Cliente;
use App\Models\Loja;
use App\Models\Produto;
use App\Models\User;
use App\Models\Variacao;
use App\Models\Venda;
use App\Support\LojaAtual;
use App\Vendas\CancelarVenda;
use App\Vendas\RegistrarVenda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RelatorioTest extends TestCase
{
    use RefreshDatabase;

    private Loja $loja;

    private User $admin;

    private User $juliana;

    private Variacao $camiseta;

    private Variacao $calca;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(15, 0));
        $this->loja = Loja::factory()->create();
        $this->admin = User::factory()->administrador()->for($this->loja)->create(['name' => 'Admin']);
        $this->juliana = User::factory()->for($this->loja)->create(['name' => 'Juliana']);
        $this->camiseta = Variacao::factory()->create(['produto_id' => Produto::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Camiseta', 'preco_custo' => 25, 'preco_venda' => 50])->id]);
        $this->calca = Variacao::factory()->create(['produto_id' => Produto::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Calça', 'preco_custo' => 70, 'preco_venda' => 140])->id]);

        app(LojaAtual::class)->definir($this->loja->id);
        app(RegistrarEntrada::class)->executar([
            ['variacao_id' => $this->camiseta->id, 'quantidade' => 20, 'custo_unitario' => 25],
            ['variacao_id' => $this->calca->id, 'quantidade' => 20, 'custo_unitario' => 70],
        ], usuarioId: $this->admin->id);

        $vender = app(RegistrarVenda::class);
        // Dia 9: Juliana vende 3 camisetas no Pix.
        $this->travelTo(now()->setDate(2026, 12, 9));
        $vender->executar($this->juliana, [['variacao_id' => $this->camiseta->id, 'quantidade' => 3]], [['forma' => 'pix', 'valor' => 150]]);
        // Dia 10: admin vende 1 calça com 40 de desconto, dinheiro; e uma venda que é cancelada.
        $this->travelTo(now()->setDate(2026, 12, 10));
        $vender->executar($this->admin, [['variacao_id' => $this->calca->id, 'quantidade' => 1]], [['forma' => 'dinheiro', 'valor' => 100, 'recebido' => 100]], 4000);
        $cancelada = $vender->executar($this->juliana, [['variacao_id' => $this->calca->id, 'quantidade' => 2]], [['forma' => 'credito', 'valor' => 280, 'parcelas' => 2]]);
        app(CancelarVenda::class)->executar($cancelada, $this->admin, 'Teste');
    }

    public function test_resumo_do_periodo(): void
    {
        $this->actingAs($this->admin)->get('/relatorios?de=2026-12-09&ate=2026-12-10')->assertInertia(fn ($p) => $p
            ->component('relatorios/index')
            ->where('resumo.vendas', 2)
            ->where('resumo.total', 250)
            ->where('resumo.pecas', 4)
            ->where('resumo.descontos', 40)
            ->where('resumo.lucroBruto', 105) // 250 − (3×25 + 70)
            ->where('resumo.margem', 42)
            ->where('resumo.canceladas', 1)
            ->has('porDia', 2)
            ->where('porDia.0.total', 150)
            ->where('porForma.0.forma', 'Pix')
            ->where('porVendedor.0.nome', 'Juliana')
            ->where('maisVendidos.0.nome', 'Camiseta')
            ->where('maisVendidos.0.pecas', 3)
            ->where('entradas.0.pecas', 40)
            ->where('entradas.0.custo', 1900));
    }

    public function test_so_o_dia_pedido(): void
    {
        $this->actingAs($this->admin)->get('/relatorios?de=2026-12-10&ate=2026-12-10')
            ->assertInertia(fn ($p) => $p->where('resumo.vendas', 1)->where('resumo.total', 100));
    }

    public function test_vendedor_nao_ve_relatorios(): void
    {
        $this->actingAs($this->juliana)->get('/relatorios')->assertForbidden();
    }

    public function test_painel_do_dia_no_inicio(): void
    {
        $this->actingAs($this->admin)->get('/inicio')->assertInertia(fn ($p) => $p->where('hoje.vendas', 1)->where('hoje.total', 100));
        $this->actingAs($this->juliana)->get('/inicio')->assertInertia(fn ($p) => $p->where('hoje.vendas', 0)->where('hoje.somenteMinhas', true));
    }

    public function test_historico_de_compras_do_cliente(): void
    {
        $cliente = Cliente::factory()->create(['loja_id' => $this->loja->id]);
        app(RegistrarVenda::class)->executar($this->juliana, [['variacao_id' => $this->camiseta->id, 'quantidade' => 1]], [['forma' => 'pix', 'valor' => 50]], clienteId: $cliente->id);

        $this->actingAs($this->juliana)->get("/clientes/{$cliente->id}/editar")->assertInertia(fn ($p) => $p
            ->where('historico.compras', 1)
            ->where('historico.total', 50)
            ->has('historico.lista', 1));
    }

    public function test_relatorio_nao_mistura_lojas(): void
    {
        $outra = Loja::factory()->create();
        $this->actingAs(User::factory()->administrador()->for($outra)->create())
            ->get('/relatorios?de=2026-12-01&ate=2026-12-31')
            ->assertInertia(fn ($p) => $p->where('resumo.vendas', 0)->where('maisVendidos', [])->where('entradas', []));
    }
}
