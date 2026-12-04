<?php

namespace Tests\Feature;

use App\Fiscal\DescricaoItem;
use App\Models\Categoria;
use App\Models\Fornecedor;
use App\Models\Loja;
use App\Models\Movimentacao;
use App\Models\NotaEntrada;
use App\Models\Produto;
use App\Models\User;
use App\Models\Variacao;
use App\Models\VinculoFornecedor;
use App\Support\LojaAtual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ConferenciaNotaTest extends TestCase
{
    use RefreshDatabase;

    private Loja $loja;

    private User $admin;

    private Categoria $camisetas;

    private Categoria $calcas;

    private Categoria $bolsas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loja = Loja::factory()->create(['cnpj' => '98765432000198', 'margem_padrao' => 100]);
        $this->admin = User::factory()->administrador()->for($this->loja)->create();
        $this->camisetas = Categoria::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Camisetas']);
        $this->calcas = Categoria::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Calças']);
        $this->bolsas = Categoria::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Bolsas', 'atributo1' => null, 'atributo2' => 'Cor']);
        $this->actingAs($this->admin);
    }

    private function importar(?string $xml = null): NotaEntrada
    {
        $this->post('/notas', [
            'arquivo' => UploadedFile::fake()->createWithContent('nota.xml', $xml ?? file_get_contents(base_path('tests/Fixtures/nfe-exemplo.xml'))),
        ])->assertSessionHasNoErrors();

        return $this->naLoja(fn () => NotaEntrada::query()->latest('id')->firstOrFail());
    }

    private function naLoja(\Closure $f): mixed
    {
        return app(LojaAtual::class)->comLoja($this->loja->id, $f);
    }

    private function item(NotaEntrada $nota, int $numero)
    {
        return $nota->itens()->where('numero_item', $numero)->firstOrFail();
    }

    /** Cadastra os 4 itens: camisetas M e G (1 produto), calça e bolsa. */
    private function cadastrarTudo(NotaEntrada $nota): void
    {
        $this->post("/notas/{$nota->id}/produtos", [
            'nome' => 'Camiseta Básica Algodão', 'categoria_id' => $this->camisetas->id, 'preco_venda' => '49,90',
            'itens' => [
                ['item_id' => $this->item($nota, 1)->id, 'valor1' => 'M', 'valor2' => 'Preta'],
                ['item_id' => $this->item($nota, 2)->id, 'valor1' => 'G', 'valor2' => 'Preta'],
            ],
        ])->assertSessionHasNoErrors();

        $this->post("/notas/{$nota->id}/produtos", [
            'nome' => 'Calça Jeans Skinny', 'categoria_id' => $this->calcas->id, 'preco_venda' => '139,90',
            'itens' => [['item_id' => $this->item($nota, 3)->id, 'valor1' => '38', 'valor2' => 'Azul']],
        ])->assertSessionHasNoErrors();

        $this->post("/notas/{$nota->id}/produtos", [
            'nome' => 'Bolsa Tiracolo', 'categoria_id' => $this->bolsas->id, 'preco_venda' => '79,90',
            'itens' => [['item_id' => $this->item($nota, 4)->id, 'valor1' => null, 'valor2' => 'Caramelo']],
        ])->assertSessionHasNoErrors();
    }

    public function test_sugestao_separa_nome_tamanho_e_cor(): void
    {
        $this->assertSame(['nome' => 'Calça Jeans Feminina Skinny', 'tamanho' => '38', 'cor' => 'Azul'], DescricaoItem::sugerir('CALCA JEANS FEM SKINNY AZUL 38'));
        $this->assertSame(['nome' => 'Vestido Midi', 'tamanho' => 'GG', 'cor' => 'Azul Marinho'], DescricaoItem::sugerir('VESTIDO MIDI AZUL MARINHO TAM GG'));
        $this->assertSame(['nome' => 'Bolsa Tiracolo', 'tamanho' => null, 'cor' => 'Caramelo'], DescricaoItem::sugerir('BOLSA TIRACOLO CARAMELO'));
    }

    public function test_cadastra_produto_com_varios_itens_como_variacoes(): void
    {
        $nota = $this->importar();
        $this->cadastrarTudo($nota);

        $produto = $this->naLoja(fn () => Produto::with('variacoes', 'fornecedor')->where('nome', 'Camiseta Básica Algodão')->firstOrFail());
        $this->assertCount(2, $produto->variacoes);
        $this->assertSame('7891000001011', $produto->variacoes->firstWhere('valor1', 'M')->ean, 'EAN da nota vai para a variação');
        $this->assertSame('24.90', $produto->preco_custo);
        $this->assertSame('61091000', $produto->ncm);
        $this->assertSame('12345678000195', $produto->fornecedor->cnpj, 'RF14: fornecedor criado a partir da nota');
        $this->assertSame(0, $produto->variacoes->sum('quantidade'), 'Estoque só entra ao confirmar');
    }

    public function test_confirmar_soma_estoque_atualiza_preco_e_guarda_vinculos(): void
    {
        $nota = $this->importar();
        $this->cadastrarTudo($nota);
        $calca = $this->naLoja(fn () => Produto::where('nome', 'Calça Jeans Skinny')->firstOrFail());
        $destinoCalca = $this->item($nota, 3)->destinos()->firstOrFail();

        $this->post("/notas/{$nota->id}/confirmar", [
            'quantidades' => [['destino_id' => $destinoCalca->id, 'quantidade' => 5]], // chegou uma a menos
            'precos' => [['produto_id' => $calca->id, 'preco_venda' => '149,90']],
            'atualizar_custo' => true,
        ])->assertSessionHasNoErrors()->assertRedirect("/notas/{$nota->id}");

        $nota->refresh();
        $this->assertSame('confirmada', $nota->situacao);
        $this->assertNotNull($nota->entrada_id);
        $this->assertSame($this->admin->id, $nota->conferida_por);

        $this->naLoja(function () use ($calca) {
            $this->assertSame(10 + 10 + 5 + 5, (int) Variacao::sum('quantidade'));
            $calca->refresh();
            $this->assertSame('149.90', $calca->preco_venda);
            $this->assertSame('83.88', $calca->preco_custo, 'R$ 419,40 da nota ÷ 5 peças que chegaram');
            $this->assertSame(4, Movimentacao::where('tipo', 'entrada_nota')->count());
            $this->assertSame(4, VinculoFornecedor::count());
        });
    }

    public function test_proxima_nota_do_fornecedor_ja_chega_ligada(): void
    {
        $nota = $this->importar();
        $this->cadastrarTudo($nota);
        $this->post("/notas/{$nota->id}/confirmar")->assertSessionHasNoErrors();

        // Mesma nota com outra chave/número: os 4 itens chegam ligados (EAN ou código do fornecedor).
        $xml = str_replace(
            ['52261212345678000195550010000012341000123452', '<nNF>1234</nNF>'],
            ['52261212345678000195550010000012351000123450', '<nNF>1235</nNF>'],
            file_get_contents(base_path('tests/Fixtures/nfe-exemplo.xml')),
        );
        $segunda = $this->importar($xml);

        $this->assertSame(4, $segunda->itens()->whereHas('destinos')->count());
    }

    public function test_item_dividido_em_varios_tamanhos(): void
    {
        $nota = $this->importar();
        $produto = Produto::factory()->create(['loja_id' => $this->loja->id, 'categoria_id' => $this->calcas->id]);
        $v38 = Variacao::factory()->create(['produto_id' => $produto->id, 'valor1' => '38', 'valor2' => 'Azul']);
        $item = $this->item($nota, 3);

        $this->post("/notas/{$nota->id}/itens/{$item->id}/destinos", ['destinos' => [
            ['variacao_id' => $v38->id, 'quantidade' => 2],
            ['produto_id' => $produto->id, 'valor1' => '40', 'valor2' => 'Azul', 'quantidade' => 4], // variação nova
        ]])->assertSessionHasNoErrors();

        $this->assertSame(2, $item->destinos()->count());
        $this->assertSame(2, $produto->variacoes()->count());

        $this->patch("/notas/{$nota->id}/itens/{$this->item($nota, 1)->id}/ignorar", ['ignorado' => true])->assertSessionHasNoErrors();
        $this->patch("/notas/{$nota->id}/itens/{$this->item($nota, 2)->id}/ignorar", ['ignorado' => true]);
        $this->patch("/notas/{$nota->id}/itens/{$this->item($nota, 4)->id}/ignorar", ['ignorado' => true]);

        $this->post("/notas/{$nota->id}/confirmar")->assertSessionHasNoErrors();

        $this->assertSame(2, (int) $v38->fresh()->quantidade);
        $this->assertSame(4, (int) $produto->variacoes()->where('valor1', '40')->value('quantidade'));
        $this->assertSame(0, $this->naLoja(fn () => VinculoFornecedor::count()), 'Item dividido não vira vínculo');
    }

    public function test_nao_confirma_com_item_sem_produto(): void
    {
        $nota = $this->importar();

        $this->post("/notas/{$nota->id}/confirmar")
            ->assertSessionHasErrors(['conferencia' => 'O item 1 (CAMISETA BASICA ALGODAO PRETA M) ainda não foi ligado a um produto. Ligue, cadastre ou tire da entrada.']);

        $this->assertSame('pendente', $nota->fresh()->situacao);
    }

    public function test_nao_confirma_duas_vezes(): void
    {
        $nota = $this->importar();
        $this->cadastrarTudo($nota);
        $this->post("/notas/{$nota->id}/confirmar")->assertSessionHasNoErrors();
        $this->post("/notas/{$nota->id}/confirmar")->assertSessionHasErrors(['conferencia' => 'Esta nota já foi conferida e o estoque já entrou.']);

        $this->assertSame(31, $this->naLoja(fn () => (int) Variacao::sum('quantidade')), '10 + 10 + 6 + 5, uma vez só');
    }

    public function test_descartar_e_reabrir(): void
    {
        $nota = $this->importar();

        $this->post("/notas/{$nota->id}/descartar")->assertSessionHasNoErrors();
        $this->assertSame('descartada', $nota->fresh()->situacao);
        $this->post("/notas/{$nota->id}/confirmar")->assertSessionHasErrors('conferencia');

        $this->post("/notas/{$nota->id}/reabrir")->assertSessionHasNoErrors();
        $this->assertSame('pendente', $nota->fresh()->situacao);
    }

    public function test_item_de_outra_nota_ou_variacao_de_outra_loja_sao_recusados(): void
    {
        $nota = $this->importar();
        $outraLoja = Loja::factory()->create();
        $variacaoAlheia = Variacao::factory()->create(['produto_id' => Produto::factory()->create(['loja_id' => $outraLoja->id])->id]);

        $this->post("/notas/{$nota->id}/itens/{$this->item($nota, 1)->id}/destinos", ['destinos' => [
            ['variacao_id' => $variacaoAlheia->id, 'quantidade' => 1],
        ]])->assertSessionHasErrors('conferencia');

        $xml = str_replace('52261212345678000195550010000012341000123452', '52261212345678000195550010000012351000123450', file_get_contents(base_path('tests/Fixtures/nfe-exemplo.xml')));
        $outraNota = $this->importar($xml);

        $this->post("/notas/{$nota->id}/itens/{$this->item($outraNota, 1)->id}/destinos", ['destinos' => [['variacao_id' => 1, 'quantidade' => 1]]])
            ->assertNotFound();
    }

    public function test_vendedor_nao_confere(): void
    {
        $nota = $this->importar();
        $this->actingAs(User::factory()->for($this->loja)->create())
            ->post("/notas/{$nota->id}/confirmar")->assertForbidden();
    }

    public function test_tela_de_conferencia(): void
    {
        $nota = $this->importar();

        $this->get("/notas/{$nota->id}")->assertInertia(fn ($p) => $p
            ->component('notas/show')
            ->has('nota.itens', 4)
            ->has('categorias', 3)
            ->where('nota.itens.2.sugestao.cor', 'Azul')
            ->where('margemPadrao', 100));
    }
}
