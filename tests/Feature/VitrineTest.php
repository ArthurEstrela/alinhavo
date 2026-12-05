<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Loja;
use App\Models\Produto;
use App\Models\User;
use App\Models\Variacao;
use App\Site\Previa;
use App\Site\Tema;
use App\Support\LojaAtual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class VitrineTest extends TestCase
{
    use RefreshDatabase;

    private Loja $loja;

    private Categoria $camisetas;

    protected function setUp(): void
    {
        parent::setUp();

        config(['alinhavo.site.dominio' => 'lojas.test']);
        $this->loja = Loja::factory()->create(['slug' => 'bela', 'site_ativo' => true, 'estoque_seguranca' => 1, 'plano' => 'loja_fisica_site']);
        $this->camisetas = Categoria::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Feminino › Camisetas', 'grade' => ['P', 'M', 'G']]);
    }

    private function site(string $caminho = '/'): string
    {
        return 'http://bela.lojas.test'.$caminho;
    }

    private function produto(string $nome, array $grade, array $extra = []): Produto
    {
        $p = Produto::factory()->create(['loja_id' => $this->loja->id, 'categoria_id' => $this->camisetas->id, 'nome' => $nome, ...$extra]);
        foreach ($grade as [$tamanho, $cor, $qtd]) {
            Variacao::factory()->create(['produto_id' => $p->id, 'valor1' => $tamanho, 'valor2' => $cor, 'quantidade' => $qtd]);
        }

        return $p;
    }

    public function test_a_loja_vem_do_endereco(): void
    {
        $this->produto('Camiseta Lisa', [['M', 'Preta', 3]]);

        $this->get($this->site())->assertOk()->assertSee('Camiseta Lisa');
        $this->get('http://outra.lojas.test/')->assertNotFound();
        $this->get('http://a.b.lojas.test/')->assertNotFound();

        // Domínio próprio, com ou sem www.
        $this->loja->update(['dominio_proprio' => 'belamoda.com.br']);
        $this->get('http://belamoda.com.br/')->assertOk()->assertSee('Camiseta Lisa');
        $this->get('http://www.belamoda.com.br/')->assertOk();

        // O sistema continua no endereço dele.
        $this->get('http://localhost/login')->assertOk();
    }

    public function test_site_desligado_so_abre_com_previa(): void
    {
        $this->loja->update(['site_ativo' => false]);

        $this->get($this->site())->assertNotFound();
        $this->get($this->site('/?previa=123.abc'))->assertNotFound();

        $token = explode('previa=', Previa::url($this->loja))[1];
        $this->get($this->site('/?previa='.$token))->assertOk()->assertSee('Pré-visualização')->assertSee('noindex', false);
        $this->get($this->site('/busca'))->assertOk(); // continua na sessão

        $this->travel(3)->hours();
        $this->flushSession();
        $this->get($this->site('/?previa='.$token))->assertNotFound();
    }

    public function test_loja_suspensa_tira_o_site_do_ar(): void
    {
        $this->loja->update(['ativa' => false]);

        $this->get($this->site())->assertNotFound();
    }

    public function test_so_mostra_o_que_esta_no_site_e_com_estoque_alem_da_seguranca(): void
    {
        $this->produto('Camiseta Disponivel', [['M', 'Preta', 2]]);
        $this->produto('Camiseta Ultima Peca', [['M', 'Preta', 1]]); // 1 de segurança: não vende no site
        $this->produto('Camiseta Escondida', [['M', 'Preta', 5]], ['exibir_no_site' => false]);
        $this->produto('Camiseta Inativa', [['M', 'Preta', 5]], ['ativo' => false]);
        $outra = Loja::factory()->create(['slug' => 'outra', 'site_ativo' => true]);
        $deOutra = Produto::factory()->create(['loja_id' => $outra->id, 'nome' => 'Camiseta da Outra Loja']);
        Variacao::factory()->create(['produto_id' => $deOutra->id, 'quantidade' => 9]);

        $this->get($this->site('/busca'))
            ->assertSee('Camiseta Disponivel')
            ->assertDontSee('Camiseta Ultima Peca')
            ->assertDontSee('Camiseta Escondida')
            ->assertDontSee('Camiseta Inativa')
            ->assertDontSee('Camiseta da Outra Loja');

        $this->get($this->site('/p/camiseta-ultima-peca'))->assertNotFound();
        $this->get($this->site('/p/camiseta-escondida'))->assertNotFound();
        $this->get($this->site('/p/'.$deOutra->slug))->assertNotFound();

        // Com "mostrar esgotados", aparece com o selo.
        $this->loja->update(['site_config' => ['mostrar_esgotados' => true]]);
        $this->get($this->site('/busca'))->assertSee('Camiseta Ultima Peca')->assertSee('Esgotado');
    }

    public function test_pagina_do_produto_com_disponibilidade_por_tamanho_e_cor(): void
    {
        $p = $this->produto('Camiseta Basica', [['P', 'Preta', 3], ['M', 'Preta', 1], ['G', 'Branca', 4]], ['preco_venda' => 99.90]);
        $this->loja->update(['parcelas_maximas' => 3]);

        $r = $this->get($this->site('/p/'.$p->slug))->assertOk()
            ->assertSee('R$ 99,90')
            ->assertSee('3x de R$ 33,30 sem juros')
            ->assertSee('"@type":"Product"', false);

        $variacoes = $r->viewData('variacoes')->keyBy('tamanho');
        $this->assertSame(2, $variacoes['P']['disponivel']);
        $this->assertSame(0, $variacoes['M']['disponivel'], 'a última peça fica no balcão');
        $this->assertSame(['P', 'M', 'G'], $r->viewData('tamanhos'));
    }

    public function test_categoria_grupo_e_filtros(): void
    {
        $calcas = Categoria::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Feminino › Calças']);
        $this->produto('Camiseta P', [['P', 'Preta', 3]], ['preco_venda' => 50]);
        $this->produto('Camiseta G', [['G', 'Branca', 3]], ['preco_venda' => 80]);
        $this->produto('Calca 38', [['38', 'Azul', 3]], ['categoria_id' => $calcas->id, 'preco_venda' => 150]);

        // O grupo "Feminino" junta as subcategorias.
        $this->get($this->site('/c/feminino'))->assertOk()->assertSee('Camiseta P')->assertSee('Calca 38');
        $this->get($this->site('/c/'.$calcas->slug))->assertSee('Calca 38')->assertDontSee('Camiseta P');
        $this->get($this->site('/c/nao-existe'))->assertNotFound();

        $this->get($this->site('/c/feminino?tamanho[]=G'))->assertSee('Camiseta G')->assertDontSee('Camiseta P');
        $this->get($this->site('/c/feminino?cor[]=Preta'))->assertSee('Camiseta P')->assertDontSee('Camiseta G');
        $this->get($this->site('/c/feminino?min=60&max=100'))->assertSee('Camiseta G')->assertDontSee('Calca 38');
        $this->get($this->site('/busca?q=calca'))->assertSee('Calca 38')->assertDontSee('Camiseta P');
    }

    public function test_tema_garante_contraste(): void
    {
        $vars = Tema::variaveis([...Tema::PADRAO, 'cor_primaria' => '#f5e6a8', 'cor_fundo' => '#ffffff']);

        $this->assertSame('#1a1a1a', $vars['--cor-sobre-primaria'], 'texto escuro sobre amarelo claro');
        $this->assertGreaterThanOrEqual(4.5, Tema::contraste($vars['--cor-link'], '#ffffff'));
        $this->assertSame('#ffffff', Tema::variaveis([...Tema::PADRAO, 'cor_fundo' => '#111111'])['--cor-texto']);
        // Cor inválida volta ao padrão (nada de CSS injetado).
        $this->assertSame(Tema::PADRAO['cor_primaria'], Tema::variaveis([...Tema::PADRAO, 'cor_primaria' => 'red;} body{display:none'])['--cor-primaria']);
    }

    // Configuração no sistema ---------------------------------------------------

    public function test_fotos_do_produto(): void
    {
        Storage::fake('public');
        $admin = User::factory()->administrador()->for($this->loja)->create();
        $vendedor = User::factory()->for($this->loja)->create();
        $p = $this->produto('Camiseta', [['M', 'Preta', 3], ['M', 'Branca', 3]]);

        $this->actingAs($vendedor)->post("/produtos/{$p->id}/fotos", ['fotos' => [UploadedFile::fake()->image('a.jpg', 900, 1200)]])->assertForbidden();
        $this->actingAs($admin)->post("/produtos/{$p->id}/fotos", ['fotos' => [UploadedFile::fake()->image('a.jpg', 200, 200)]])->assertSessionHasErrors('fotos.0');
        $this->actingAs($admin)->post("/produtos/{$p->id}/fotos", ['fotos' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])->assertSessionHasErrors('fotos.0');

        $this->actingAs($admin)->post("/produtos/{$p->id}/fotos", [
            'fotos' => [UploadedFile::fake()->image('a.jpg', 900, 1200), UploadedFile::fake()->image('b.png', 900, 1200)],
            'cor' => 'Preta',
        ])->assertSessionHas('sucesso');

        $fotos = app(LojaAtual::class)->comLoja($this->loja->id, fn () => $p->fotos()->get());
        $this->assertCount(2, $fotos);
        $this->assertSame('Preta', $fotos[0]->cor);
        foreach ([400, 800, 1600] as $t) {
            Storage::disk('public')->assertExists("{$fotos[0]->caminho}-{$t}.webp");
        }
        $this->assertStringStartsWith('/storage/fotos/'.$this->loja->id.'/', $fotos[0]->url());

        // Ordem, cor e apagar.
        $this->actingAs($admin)->put("/produtos/{$p->id}/fotos/ordem", ['ordem' => [$fotos[1]->id, $fotos[0]->id]]);
        $this->actingAs($admin)->put("/produtos/{$p->id}/fotos/{$fotos[1]->id}", ['cor' => 'Vermelha'])->assertSessionHasErrors('cor');
        $this->actingAs($admin)->put("/produtos/{$p->id}/fotos/{$fotos[1]->id}", ['cor' => 'Branca']);
        $primeira = app(LojaAtual::class)->comLoja($this->loja->id, fn () => $p->fotos()->first());
        $this->assertSame($fotos[1]->id, $primeira->id);
        $this->assertSame('Branca', $primeira->cor);

        $this->actingAs($admin)->delete("/produtos/{$p->id}/fotos/{$fotos[0]->id}");
        Storage::disk('public')->assertMissing("{$fotos[0]->caminho}-800.webp");

        // A capa aparece no site.
        $this->get($this->site('/busca'))->assertSee($primeira->url(800));
    }

    public function test_aparencia_textos_e_banners(): void
    {
        Storage::fake('public');
        $admin = User::factory()->administrador()->for($this->loja)->create();

        $this->actingAs($admin)->put('/site/aparencia', ['cor_primaria' => 'vermelho', 'cor_destaque' => '#000000', 'cor_fundo' => '#ffffff', 'fontes' => 'classica'])
            ->assertSessionHasErrors('cor_primaria');
        $this->actingAs($admin)->put('/site/aparencia', ['cor_primaria' => '#8C4A5A', 'cor_destaque' => '#e8b4b8', 'cor_fundo' => '#fff8f6', 'fontes' => 'elegante'])
            ->assertSessionHas('sucesso');

        $this->actingAs($admin)->put('/site', [
            'ativo' => true, 'faixa' => 'Frete grátis acima de R$ 299', 'sobre' => 'Loja de Orizona', 'trocas' => '7 dias para trocar',
            'whatsapp' => '(64) 99233-8871', 'instagram' => '@belamoda', 'mostrar_esgotados' => false,
            'estoque_seguranca' => 2, 'reserva_pix_minutos' => 30,
        ])->assertSessionHas('sucesso');
        $this->assertSame(2, $this->loja->fresh()->estoque_seguranca);

        $this->actingAs($admin)->post('/site/banners', ['imagem' => UploadedFile::fake()->image('b.jpg', 2100, 800), 'link' => 'javascript:alert(1)'])
            ->assertSessionHasErrors('link');
        $this->actingAs($admin)->post('/site/banners', ['imagem' => UploadedFile::fake()->image('b.jpg', 2100, 800), 'titulo' => 'Coleção de verão', 'link' => '/c/feminino'])
            ->assertSessionHas('sucesso');
        $this->actingAs($admin)->post('/site/logo', ['logo' => UploadedFile::fake()->image('logo.png', 600, 200)])->assertSessionHas('sucesso');

        $this->get($this->site())
            ->assertSee('#8c4a5a', false)
            ->assertSee('playfair-display', false)
            ->assertSee('Frete grátis acima de R$ 299')
            ->assertSee('Coleção de verão')
            ->assertSee('wa.me/5564992338871', false)
            ->assertSee('instagram.com/belamoda', false);
        $this->get($this->site('/trocas'))->assertOk()->assertSee('7 dias para trocar');

        $this->actingAs($admin)->get('http://localhost/site/aparencia')->assertInertia(fn (Assert $p) => $p->component('site/aparencia')->has('banners', 1)->whereNot('aparencia.logo', null));
    }

    public function test_site_so_no_plano_com_site(): void
    {
        $this->loja->update(['plano' => 'loja_fisica', 'site_ativo' => false]);
        $admin = User::factory()->administrador()->for($this->loja)->create();

        $this->actingAs($admin)->put('/site', ['ativo' => true, 'estoque_seguranca' => 1, 'reserva_pix_minutos' => 30])->assertForbidden();
        $this->assertFalse($this->loja->fresh()->site_ativo);
    }
}
