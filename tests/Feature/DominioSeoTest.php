<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Loja;
use App\Models\Produto;
use App\Models\User;
use App\Models\Variacao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DominioSeoTest extends TestCase
{
    use RefreshDatabase;

    private Loja $loja;

    protected function setUp(): void
    {
        parent::setUp();

        config(['alinhavo.site.dominio' => 'lojas.test']);
        $this->loja = Loja::factory()->create(['slug' => 'bela', 'site_ativo' => true, 'estoque_seguranca' => 0]);
    }

    public function test_caddy_so_emite_certificado_para_lojas_que_existem(): void
    {
        $this->loja->update(['dominio_proprio' => 'belamoda.com.br']);
        Loja::factory()->create(['slug' => 'suspensa', 'ativa' => false]);

        foreach (['localhost', 'bela.lojas.test', 'belamoda.com.br', 'www.belamoda.com.br'] as $ok) {
            $this->get('http://app:8080/caddy/permitido?domain='.$ok)->assertOk();
        }
        foreach (['', 'outra.lojas.test', 'suspensa.lojas.test', 'a.bela.lojas.test', 'qualquer.com', 'lojas.test'] as $nao) {
            $this->get('http://app:8080/caddy/permitido?domain='.$nao)->assertNotFound();
        }
    }

    public function test_sitemap_e_robots(): void
    {
        $cat = Categoria::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Feminino › Vestidos']);
        $visivel = Produto::factory()->create(['loja_id' => $this->loja->id, 'categoria_id' => $cat->id, 'nome' => 'Vestido Midi']);
        Variacao::factory()->create(['produto_id' => $visivel->id, 'quantidade' => 2]);
        $oculto = Produto::factory()->create(['loja_id' => $this->loja->id, 'categoria_id' => $cat->id, 'nome' => 'Vestido Oculto', 'exibir_no_site' => false]);
        Variacao::factory()->create(['produto_id' => $oculto->id, 'quantidade' => 2]);

        $xml = $this->get('http://bela.lojas.test/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
        $this->assertStringContainsString('<loc>http://bela.lojas.test/p/vestido-midi</loc>', $xml);
        $this->assertStringContainsString('<loc>http://bela.lojas.test/c/feminino</loc>', $xml);
        $this->assertStringNotContainsString('vestido-oculto', $xml);

        $this->get('http://bela.lojas.test/robots.txt')->assertSee('Sitemap: http://bela.lojas.test/sitemap.xml')->assertSee('Disallow: /finalizar');

        // Com domínio próprio, os endereços oficiais (canonical e sitemap) passam a ser ele.
        $this->loja->update(['dominio_proprio' => 'belamoda.com.br']);
        $this->get('http://bela.lojas.test/p/vestido-midi')->assertSee('<link rel="canonical" href="https://belamoda.com.br/p/vestido-midi">', false);
        $this->assertStringContainsString('https://belamoda.com.br/p/vestido-midi', $this->get('http://belamoda.com.br/sitemap.xml')->getContent());
    }

    public function test_configurar_dominio_proprio(): void
    {
        $admin = User::factory()->administrador()->for($this->loja)->create();
        $outra = Loja::factory()->create(['dominio_proprio' => 'ocupado.com.br']);

        $this->actingAs($admin)->put('http://localhost/site/dominio', ['dominio' => ' https://WWW.BelaModa.com.br/loja '])->assertSessionHas('sucesso');
        $this->assertSame('belamoda.com.br', $this->loja->fresh()->dominio_proprio);

        $this->actingAs($admin)->put('http://localhost/site/dominio', ['dominio' => 'ocupado.com.br'])->assertSessionHasErrors('dominio');
        $this->actingAs($admin)->put('http://localhost/site/dominio', ['dominio' => 'outra.lojas.test'])->assertSessionHasErrors('dominio');
        $this->actingAs($admin)->put('http://localhost/site/dominio', ['dominio' => 'não é domínio'])->assertSessionHasErrors('dominio');

        $this->actingAs($admin)->put('http://localhost/site/dominio', ['dominio' => ''])->assertSessionHas('sucesso');
        $this->assertNull($this->loja->fresh()->dominio_proprio);
        $this->assertSame('ocupado.com.br', $outra->fresh()->dominio_proprio);
    }
}
