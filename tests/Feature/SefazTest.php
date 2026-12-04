<?php

namespace Tests\Feature;

use App\Fiscal\ChaveAcesso;
use App\Fiscal\Sefaz\FabricaSefaz;
use App\Fiscal\Sefaz\SefazSimulada;
use App\Fiscal\Sefaz\SefazSpedNfe;
use App\Models\CertificadoDigital;
use App\Models\ConsultaSefaz;
use App\Models\Loja;
use App\Models\NotaEntrada;
use App\Models\User;
use App\Support\LojaAtual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SefazTest extends TestCase
{
    use RefreshDatabase;

    private const CHAVE = '52261211222333000181550010000005671000567891';

    private Loja $loja;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        SefazSimulada::reiniciar();
        $this->loja = Loja::factory()->create(['cnpj' => '98765432000198']);
        $this->admin = User::factory()->administrador()->for($this->loja)->create();
        $this->actingAs($this->admin);
    }

    private function naLoja(\Closure $f): mixed
    {
        return app(LojaAtual::class)->comLoja($this->loja->id, $f);
    }

    /** SEFAZ simulada, mas exigindo certificado como a de verdade. */
    private function modoReal(): void
    {
        $this->app->instance(FabricaSefaz::class, new class extends FabricaSefaz
        {
            public function simulada(): bool
            {
                return false;
            }

            public function para(Loja $loja, ?CertificadoDigital $certificado): SefazSimulada
            {
                return new SefazSimulada;
            }
        });
    }

    private function enviarCertificado(string $arquivo = 'certificado-teste.pfx', string $senha = '1234')
    {
        return $this->post('/loja/certificado', [
            'arquivo' => UploadedFile::fake()->createWithContent('empresa.pfx', file_get_contents(base_path("tests/Fixtures/$arquivo"))),
            'senha' => $senha,
        ]);
    }

    private function consulta(): ConsultaSefaz
    {
        return $this->naLoja(fn () => ConsultaSefaz::query()->firstOrFail());
    }

    // Certificado ------------------------------------------------------------------------

    public function test_envia_certificado_e_guarda_criptografado(): void
    {
        $this->enviarCertificado()->assertSessionHasNoErrors();

        $certificado = $this->naLoja(fn () => CertificadoDigital::query()->firstOrFail());
        $this->assertSame('98765432000198', $certificado->cnpj);
        $this->assertSame('M DINIZ MULTIMARCAS LTDA', $certificado->titular);
        $this->assertSame('98765432000198', $certificado->certificado()->getCnpj(), 'O arquivo guardado abre de novo');

        $bruto = DB::table('certificados')->first();
        $this->assertStringNotContainsString('1234', $bruto->senha);
        $this->assertNotSame($certificado->pfx, $bruto->pfx, 'O arquivo fica criptografado no banco');
    }

    public function test_certificado_em_formato_antigo_e_convertido(): void
    {
        $this->enviarCertificado('certificado-teste-legado.pfx')->assertSessionHasNoErrors();

        $this->assertSame('98765432000198', $this->naLoja(fn () => CertificadoDigital::firstOrFail()->certificado()->getCnpj()));
    }

    public function test_senha_errada(): void
    {
        $this->enviarCertificado(senha: 'errada')->assertSessionHasErrors(['arquivo' => 'Senha do certificado incorreta.']);
        $this->enviarCertificado('certificado-teste-legado.pfx', 'errada')->assertSessionHasErrors(['arquivo' => 'Senha do certificado incorreta.']);
    }

    public function test_certificado_de_outro_cnpj_e_recusado(): void
    {
        $this->loja->update(['cnpj' => '11222333000181']);

        $this->enviarCertificado()->assertSessionHasErrors('arquivo');
        $this->assertSame(0, $this->naLoja(fn () => CertificadoDigital::count()));
    }

    public function test_loja_sem_cnpj_recebe_o_do_certificado(): void
    {
        $this->loja->update(['cnpj' => null, 'razao_social' => null]);

        $this->enviarCertificado()->assertSessionHasNoErrors();

        $this->assertSame('98765432000198', $this->loja->fresh()->cnpj);
        $this->assertSame('M DINIZ MULTIMARCAS LTDA', $this->loja->fresh()->razao_social);
    }

    public function test_aviso_de_vencimento_no_inicio(): void
    {
        $this->enviarCertificado();

        $this->travel(340)->days();
        $this->get('/inicio')->assertInertia(fn ($p) => $p->where('certificado.vencendo', true)->where('certificado.vencido', false));

        $this->travel(30)->days();
        $this->get('/inicio')->assertInertia(fn ($p) => $p->where('certificado.vencido', true));
        $this->enviarCertificado()->assertSessionHasErrors('arquivo'); // vencido não é aceito
    }

    public function test_vendedor_nao_mexe_no_certificado(): void
    {
        $this->actingAs(User::factory()->for($this->loja)->create());

        $this->get('/loja/certificado')->assertForbidden();
        $this->enviarCertificado()->assertForbidden();
    }

    // Busca pelo DANFE -------------------------------------------------------------------

    public function test_le_o_danfe_registra_ciencia_e_importa_a_nota(): void
    {
        $this->post('/notas/sefaz', ['chave' => self::CHAVE])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/notas/'.$this->naLoja(fn () => NotaEntrada::firstOrFail()->id));

        $consulta = $this->consulta();
        $this->assertSame('concluida', $consulta->situacao);
        $this->assertNotNull($consulta->ciencia_em, 'RF22: ciência registrada porque veio só o resumo');

        $nota = $this->naLoja(fn () => NotaEntrada::with('itens')->firstOrFail());
        $this->assertSame('sefaz', $nota->origem);
        $this->assertSame('pendente', $nota->situacao);
        $this->assertCount(3, $nota->itens);
    }

    public function test_chave_invalida_ou_de_nfce(): void
    {
        $this->post('/notas/sefaz', ['chave' => '1234'])->assertSessionHasErrors('chave');
        $this->post('/notas/sefaz', ['chave' => substr(self::CHAVE, 0, 43).'0'])->assertSessionHasErrors('chave');

        $nfce = '5226121122233300018165001000000567100056789';
        $nfce .= ChaveAcesso::digitoVerificador($nfce);
        $this->post('/notas/sefaz', ['chave' => $nfce])->assertSessionHasErrors(['chave' => 'Esta chave é de uma NFC-e (cupom de consumidor), não de nota de fornecedor.']);
    }

    public function test_nota_ja_importada_vai_direto_para_ela(): void
    {
        $this->post('/notas/sefaz', ['chave' => self::CHAVE]);
        $nota = $this->naLoja(fn () => NotaEntrada::firstOrFail());

        $this->post('/notas/sefaz', ['chave' => self::CHAVE])->assertRedirect("/notas/{$nota->id}");
    }

    public function test_sem_certificado_nao_consulta(): void
    {
        $this->modoReal();

        $this->post('/notas/sefaz', ['chave' => self::CHAVE])
            ->assertSessionHasErrors(['chave' => 'Cadastre o certificado digital (e-CNPJ A1) da loja em Configurações da loja para buscar notas na SEFAZ.']);
    }

    public function test_nenhum_documento_espera_uma_hora_e_o_comando_tenta_de_novo(): void
    {
        $this->modoReal();
        $this->enviarCertificado();
        SefazSimulada::$forcar = [['137', 'Nenhum documento localizado']];

        $this->post('/notas/sefaz', ['chave' => self::CHAVE])->assertSessionHasNoErrors();

        $consulta = $this->consulta();
        $this->assertSame('aguardando', $consulta->situacao);
        $this->assertSame('137', $consulta->ultimo_status);
        $this->assertFalse($consulta->podeTentarAgora());

        // Antes da hora a tela não deixa tentar (evita consumo indevido).
        $this->post("/notas/sefaz/{$consulta->id}/tentar")->assertSessionHasErrors('chave');
        $this->artisan('alinhavo:consultar-sefaz')->assertSuccessful();
        $this->assertSame('aguardando', $this->consulta()->situacao);

        $this->travel(61)->minutes();
        $this->artisan('alinhavo:consultar-sefaz')->assertSuccessful();
        $this->assertSame('concluida', $this->consulta()->situacao);
    }

    public function test_consumo_indevido_pausa_todas_as_consultas_da_loja(): void
    {
        SefazSimulada::$forcar = [['656', 'Rejeicao: Consumo Indevido']];
        $this->post('/notas/sefaz', ['chave' => self::CHAVE]);

        $outra = '5226121122233300018155001000000999100099999';
        $outra .= ChaveAcesso::digitoVerificador($outra);
        $this->post('/notas/sefaz', ['chave' => $outra]);

        $consultas = $this->naLoja(fn () => ConsultaSefaz::orderBy('id')->get());
        $this->assertSame(['aguardando', 'aguardando'], $consultas->pluck('situacao')->all());
        $this->assertSame(0, $consultas[1]->tentativas, 'A segunda chave nem foi consultada durante o bloqueio');
        $this->assertTrue($consultas[1]->proxima_tentativa_em->isFuture());
    }

    public function test_sefaz_fora_do_ar_tenta_de_novo_em_15_minutos(): void
    {
        SefazSimulada::$foraDoAr = true;

        $this->post('/notas/sefaz', ['chave' => self::CHAVE])->assertSessionHasNoErrors();

        $consulta = $this->consulta();
        $this->assertSame('aguardando', $consulta->situacao);
        $this->assertEqualsWithDelta(15, now()->diffInMinutes($consulta->proxima_tentativa_em), 1);
    }

    public function test_rejeicao_da_sefaz_vira_erro_com_o_motivo(): void
    {
        SefazSimulada::$forcar = [['640', 'Rejeicao: CNPJ/CPF do interessado nao possui permissao para consultar esta NF-e']];

        $this->post('/notas/sefaz', ['chave' => self::CHAVE])->assertSessionHasErrors('chave');
        $this->assertSame('erro', $this->consulta()->situacao);
    }

    public function test_lista_de_notas_mostra_consultas_em_andamento(): void
    {
        SefazSimulada::$foraDoAr = true;
        $this->post('/notas/sefaz', ['chave' => self::CHAVE]);

        $this->get('/notas')->assertInertia(fn ($p) => $p
            ->has('consultas', 1)
            ->where('consultas.0.numero', '567')
            ->where('consultas.0.podeTentar', false)
            ->where('sefaz.simulada', true));
    }

    // Leitura das respostas reais --------------------------------------------------------

    public function test_le_resposta_da_distribuicao_com_xml_compactado(): void
    {
        $xml = file_get_contents(database_path('seeders/dados/sefaz/'.self::CHAVE.'.xml'));
        $soap = '<soap:Envelope xmlns:soap="http://www.w3.org/2003/05/soap-envelope"><soap:Body><nfeDistDFeInteresseResponse xmlns="http://www.portalfiscal.inf.br/nfe/wsdl/NFeDistribuicaoDFe"><nfeDistDFeInteresseResult>'
            .'<retDistDFeInt xmlns="http://www.portalfiscal.inf.br/nfe" versao="1.01"><tpAmb>1</tpAmb><verAplic>1.7.6</verAplic><cStat>138</cStat><xMotivo>Documento localizado</xMotivo>'
            .'<dhResp>2026-12-04T10:00:00-03:00</dhResp><ultNSU>000000000000000</ultNSU><maxNSU>000000000000000</maxNSU><loteDistDFeInt>'
            .'<docZip NSU="000000000000123" schema="procNFe_v4.00.xsd">'.base64_encode(gzencode($xml)).'</docZip>'
            .'</loteDistDFeInt></retDistDFeInt></nfeDistDFeInteresseResult></nfeDistDFeInteresseResponse></soap:Body></soap:Envelope>';

        $resposta = SefazSpedNfe::lerDistribuicao($soap);
        $this->assertSame('138', $resposta->status);
        $this->assertFalse($resposta->resumo);
        $this->assertStringContainsString('<nNF>567</nNF>', $resposta->xml);

        $resumo = str_replace(['procNFe_v4.00.xsd', base64_encode(gzencode($xml))], ['resNFe_v1.01.xsd', base64_encode(gzencode('<resNFe/>'))], $soap);
        $this->assertTrue(SefazSpedNfe::lerDistribuicao($resumo)->resumo);
    }

    public function test_le_resposta_do_evento(): void
    {
        $soap = '<retEnvEvento xmlns="http://www.portalfiscal.inf.br/nfe" versao="1.00"><idLote>1</idLote><tpAmb>1</tpAmb><cOrgao>91</cOrgao><cStat>128</cStat><xMotivo>Lote de evento processado</xMotivo>'
            .'<retEvento versao="1.00"><infEvento><tpAmb>1</tpAmb><cOrgao>91</cOrgao><cStat>573</cStat><xMotivo>Rejeicao: Duplicidade de evento</xMotivo></infEvento></retEvento></retEnvEvento>';

        $evento = SefazSpedNfe::lerEvento($soap);
        $this->assertSame('573', $evento->status);
        $this->assertTrue($evento->registrado(), 'Ciência já registrada antes também serve');
    }
}
