<?php

namespace Tests\Feature;

use App\Enums\TipoMovimentacao;
use App\Estoque\Estoque;
use App\Fiscal\Nfce\AutorizadorSimulado;
use App\Fiscal\Nfce\AutorizadorSpedNfe;
use App\Fiscal\Nfce\MontarNfce;
use App\Models\CertificadoDigital;
use App\Models\IbptAliquota;
use App\Models\Loja;
use App\Models\NotaConsumidor;
use App\Models\Produto;
use App\Models\User;
use App\Models\Variacao;
use App\Models\Venda;
use App\Support\LojaAtual;
use App\Vendas\RegistrarVenda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class IbptTest extends TestCase
{
    use RefreshDatabase;

    private Loja $loja;

    private User $admin;

    private Variacao $camiseta; // NCM na tabela

    private Variacao $bolsa; // NCM fora da tabela

    protected function setUp(): void
    {
        parent::setUp();

        AutorizadorSimulado::reiniciar();
        $this->loja = Loja::factory()->create([
            'cnpj' => '98765432000198', 'razao_social' => 'M DINIZ MULTIMARCAS LTDA', 'inscricao_estadual' => '109876543',
            'regime_tributario' => 1, 'logradouro' => 'Rua Coronel Pedro Inácio', 'numero' => '120', 'bairro' => 'Centro',
            'municipio' => 'Orizona', 'codigo_municipio' => '5215306', 'cep' => '75280000', 'uf' => 'GO', 'ambiente_sefaz' => 2,
            'desconto_maximo_vendedor' => 100,
        ]);
        $this->admin = User::factory()->administrador()->for($this->loja)->create();
        $this->camiseta = Variacao::factory()->create(['produto_id' => Produto::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Camiseta', 'ncm' => '61091000', 'preco_venda' => 100])->id]);
        $this->bolsa = Variacao::factory()->create(['produto_id' => Produto::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Bolsa', 'ncm' => '42022210', 'preco_venda' => 50])->id]);

        app(LojaAtual::class)->definir($this->loja->id);
        app(Estoque::class)->movimentar($this->camiseta, 10, TipoMovimentacao::EntradaManual, usuarioId: $this->admin->id);
        app(Estoque::class)->movimentar($this->bolsa, 10, TipoMovimentacao::EntradaManual, usuarioId: $this->admin->id);
        $this->actingAs($this->admin);
    }

    /** CSV como o IBPT entrega: ponto e vírgula, ISO-8859-1, com linhas de serviço misturadas. */
    private function csv(string $versao = '26.1.A', string $fim = '31/03/2027'): UploadedFile
    {
        $linhas = [
            'codigo;ex;tipo;descricao;nacionalfederal;importadosfederal;estadual;municipal;vigenciainicio;vigenciafim;chave;versao;fonte',
            "61091000;;0;Camisetas de malha de algodão;13.45;15.45;17.00;0.00;01/10/2026;{$fim};9oi7f4;{$versao};IBPT/empresometro.com.br",
            "61099000;;0;Camisetas de outras matérias têxteis;13.45;15.45;17.00;0.00;01/10/2026;{$fim};9oi7f4;{$versao};IBPT/empresometro.com.br",
            "61091000;01;0;Ex 01 (não usado);1.00;1.00;1.00;0.00;01/10/2026;{$fim};9oi7f4;{$versao};IBPT/empresometro.com.br",
            "0101;;1;Serviço de construção;13.45;13.45;0.00;2.00;01/10/2026;{$fim};9oi7f4;{$versao};IBPT/empresometro.com.br",
        ];

        return UploadedFile::fake()->createWithContent('TabelaIBPTaxGO26.1.A.csv', mb_convert_encoding(implode("\r\n", $linhas), 'ISO-8859-1', 'UTF-8'));
    }

    public function test_importa_a_tabela_do_estado_e_substitui_a_anterior(): void
    {
        $this->post('/loja/fiscal/ibpt', ['arquivo' => $this->csv('26.0.A', '30/09/2026')])->assertSessionHasNoErrors();
        $this->post('/loja/fiscal/ibpt', ['arquivo' => $this->csv()])->assertSessionHasNoErrors();

        $this->assertSame(3, IbptAliquota::count(), 'Só mercadorias (tipo 0), e a tabela velha sai');
        $loja = $this->loja->fresh();
        $this->assertSame('26.1.A', $loja->ibpt_versao);
        $this->assertSame('9oi7f4', $loja->ibpt_chave);
        $this->assertSame('2027-03-31', $loja->ibpt_vigencia_fim->toDateString());

        $this->get('/loja/fiscal')->assertInertia(fn (Assert $p) => $p
            ->where('ibpt.versao', '26.1.A')->where('ibpt.vencida', false)->where('ibpt.ncms', 3)
            ->where('ibpt.totalSemAliquota', 1)->where('ibpt.semAliquota.0', '42022210'));
    }

    public function test_recusa_tabela_de_outro_estado_ou_arquivo_errado(): void
    {
        $sp = UploadedFile::fake()->createWithContent('TabelaIBPTaxSP26.1.A.csv', 'codigo;ex;tipo');
        $this->post('/loja/fiscal/ibpt', ['arquivo' => $sp])->assertSessionHasErrors('arquivo');

        $errado = UploadedFile::fake()->createWithContent('produtos.csv', "nome;preco\nCamiseta;10");
        $this->post('/loja/fiscal/ibpt', ['arquivo' => $errado])->assertSessionHasErrors('arquivo');
        $this->assertNull($this->loja->fresh()->ibpt_importada_em);
    }

    public function test_nfce_leva_os_tributos_aproximados_com_o_desconto(): void
    {
        $this->post('/loja/fiscal/ibpt', ['arquivo' => $this->csv()]);
        $this->loja->update(['nfce_ativa' => true]);

        // 100 + 50 com 10% de desconto: a camiseta vale 90. 13,45% federal = 12,11; 17% estadual = 15,30.
        $this->post('/vendas', [
            'itens' => [['variacao_id' => $this->camiseta->id, 'quantidade' => 1], ['variacao_id' => $this->bolsa->id, 'quantidade' => 1]],
            'pagamentos' => [['forma' => 'pix', 'valor' => '135.00']],
            'desconto' => '15.00',
        ])->assertSessionHasNoErrors();

        $nota = NotaConsumidor::latest('id')->firstOrFail();
        $this->assertSame('autorizada', $nota->situacao);
        $xml = simplexml_load_string($nota->xml);
        $xml->registerXPathNamespace('n', 'http://www.portalfiscal.inf.br/nfe');
        $this->assertSame('27.41', (string) $xml->xpath('//n:det[@nItem="1"]/n:imposto/n:vTotTrib')[0]);
        $this->assertSame('0.00', (string) $xml->xpath('//n:det[@nItem="2"]/n:imposto/n:vTotTrib')[0]);
        $this->assertSame('27.41', (string) $xml->xpath('//n:ICMSTot/n:vTotTrib')[0]);
        $infCpl = (string) $xml->xpath('//n:infCpl')[0];
        $this->assertStringContainsString('R$ 12,11 federal, R$ 15,30 estadual e R$ 0,00 municipal', $infCpl);
        $this->assertStringContainsString('IBPT/empresometro.com.br 9oi7f4', $infCpl);

        $this->assertSame(2741, (int) round($nota->tributos['total']));
        $venda = Venda::latest('id')->firstOrFail();
        $this->get("/vendas/{$venda->id}/comprovante")->assertInertia(fn (Assert $p) => $p
            ->where('venda.nfce.tributos', fn ($t) => str_contains($t, 'R$ 12,11 federal')));
    }

    public function test_comprovante_sem_nfce_tambem_mostra_e_sem_tabela_nada_muda(): void
    {
        $this->post('/vendas', ['itens' => [['variacao_id' => $this->camiseta->id, 'quantidade' => 1]], 'pagamentos' => [['forma' => 'pix', 'valor' => '100.00']]]);
        $venda = Venda::latest('id')->firstOrFail();
        $this->get("/vendas/{$venda->id}/comprovante")->assertInertia(fn (Assert $p) => $p->where('venda.tributos', null));

        $this->post('/loja/fiscal/ibpt', ['arquivo' => $this->csv()]);
        $this->get("/vendas/{$venda->id}/comprovante")->assertInertia(fn (Assert $p) => $p
            ->where('venda.tributos', fn ($t) => str_contains($t, 'R$ 13,45 federal, R$ 17,00 estadual')));
    }

    public function test_xml_com_tributos_passa_no_schema_oficial(): void
    {
        $this->post('/loja/fiscal/ibpt', ['arquivo' => $this->csv()]);
        $venda = app(RegistrarVenda::class)->executar($this->admin, [['variacao_id' => $this->camiseta->id, 'quantidade' => 2]], [['forma' => 'pix', 'valor' => '200.00']]);

        $certificado = new CertificadoDigital(['pfx' => base64_encode(file_get_contents(base_path('tests/Fixtures/certificado-teste.pfx'))), 'senha' => '1234', 'cnpj' => '98765432000198']);
        $xml = app(MontarNfce::class)->montar($venda, $this->loja->fresh(), 1, 78, 1, now());
        $assinado = AutorizadorSpedNfe::criar($this->loja->fresh(), $certificado)->assinar($xml); // lança exceção se o schema recusar

        $this->assertStringContainsString('<vTotTrib>60.90</vTotTrib>', $assinado); // 200 × 30,45%
    }
}
