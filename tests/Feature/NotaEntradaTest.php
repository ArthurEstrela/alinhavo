<?php

namespace Tests\Feature;

use App\Fiscal\ChaveAcesso;
use App\Fiscal\LeitorNfe;
use App\Fiscal\NfeInvalida;
use App\Models\Fornecedor;
use App\Models\Loja;
use App\Models\NotaEntrada;
use App\Models\Produto;
use App\Models\User;
use App\Models\Variacao;
use App\Support\LojaAtual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class NotaEntradaTest extends TestCase
{
    use RefreshDatabase;

    private Loja $loja;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loja = Loja::factory()->create(['cnpj' => '98765432000198']);
        $this->admin = User::factory()->administrador()->for($this->loja)->create();
    }

    private function xml(): string
    {
        return file_get_contents(base_path('tests/Fixtures/nfe-exemplo.xml'));
    }

    private function enviar(?string $conteudo = null)
    {
        return $this->actingAs($this->admin)->post('/notas', [
            'arquivo' => UploadedFile::fake()->createWithContent('nota.xml', $conteudo ?? $this->xml()),
        ]);
    }

    private function nota(): NotaEntrada
    {
        return app(LojaAtual::class)->comLoja($this->loja->id, fn () => NotaEntrada::with('itens.destinos')->firstOrFail());
    }

    public function test_chave_de_acesso(): void
    {
        $this->assertTrue(ChaveAcesso::valida('5226 1212 3456 7800 0195 5500 1000 0012 3410 0012 3452'));
        $this->assertFalse(ChaveAcesso::valida('52261212345678000195550010000012341000123453'));
        $this->assertSame('12345678000195', ChaveAcesso::partes('52261212345678000195550010000012341000123452')['cnpj']);
    }

    public function test_leitor_extrai_cabecalho_e_itens(): void
    {
        $dados = (new LeitorNfe)->ler($this->xml());

        $this->assertSame('1234', $dados['numero']);
        $this->assertSame('12345678000195', $dados['emitente_cnpj']);
        $this->assertSame('1092.60', $dados['valor_total']);
        $this->assertTrue($dados['autorizada']);
        $this->assertCount(4, $dados['itens']);
        $this->assertSame('7891000001011', $dados['itens'][0]['ean']);
        $this->assertNull($dados['itens'][3]['ean'], '"SEM GTIN" vira nulo');
    }

    public function test_leitor_recusa_arquivos_que_nao_sao_nfe(): void
    {
        foreach (['', 'não é xml', '<?xml version="1.0"?><outra/>'] as $conteudo) {
            try {
                (new LeitorNfe)->ler($conteudo);
                $this->fail('Deveria recusar: '.$conteudo);
            } catch (NfeInvalida) {
                $this->addToAssertionCount(1);
            }
        }

        $nfce = str_replace('<mod>55</mod>', '<mod>65</mod>', $this->xml());
        $this->expectExceptionMessage('NFC-e');
        (new LeitorNfe)->ler($nfce);
    }

    public function test_leitor_recusa_xml_com_entidades(): void
    {
        $this->expectException(NfeInvalida::class);
        (new LeitorNfe)->ler('<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><x>&e;</x>');
    }

    public function test_importa_nota_e_identifica_itens_pelo_ean(): void
    {
        $fornecedor = Fornecedor::factory()->create(['loja_id' => $this->loja->id, 'cnpj' => '12345678000195']);
        $produto = Produto::factory()->create(['loja_id' => $this->loja->id]);
        $m = Variacao::factory()->create(['produto_id' => $produto->id, 'ean' => '7891000001011']);

        $this->enviar()->assertSessionHasNoErrors()->assertRedirect();

        $nota = $this->nota();
        $this->assertSame('pendente', $nota->situacao);
        $this->assertSame($fornecedor->id, $nota->fornecedor_id);
        $this->assertCount(4, $nota->itens);
        $this->assertSame($m->id, $nota->itens[0]->destinos->first()->variacao_id);
        $this->assertSame(10, $nota->itens[0]->destinos->first()->quantidade);
        $this->assertCount(0, $nota->itens[1]->destinos);
        $this->assertSame(0, (int) $m->fresh()->quantidade, 'O estoque só entra depois da conferência.');

        $this->get("/notas/{$nota->id}")->assertInertia(fn ($p) => $p
            ->component('notas/show')
            ->where('nota.numero', '1234')
            ->has('nota.itens', 4)
            ->has('nota.itens.0.destinos', 1)
            ->where('nota.itens.1.sugestao.nome', 'Camiseta Básica Algodão')
            ->where('nota.itens.1.sugestao.tamanho', 'G'));
    }

    public function test_nao_importa_a_mesma_nota_duas_vezes(): void
    {
        $this->enviar()->assertSessionHasNoErrors();
        $this->enviar()->assertSessionHasErrors(['arquivo' => 'Esta nota (nº 1234) já foi importada em '.now()->format('d/m/Y').'.']);

        $this->assertSame(1, NotaEntrada::withoutGlobalScopes()->count());
    }

    public function test_a_mesma_nota_pode_existir_em_lojas_diferentes(): void
    {
        $this->enviar()->assertSessionHasNoErrors();

        $outra = Loja::factory()->create(['cnpj' => null]);
        $this->actingAs(User::factory()->administrador()->for($outra)->create())
            ->post('/notas', ['arquivo' => UploadedFile::fake()->createWithContent('nota.xml', $this->xml())])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, NotaEntrada::withoutGlobalScopes()->count());
    }

    public function test_recusa_nota_de_outro_destinatario(): void
    {
        $this->loja->update(['cnpj' => '11222333000181']);

        $this->enviar()->assertSessionHasErrors(['arquivo' => 'Esta nota foi emitida para outro CNPJ, não para esta loja.']);
    }

    public function test_recusa_nota_nao_autorizada(): void
    {
        $this->enviar(str_replace('<cStat>100</cStat>', '<cStat>101</cStat>', $this->xml()))
            ->assertSessionHasErrors('arquivo');
    }

    public function test_outra_loja_nao_ve_a_nota(): void
    {
        $this->enviar();
        $nota = $this->nota();

        $outra = Loja::factory()->create();
        $this->actingAs(User::factory()->administrador()->for($outra)->create())
            ->get("/notas/{$nota->id}")->assertNotFound();
    }
}
