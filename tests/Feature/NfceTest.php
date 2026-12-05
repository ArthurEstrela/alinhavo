<?php

namespace Tests\Feature;

use App\Enums\TipoMovimentacao;
use App\Estoque\Estoque;
use App\Fiscal\Nfce\AutorizadorSimulado;
use App\Fiscal\Nfce\AutorizadorSpedNfe;
use App\Fiscal\Nfce\MontarNfce;
use App\Models\CertificadoDigital;
use App\Models\Cliente;
use App\Models\Loja;
use App\Models\NotaConsumidor;
use App\Models\Produto;
use App\Models\User;
use App\Models\Variacao;
use App\Models\Venda;
use App\Support\LojaAtual;
use App\Vendas\RegistrarVenda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NfceTest extends TestCase
{
    use RefreshDatabase;

    private Loja $loja;

    private User $admin;

    private Variacao $camiseta;

    private Variacao $semNcm;

    protected function setUp(): void
    {
        parent::setUp();

        AutorizadorSimulado::reiniciar();
        $this->loja = Loja::factory()->create($this->dadosFiscais() + ['nfce_ativa' => true]);
        $this->admin = User::factory()->administrador()->for($this->loja)->create();
        $this->camiseta = Variacao::factory()->create(['produto_id' => Produto::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Camiseta básica', 'ncm' => '61091000', 'preco_venda' => 49.90])->id, 'valor1' => 'M', 'valor2' => 'Preta', 'ean' => '7891000001011']);
        $this->semNcm = Variacao::factory()->create(['produto_id' => Produto::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Brinco', 'ncm' => null, 'preco_venda' => 24.90])->id]);

        app(LojaAtual::class)->definir($this->loja->id);
        app(Estoque::class)->movimentar($this->camiseta, 10, TipoMovimentacao::EntradaManual, usuarioId: $this->admin->id);
        app(Estoque::class)->movimentar($this->semNcm, 10, TipoMovimentacao::EntradaManual, usuarioId: $this->admin->id);
        $this->actingAs($this->admin);
    }

    /** @return array<string, mixed> */
    private function dadosFiscais(): array
    {
        return [
            'cnpj' => '98765432000198', 'razao_social' => 'M DINIZ MULTIMARCAS LTDA', 'inscricao_estadual' => '109876543',
            'regime_tributario' => 1, 'logradouro' => 'Rua Coronel Pedro Inácio', 'numero' => '120', 'bairro' => 'Centro',
            'municipio' => 'Orizona', 'codigo_municipio' => '5215306', 'cep' => '75280000', 'uf' => 'GO', 'ambiente_sefaz' => 2,
        ];
    }

    private function vender(Variacao $v, int $quantidade = 1)
    {
        $total = number_format((float) $v->produto->preco_venda * $quantidade, 2, '.', '');

        return $this->post('/vendas', ['itens' => [['variacao_id' => $v->id, 'quantidade' => $quantidade]], 'pagamentos' => [['forma' => 'pix', 'valor' => $total]]]);
    }

    private function ultimaNota(): NotaConsumidor
    {
        return NotaConsumidor::query()->latest('id')->firstOrFail();
    }

    public function test_venda_sai_com_nfce_autorizada_e_numeracao_segue(): void
    {
        $this->vender($this->camiseta)->assertSessionHasNoErrors();
        $nota = $this->ultimaNota();

        $this->assertSame('autorizada', $nota->situacao);
        $this->assertSame(1, $nota->numero);
        $this->assertSame(44, strlen($nota->chave));
        $this->assertSame('65', substr($nota->chave, 20, 2), 'Modelo 65 na chave');
        $this->assertNotNull($nota->protocolo);
        $this->assertStringContainsString('<nfeProc', $nota->xml);
        $this->assertStringContainsString('danfeNFCe?p=', $nota->url_qrcode);

        $this->vender($this->camiseta);
        $this->assertSame(2, $this->ultimaNota()->numero);
        $this->assertSame(3, $this->loja->fresh()->nfce_proximo_numero);
    }

    public function test_produto_sem_ncm_fica_rejeitada_e_emite_de_novo_com_o_mesmo_numero(): void
    {
        $this->vender($this->semNcm)->assertSessionHasNoErrors();
        $nota = $this->ultimaNota();

        $this->assertSame('rejeitada', $nota->situacao);
        $this->assertStringContainsString('sem NCM', $nota->mensagem);
        $this->assertSame('concluida', $nota->venda->situacao, 'A venda não é desfeita');

        $this->semNcm->produto->update(['ncm' => '71171900']);
        $this->post("/vendas/{$nota->venda_id}/nfce")->assertSessionHasNoErrors();

        $this->assertSame('autorizada', $nota->fresh()->situacao);
        $this->assertSame(1, $nota->fresh()->numero);
    }

    public function test_rejeicao_da_sefaz_guarda_o_motivo(): void
    {
        AutorizadorSimulado::$forcar = [['778', 'Rejeicao: Informado NCM inexistente']];

        $this->vender($this->camiseta);

        $this->assertSame('rejeitada', $this->ultimaNota()->situacao);
        $this->assertSame('Rejeitada pela SEFAZ: Rejeicao: Informado NCM inexistente (778).', $this->ultimaNota()->mensagem);
    }

    public function test_sefaz_fora_do_ar_emite_em_contingencia_e_transmite_depois(): void
    {
        AutorizadorSimulado::$foraDoAr = true;
        $this->vender($this->camiseta)->assertSessionHasNoErrors();
        $nota = $this->ultimaNota();

        $this->assertSame('contingencia', $nota->situacao);
        $this->assertSame(9, $nota->tipo_emissao);
        $this->assertSame('9', $nota->chave[34], 'tpEmis 9 dentro da chave');
        $this->assertStringContainsString('<tpEmis>9</tpEmis>', $nota->xml);

        $this->artisan('alinhavo:transmitir-nfce')->assertSuccessful();
        $this->assertSame('contingencia', $nota->fresh()->situacao, 'Ainda fora do ar');

        AutorizadorSimulado::$foraDoAr = false;
        $this->artisan('alinhavo:transmitir-nfce')->assertSuccessful();
        $this->assertSame('autorizada', $nota->fresh()->situacao);
        $this->assertStringContainsString('<nfeProc', $nota->fresh()->xml);
    }

    public function test_cancelar_venda_cancela_a_nfce_dentro_do_prazo(): void
    {
        $this->vender($this->camiseta, 2);
        $nota = $this->ultimaNota();

        $this->post("/vendas/{$nota->venda_id}/cancelar", ['motivo' => 'Cliente desistiu'])->assertSessionHasNoErrors();

        $this->assertSame('cancelada', $nota->fresh()->situacao);
        $this->assertSame(10, (int) $this->camiseta->fresh()->quantidade);
    }

    public function test_depois_do_prazo_nao_cancela(): void
    {
        $this->vender($this->camiseta);
        $nota = $this->ultimaNota();

        $this->travel(31)->minutes();
        $this->post("/vendas/{$nota->venda_id}/cancelar", ['motivo' => 'Cliente desistiu'])
            ->assertSessionHasErrors(['venda' => 'A NFC-e passou do prazo de cancelamento (30 minutos depois da autorização). Para desfazer a venda agora é preciso uma nota de devolução: fale com o contador.']);

        $this->assertSame('concluida', $nota->venda->fresh()->situacao);
        $this->assertSame(9, (int) $this->camiseta->fresh()->quantidade);
    }

    public function test_em_contingencia_nao_cancela_antes_de_transmitir(): void
    {
        AutorizadorSimulado::$foraDoAr = true;
        $this->vender($this->camiseta);

        $this->post("/vendas/{$this->ultimaNota()->venda_id}/cancelar", ['motivo' => 'Cliente desistiu'])->assertSessionHasErrors('venda');
    }

    public function test_nfce_desligada_nao_emite(): void
    {
        $this->loja->update(['nfce_ativa' => false]);
        $this->vender($this->camiseta);

        $this->assertSame(0, NotaConsumidor::count());
    }

    public function test_configuracao_fiscal(): void
    {
        $dados = [
            'razao_social' => 'M DINIZ MULTIMARCAS LTDA', 'inscricao_estadual' => '10.987.654-3', 'regime_tributario' => 1,
            'cep' => '75280-000', 'logradouro' => 'Rua Coronel Pedro Inácio', 'numero' => '120', 'bairro' => 'Centro',
            'municipio' => 'Orizona', 'codigo_municipio' => '5215306', 'uf' => 'GO', 'telefone' => '(64) 99233-8871',
            'nfce_ativa' => true, 'nfce_serie' => 1, 'nfce_proximo_numero' => 1, 'nfce_csosn' => '102',
            'nfce_cst_pis_cofins' => '49', 'nfce_tipo_pix' => '20', 'nfce_prazo_cancelamento' => 30,
        ];

        $this->put('/loja/fiscal', ['bairro' => null] + $dados)->assertSessionHasErrors('nfce_ativa');
        $this->put('/loja/fiscal', ['regime_tributario' => 3] + $dados)->assertSessionHasErrors('nfce_ativa');
        $this->put('/loja/fiscal', $dados)->assertSessionHasNoErrors();
        $this->assertSame('109876543', $this->loja->fresh()->inscricao_estadual);

        $this->vender($this->camiseta);
        $this->put('/loja/fiscal', $dados)->assertSessionHasErrors('nfce_proximo_numero'); // não volta para um número usado

        $this->actingAs(User::factory()->for($this->loja)->create())->get('/loja/fiscal')->assertForbidden();
    }

    public function test_xml_real_assinado_passa_no_schema_oficial(): void
    {
        // Monta e assina de verdade (certificado de teste), com cliente, desconto e troco.
        $cliente = Cliente::factory()->create(['loja_id' => $this->loja->id, 'cpf' => '52998224725']);
        $venda = app(RegistrarVenda::class)->executar($this->admin, [['variacao_id' => $this->camiseta->id, 'quantidade' => 3]],
            [['forma' => 'dinheiro', 'valor' => '100.00', 'recebido' => '100'], ['forma' => 'credito', 'valor' => '39.70', 'parcelas' => 2]],
            1000, $cliente->id);

        $certificado = new CertificadoDigital(['pfx' => base64_encode(file_get_contents(base_path('tests/Fixtures/certificado-teste.pfx'))), 'senha' => '1234', 'cnpj' => '98765432000198']);
        $xml = app(MontarNfce::class)->montar($venda, $this->loja->fresh(), 1, 77, 1, now());
        $assinado = AutorizadorSpedNfe::criar($this->loja->fresh(), $certificado)->assinar($xml); // lança exceção se o schema recusar

        $this->assertStringContainsString('<Signature', $assinado);
        $this->assertStringContainsString('<qrCode>', $assinado);
        $this->assertStringContainsString('<vDesc>10.00</vDesc>', $assinado);
        $this->assertStringContainsString('<CPF>52998224725</CPF>', $assinado);
        $this->assertStringContainsString('NOTA FISCAL EMITIDA EM AMBIENTE DE HOMOLOGACAO', $assinado);
    }

    public function test_comprovante_vira_danfce(): void
    {
        $this->vender($this->camiseta);
        $venda = Venda::query()->latest('id')->firstOrFail();

        $this->get("/vendas/{$venda->id}/comprovante")->assertInertia(fn ($p) => $p
            ->where('venda.nfce.situacao', 'autorizada')
            ->where('venda.nfce.numero', 1)
            ->where('loja.ie', '109876543')
            ->where('loja.endereco', 'Rua Coronel Pedro Inácio, 120 - Centro - Orizona/GO'));
    }
}
