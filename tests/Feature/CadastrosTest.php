<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Fornecedor;
use App\Models\Loja;
use App\Models\Produto;
use App\Models\User;
use App\Models\Variacao;
use App\Support\CodigoBarras;
use App\Support\LojaAtual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CadastrosTest extends TestCase
{
    use RefreshDatabase;

    private Loja $loja;

    private User $admin;

    private User $vendedor;

    private Categoria $camisetas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loja = Loja::factory()->create(['margem_padrao' => 100]);
        $this->admin = User::factory()->administrador()->for($this->loja)->create();
        $this->vendedor = User::factory()->for($this->loja)->create();
        $this->camisetas = Categoria::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Camisetas']);
    }

    private function produtoValido(array $extra = []): array
    {
        return array_merge([
            'nome' => 'Camiseta básica algodão',
            'categoria_id' => $this->camisetas->id,
            'fornecedor_id' => null,
            'ncm' => '6109.10.00',
            'preco_custo' => '24,90',
            'preco_venda' => '49,90',
            'variacoes' => [
                ['valor1' => 'M', 'valor2' => 'Preta', 'ean' => '7891000001011'],
                ['valor1' => 'G', 'valor2' => 'Preta', 'ean' => null],
            ],
        ], $extra);
    }

    // Produtos -------------------------------------------------------------------

    public function test_admin_cadastra_produto_com_variacoes_e_codigos(): void
    {
        $this->actingAs($this->admin)->post('/produtos', $this->produtoValido())
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $produto = app(LojaAtual::class)->comLoja($this->loja->id, fn () => Produto::with('variacoes')->firstOrFail());

        $this->assertSame(1, $produto->codigo);
        $this->assertSame('24.90', $produto->preco_custo);
        $this->assertSame('61091000', $produto->ncm);
        $this->assertCount(2, $produto->variacoes);

        $comEan = $produto->variacoes->firstWhere('valor1', 'M');
        $semEan = $produto->variacoes->firstWhere('valor1', 'G');
        $this->assertSame('7891000001011', $comEan->codigoEtiqueta());
        $this->assertTrue(CodigoBarras::gtinValido($semEan->codigoEtiqueta()));
        $this->assertStringStartsWith('2', $semEan->codigoEtiqueta());
    }

    public function test_codigo_interno_e_sequencial_por_loja(): void
    {
        $outraLoja = Loja::factory()->create();
        Produto::factory()->create(['loja_id' => $outraLoja->id]);
        Produto::factory()->create(['loja_id' => $outraLoja->id]);

        $this->actingAs($this->admin)->post('/produtos', $this->produtoValido());

        $produto = app(LojaAtual::class)->comLoja($this->loja->id, fn () => Produto::firstOrFail());
        $this->assertSame(1, $produto->codigo);
    }

    public function test_ean_invalido_ou_repetido_e_recusado(): void
    {
        $this->actingAs($this->admin)->post('/produtos', $this->produtoValido([
            'variacoes' => [['valor1' => 'M', 'valor2' => 'Preta', 'ean' => '7891000001012']],
        ]))->assertSessionHasErrors('variacoes.0.ean');

        $this->actingAs($this->admin)->post('/produtos', $this->produtoValido([
            'variacoes' => [
                ['valor1' => 'M', 'valor2' => 'Preta', 'ean' => null],
                ['valor1' => 'm', 'valor2' => 'preta', 'ean' => null],
            ],
        ]))->assertSessionHasErrors('variacoes');
    }

    public function test_variacao_que_sai_da_grade_fica_inativa(): void
    {
        $this->actingAs($this->admin)->post('/produtos', $this->produtoValido());
        $produto = app(LojaAtual::class)->comLoja($this->loja->id, fn () => Produto::with('variacoes')->firstOrFail());
        $m = $produto->variacoes->firstWhere('valor1', 'M');

        $this->actingAs($this->admin)->put("/produtos/{$produto->id}", $this->produtoValido([
            'variacoes' => [['id' => $m->id, 'valor1' => 'M', 'valor2' => 'Preta', 'ean' => '7891000001011']],
        ]))->assertSessionHasNoErrors();

        $ativas = app(LojaAtual::class)->comLoja($this->loja->id, fn () => Variacao::where('ativa', true)->pluck('valor1')->all());
        $this->assertSame(['M'], $ativas);
    }

    public function test_categoria_de_outra_loja_e_recusada(): void
    {
        $alheia = Categoria::factory()->create();

        $this->actingAs($this->admin)->post('/produtos', $this->produtoValido(['categoria_id' => $alheia->id]))
            ->assertSessionHasErrors('categoria_id');
    }

    public function test_busca_por_nome_codigo_codigo_de_barras_e_categoria(): void
    {
        $this->actingAs($this->admin)->post('/produtos', $this->produtoValido());
        $bolsas = Categoria::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Bolsas']);
        $this->actingAs($this->admin)->post('/produtos', $this->produtoValido([
            'nome' => 'Tiracolo caramelo',
            'categoria_id' => $bolsas->id,
            'variacoes' => [['valor1' => null, 'valor2' => 'Caramelo']],
        ]));

        foreach (['camiseta' => 1, '7891000001011' => 1, '00002' => 1, 'bolsas' => 1, 'inexistente' => 0] as $termo => $esperado) {
            $this->actingAs($this->vendedor)->get('/produtos?busca='.urlencode($termo))
                ->assertOk()
                ->assertInertia(fn ($p) => $p->has('produtos.data', $esperado));
        }
    }

    public function test_vendedor_consulta_mas_nao_cadastra_produto(): void
    {
        $this->actingAs($this->vendedor)->get('/produtos')->assertOk()
            ->assertInertia(fn ($p) => $p->component('produtos/index'));
        $this->actingAs($this->vendedor)->post('/produtos', $this->produtoValido())->assertForbidden();
        $this->actingAs($this->vendedor)->get('/produtos/novo')->assertForbidden();
    }

    public function test_vendedor_nao_ve_preco_de_custo(): void
    {
        Produto::factory()->create(['loja_id' => $this->loja->id, 'categoria_id' => $this->camisetas->id]);

        $this->actingAs($this->vendedor)->get('/produtos')
            ->assertInertia(fn ($p) => $p->where('produtos.data.0.precoCusto', null));
    }

    public function test_produto_de_outra_loja_da_404(): void
    {
        $alheio = Produto::factory()->create();

        $this->actingAs($this->admin)->get("/produtos/{$alheio->id}/editar")->assertNotFound();
        $this->actingAs($this->admin)->patch("/produtos/{$alheio->id}/situacao")->assertNotFound();
    }

    // Fornecedores -----------------------------------------------------------------

    public function test_fornecedor_aceita_cnpj_alfanumerico_e_nao_repete(): void
    {
        $dados = ['cnpj' => '12.ABC.345/01DE-35', 'razao_social' => 'Confecções Exemplo Ltda'];

        $this->actingAs($this->admin)->post('/fornecedores', $dados)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/fornecedores', $dados)->assertSessionHasErrors('cnpj');
        $this->actingAs($this->admin)->post('/fornecedores', ['cnpj' => '12.345.678/0001-00', 'razao_social' => 'X'])
            ->assertSessionHasErrors('cnpj');

        $salvo = app(LojaAtual::class)->comLoja($this->loja->id, fn () => Fornecedor::firstOrFail());
        $this->assertSame('12ABC34501DE35', $salvo->cnpj);
    }

    public function test_mesmo_cnpj_pode_existir_em_lojas_diferentes(): void
    {
        Fornecedor::factory()->create(['cnpj' => '12345678000195']);

        $this->actingAs($this->admin)->post('/fornecedores', ['cnpj' => '12.345.678/0001-95', 'razao_social' => 'Outro'])
            ->assertSessionHasNoErrors();
    }

    public function test_busca_de_fornecedor_por_cnpj(): void
    {
        Fornecedor::factory()->create(['loja_id' => $this->loja->id, 'cnpj' => '12345678000195', 'razao_social' => 'Alfa']);
        Fornecedor::factory()->create(['loja_id' => $this->loja->id, 'razao_social' => 'Beta']);

        $this->actingAs($this->admin)->get('/fornecedores?busca=12.345.678')
            ->assertInertia(fn ($p) => $p->has('fornecedores.data', 1)->where('fornecedores.data.0.razaoSocial', 'Alfa'));
    }

    public function test_vendedor_nao_acessa_fornecedores_nem_categorias(): void
    {
        $this->actingAs($this->vendedor)->get('/fornecedores')->assertForbidden();
        $this->actingAs($this->vendedor)->get('/categorias')->assertForbidden();
    }

    // Clientes ---------------------------------------------------------------------

    public function test_vendedor_cadastra_cliente_e_cpf_nao_repete(): void
    {
        $dados = ['nome' => 'Maria Aparecida Souza', 'cpf' => '123.456.789-09', 'telefone' => '(64) 99812-3344'];

        $this->actingAs($this->vendedor)->post('/clientes', $dados)->assertSessionHasNoErrors();
        $this->actingAs($this->vendedor)->post('/clientes', $dados)
            ->assertSessionHasErrors(['cpf' => 'CPF já cadastrado: Maria Aparecida Souza.']);
        $this->actingAs($this->vendedor)->post('/clientes', [...$dados, 'cpf' => '123.456.789-00'])
            ->assertSessionHasErrors('cpf');
    }

    public function test_busca_de_cliente_por_nome_e_cpf(): void
    {
        Cliente::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Maria Aparecida', 'cpf' => '12345678909']);
        Cliente::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Carlos Lima']);
        Cliente::factory()->create(['nome' => 'Maria de Outra Loja']);

        $this->actingAs($this->vendedor)->get('/clientes?busca=maria')->assertInertia(fn ($p) => $p->has('clientes.data', 1));
        $this->actingAs($this->vendedor)->get('/clientes?busca=123.456')->assertInertia(fn ($p) => $p->has('clientes.data', 1));
    }

    public function test_cliente_de_outra_loja_da_404(): void
    {
        $alheio = Cliente::factory()->create();

        $this->actingAs($this->vendedor)->get("/clientes/{$alheio->id}/editar")->assertNotFound();
    }

    // Categorias e loja ------------------------------------------------------------

    public function test_categoria_guarda_grade_sem_repeticao(): void
    {
        $this->actingAs($this->admin)->post('/categorias', [
            'nome' => 'Calças',
            'atributo1' => 'Tamanho',
            'atributo2' => 'Cor',
            'grade' => ['36', '38', ' 38 ', '', '40'],
        ])->assertSessionHasNoErrors();

        $calcas = app(LojaAtual::class)->comLoja($this->loja->id, fn () => Categoria::where('nome', 'Calças')->firstOrFail());
        $this->assertSame(['36', '38', '40'], $calcas->grade);
    }

    public function test_admin_altera_margem_padrao(): void
    {
        $this->actingAs($this->admin)->put('/loja', ['nome' => $this->loja->nome, 'margem_padrao' => '120,5', 'estoque_minimo_padrao' => 3, 'desconto_maximo_vendedor' => '10', 'parcelas_maximas' => 4])
            ->assertSessionHasNoErrors();

        $this->assertSame('120.50', $this->loja->fresh()->margem_padrao);
    }

    public function test_etiquetas_trazem_as_variacoes_ativas(): void
    {
        $this->actingAs($this->admin)->post('/produtos', $this->produtoValido());
        $produto = app(LojaAtual::class)->comLoja($this->loja->id, fn () => Produto::firstOrFail());

        $this->actingAs($this->admin)->get("/etiquetas?produtos={$produto->id}")
            ->assertInertia(fn ($p) => $p->component('produtos/etiquetas')->has('itens', 2)->where('itens.0.preco', 49.9));
    }
}
