<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Loja;
use App\Models\Pedido;
use App\Models\Produto;
use App\Models\User;
use App\Models\Variacao;
use App\Models\Venda;
use App\Support\LojaAtual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    private Loja $loja;

    private Variacao $camisetaM;

    private Variacao $calca38;

    protected function setUp(): void
    {
        parent::setUp();

        config(['alinhavo.site.dominio' => 'lojas.test', 'alinhavo.site.integracoes' => 'simulada']);
        $this->loja = Loja::factory()->create([
            'slug' => 'bela', 'site_ativo' => true, 'estoque_seguranca' => 1, 'parcelas_maximas' => 4, 'reserva_pix_minutos' => 30,
            'frete_config' => ['cep_origem' => '75280000', 'retirada' => true, 'retirada_texto' => 'Rua A, 1'],
        ]);
        $cat = Categoria::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Camisetas']);
        $camiseta = Produto::factory()->create(['loja_id' => $this->loja->id, 'categoria_id' => $cat->id, 'nome' => 'Camiseta', 'preco_venda' => 49.90, 'preco_custo' => 20]);
        $calca = Produto::factory()->create(['loja_id' => $this->loja->id, 'categoria_id' => $cat->id, 'nome' => 'Calça', 'preco_venda' => 150.00]);
        $this->camisetaM = Variacao::factory()->create(['produto_id' => $camiseta->id, 'valor1' => 'M', 'valor2' => 'Preta', 'quantidade' => 3]);
        $this->calca38 = Variacao::factory()->create(['produto_id' => $calca->id, 'valor1' => '38', 'valor2' => 'Azul', 'quantidade' => 2]);
    }

    private function site(string $caminho): string
    {
        return 'http://bela.lojas.test'.$caminho;
    }

    private function naLoja(\Closure $f): mixed
    {
        return app(LojaAtual::class)->comLoja($this->loja->id, $f);
    }

    private function colocar(Variacao $v, int $q = 1)
    {
        return $this->post($this->site('/sacola'), ['variacao_id' => $v->id, 'quantidade' => $q]);
    }

    private function dados(array $extra = []): array
    {
        return [
            'nome' => 'Maria Souza', 'cpf' => '529.982.247-25', 'email' => 'maria@email.com', 'telefone' => '(64) 99999-0000',
            'frete_servico' => 1, 'cep' => '74000-000', 'logradouro' => 'Rua 1', 'numero_endereco' => '10', 'bairro' => 'Centro',
            'cidade' => 'Goiânia', 'uf' => 'go', 'forma' => 'pix', ...$extra,
        ];
    }

    private function finalizar(array $extra = [])
    {
        return $this->postJson($this->site('/finalizar'), $this->dados($extra));
    }

    public function test_sacola_respeita_o_estoque_de_seguranca(): void
    {
        $this->colocar($this->camisetaM, 5)->assertRedirect($this->site('/sacola'));
        $this->get($this->site('/sacola'))->assertSee('Camiseta')->assertSee('R$ 99,80'); // 3 em estoque − 1 de segurança = 2

        DB::table('variacoes')->where('id', $this->calca38->id)->update(['quantidade' => 1]); // só a peça de segurança
        $this->colocar($this->calca38)->assertSessionHasErrors('sacola');

        $deOutra = Variacao::factory()->create(['produto_id' => Produto::factory()->create()->id, 'quantidade' => 9]);
        $this->colocar($deOutra)->assertSessionHasErrors('sacola');
    }

    public function test_opcoes_de_frete_com_retirada_e_frete_gratis(): void
    {
        $this->colocar($this->camisetaM);

        $r = $this->postJson($this->site('/finalizar/frete'), ['cep' => '74000-000'])->assertOk();
        $this->assertSame(['PAC', 'SEDEX', 'Retirar na loja'], array_column($r->json('opcoes'), 'nome'));
        $this->assertSame(0.0, (float) $r->json('opcoes.2.preco'));
        $this->assertSame(6, $r->json('opcoes.0.prazo'), '5 dias da transportadora + 1 de manuseio');

        $this->loja->update(['frete_config' => [...$this->loja->frete_config, 'gratis_acima' => 40]]);
        $r = $this->postJson($this->site('/finalizar/frete'), ['cep' => '74000-000']);
        $this->assertSame(0.0, (float) $r->json('opcoes.0.preco'), 'a mais barata fica grátis');
        $this->assertGreaterThan(0, $r->json('opcoes.1.preco'));

        $this->postJson($this->site('/finalizar/frete'), ['cep' => '123'])->assertStatus(422);
    }

    public function test_pedido_com_pix_reserva_as_pecas_e_vira_venda_quando_paga(): void
    {
        // Cliente da loja física, com o mesmo CPF (RF69).
        $antiga = $this->naLoja(fn () => Cliente::create(['nome' => 'Maria Aparecida Souza', 'cpf' => '529.982.247-25', 'telefone' => '64988887777']));

        $this->colocar($this->camisetaM, 2);
        $this->colocar($this->calca38);
        $r = $this->finalizar()->assertOk();

        $pedido = $this->naLoja(fn () => Pedido::with('itens')->firstOrFail());
        $r->assertJson(['redirect' => $this->site('/pedido/'.$pedido->token)]);
        $this->assertSame('aguardando_pagamento', $pedido->situacao);
        $this->assertSame('249.80', $pedido->subtotal);
        $this->assertGreaterThan(0, (float) $pedido->frete);
        $this->assertSame(round(249.80 + (float) $pedido->frete, 2), (float) $pedido->total);
        $this->assertSame('GO', $pedido->uf);
        $this->assertSame($antiga->id, $pedido->cliente_id);
        $this->assertSame('Maria Aparecida Souza', $antiga->fresh()->nome, 'o cadastro da loja não muda');
        $this->assertSame('maria@email.com', $antiga->fresh()->email, 'completa o que faltava');
        $this->assertNotNull($pedido->pix_copia_cola);
        $this->assertEqualsWithDelta(now()->addMinutes(30)->timestamp, $pedido->reserva_ate->timestamp, 5);

        // As peças saíram do estoque na hora (reserva) e a sacola esvaziou.
        $this->assertSame(1, $this->camisetaM->fresh()->quantidade);
        $this->assertSame(1, $this->calca38->fresh()->quantidade);
        $this->get($this->site('/sacola'))->assertSee('Sua sacola está vazia');

        $this->get($this->site('/pedido/'.$pedido->token))->assertOk()->assertSee('Falta só pagar o Pix')->assertSee('Copiar código Pix');
        $this->getJson($this->site('/pedido/'.$pedido->token.'/situacao'))->assertJson(['situacao' => 'aguardando_pagamento']);

        // Pagou.
        $this->post($this->site('/pedido/'.$pedido->token.'/simular'))->assertRedirect();
        $pedido->refresh();
        $this->assertSame('pago', $pedido->situacao);
        $venda = $this->naLoja(fn () => Venda::with('itens', 'pagamentos')->findOrFail($pedido->venda_id));
        $this->assertSame('site', $venda->canal);
        $this->assertSame('249.80', $venda->total);
        $this->assertNull($venda->vendedor_id);
        $this->assertSame('pix', $venda->pagamentos[0]->forma->value);
        $this->assertSame('20.00', $venda->itens->firstWhere('variacao_id', $this->camisetaM->id)->custo_unitario);
        $this->assertSame(1, $this->camisetaM->fresh()->quantidade, 'pagar não tira de novo do estoque');
        $this->get($this->site('/pedido/'.$pedido->token))->assertSee('Pedido confirmado!');
    }

    public function test_pix_nao_pago_expira_e_devolve_as_pecas(): void
    {
        $this->colocar($this->camisetaM, 2);
        $this->finalizar()->assertOk();
        $this->assertSame(1, $this->camisetaM->fresh()->quantidade);

        $this->travel(29)->minutes();
        $this->artisan('alinhavo:expirar-pedidos')->assertSuccessful();
        $this->assertSame('aguardando_pagamento', $this->naLoja(fn () => Pedido::firstOrFail())->situacao);

        $this->travel(2)->minutes();
        $this->artisan('alinhavo:expirar-pedidos')->assertSuccessful();
        $pedido = $this->naLoja(fn () => Pedido::firstOrFail());
        $this->assertSame('expirado', $pedido->situacao);
        $this->assertSame(3, $this->camisetaM->fresh()->quantidade);
        $this->get($this->site('/pedido/'.$pedido->token))->assertSee('O prazo do Pix acabou');
    }

    public function test_cartao_aprovado_e_recusado(): void
    {
        $this->colocar($this->camisetaM);
        $cartao = ['token' => 'SIM-1111', 'payment_method_id' => 'visa', 'installments' => 12];
        $this->finalizar(['forma' => 'cartao', 'cartao' => $cartao])->assertOk();

        $pedido = $this->naLoja(fn () => Pedido::firstOrFail());
        $this->assertSame('pago', $pedido->situacao);
        $this->assertSame(4, $pedido->parcelas, 'limitado às parcelas da loja');

        // Recusado: o pedido cai, as peças voltam e a sacola continua para tentar de novo.
        $this->colocar($this->calca38);
        $this->finalizar(['forma' => 'cartao', 'cartao' => [...$cartao, 'token' => 'SIM-0002']])
            ->assertStatus(422)->assertJson(['erro' => 'O cartão não tem limite para essa compra.']);
        $this->assertSame('cancelado', $this->naLoja(fn () => Pedido::latest('id')->firstOrFail())->situacao);
        $this->assertSame(2, $this->calca38->fresh()->quantidade);
        $this->get($this->site('/sacola'))->assertSee('Calça');
    }

    public function test_validacao_e_retirada_sem_endereco(): void
    {
        $this->colocar($this->camisetaM);

        $this->finalizar(['cpf' => '111.111.111-11', 'logradouro' => ''])->assertStatus(422)->assertJsonValidationErrors(['cpf', 'logradouro']);
        $this->finalizar(['forma' => 'cartao'])->assertJsonValidationErrors(['cartao.token']);

        $this->finalizar(['frete_servico' => 0, 'cep' => '', 'logradouro' => ''])->assertOk();
        $pedido = $this->naLoja(fn () => Pedido::firstOrFail());
        $this->assertSame('retirada', $pedido->entrega);
        $this->assertSame('0.00', $pedido->frete);
        $this->assertNull($pedido->logradouro);
    }

    public function test_ultima_peca_disputada(): void
    {
        DB::table('variacoes')->where('id', $this->camisetaM->id)->update(['quantidade' => 2]); // só 1 vende no site
        $this->colocar($this->camisetaM);
        // Outra pessoa compra antes (ou o balcão vendeu).
        DB::table('variacoes')->where('id', $this->camisetaM->id)->update(['quantidade' => 1]);

        $this->finalizar()->assertStatus(409);
        $this->assertSame(0, $this->naLoja(fn () => Pedido::count()));
        $this->assertSame(1, $this->camisetaM->fresh()->quantidade);
    }

    public function test_sacola_vazia_nao_abre_o_checkout(): void
    {
        $this->get($this->site('/finalizar'))->assertRedirect($this->site('/sacola'));
        $this->colocar($this->camisetaM);
        $this->get($this->site('/finalizar'))->assertOk()->assertSee('Finalizar compra');
    }

    // Integrações reais (com respostas falsas) ------------------------------------

    private function usarIntegracoesReais(): void
    {
        config(['alinhavo.site.integracoes' => 'real', 'app.url' => 'https://sistema.alinhavo.test']);
        $this->loja->update(['mp_access_token' => 'APP_USR-token-da-loja', 'mp_public_key' => 'APP_USR-chave', 'me_token' => 'me-token-da-loja']);
    }

    public function test_mercado_pago_pix_e_aviso_de_pagamento(): void
    {
        $this->usarIntegracoesReais();
        Http::fake([
            'melhorenvio.com.br/*' => Http::response([
                ['id' => 1, 'name' => 'PAC', 'custom_price' => '21.50', 'custom_delivery_time' => 6, 'company' => ['name' => 'Correios']],
                ['id' => 2, 'name' => 'SEDEX', 'custom_price' => '35.10', 'custom_delivery_time' => 2, 'company' => ['name' => 'Correios']],
                ['id' => 3, 'name' => '.Package', 'error' => 'Serviço indisponível para o trecho.', 'company' => ['name' => 'Jadlog']],
            ]),
            'api.mercadopago.com/v1/payments' => Http::response([
                'id' => 9001, 'status' => 'pending', 'status_detail' => 'pending_waiting_transfer', 'external_reference' => 'pedido-1',
                'point_of_interaction' => ['transaction_data' => ['qr_code' => '00020126PIXREAL', 'qr_code_base64' => 'iVBORw0KGgo=']],
            ], 201),
            'api.mercadopago.com/v1/payments/9001' => fn () => Http::response([
                'id' => 9001, 'status' => 'approved', 'status_detail' => 'accredited',
                'external_reference' => 'pedido-'.Pedido::withoutGlobalScopes()->max('id'),
            ]),
        ]);

        $this->colocar($this->camisetaM, 2);
        $frete = $this->postJson($this->site('/finalizar/frete'), ['cep' => '74000000'])->json('opcoes');
        $this->assertSame(['PAC', 'SEDEX', 'Retirar na loja'], array_column($frete, 'nome'));

        $this->finalizar(['frete_servico' => 2])->assertOk();
        $pedido = $this->naLoja(fn () => Pedido::firstOrFail());
        $this->assertSame('35.10', $pedido->frete);
        $this->assertSame('134.90', $pedido->total);
        $this->assertSame('00020126PIXREAL', $pedido->pix_copia_cola);

        Http::assertSent(fn ($r) => str_contains($r->url(), 'melhorenvio.com.br/api/v2/me/shipment/calculate')
            && $r->hasHeader('Authorization', 'Bearer me-token-da-loja')
            && $r['from']['postal_code'] === '75280000'
            && $r['products'][0]['weight'] === 0.3 && $r['products'][0]['quantity'] === 2);
        Http::assertSent(fn ($r) => $r->url() === 'https://api.mercadopago.com/v1/payments'
            && $r->hasHeader('Authorization', 'Bearer APP_USR-token-da-loja')
            && $r->hasHeader('X-Idempotency-Key')
            && $r['transaction_amount'] === 134.9 && $r['payment_method_id'] === 'pix'
            && $r['external_reference'] === 'pedido-'.$pedido->id
            && $r['payer']['identification']['number'] === '52998224725'
            && $r['notification_url'] === 'https://sistema.alinhavo.test/webhooks/mercadopago/'.$this->loja->id);

        // O aviso do Mercado Pago só diz o id: o sistema consulta e confirma.
        $this->postJson('http://localhost/webhooks/mercadopago/'.$this->loja->id, ['type' => 'payment', 'data' => ['id' => '9001']])->assertOk();
        $this->assertSame('pago', $pedido->fresh()->situacao);
        Http::assertSent(fn ($r) => $r->method() === 'GET' && $r->url() === 'https://api.mercadopago.com/v1/payments/9001');
    }

    public function test_aviso_de_pagamento_de_pedido_de_outra_loja_nao_vale(): void
    {
        $this->usarIntegracoesReais();
        $outra = Loja::factory()->create(['mp_access_token' => 'APP_USR-outra']);
        $this->colocar($this->camisetaM);
        config(['alinhavo.site.integracoes' => 'simulada']);
        $this->finalizar()->assertOk();
        $pedido = $this->naLoja(fn () => Pedido::firstOrFail());

        config(['alinhavo.site.integracoes' => 'real']);
        Http::fake(['api.mercadopago.com/*' => Http::response(['id' => 5, 'status' => 'approved', 'external_reference' => 'pedido-'.$pedido->id])]);
        $this->postJson('http://localhost/webhooks/mercadopago/'.$outra->id, ['type' => 'payment', 'data' => ['id' => '5']])->assertOk();

        $this->assertSame('aguardando_pagamento', $pedido->fresh()->situacao);
    }

    public function test_configuracao_de_pagamento_guarda_tokens_criptografados(): void
    {
        $admin = User::factory()->administrador()->for($this->loja)->create();

        $this->actingAs($admin)->put('http://localhost/site/pagamento', [
            'mp_access_token' => 'chave-errada', 'peso_gramas' => 300, 'altura' => 4, 'largura' => 25, 'comprimento' => 30, 'prazo_manuseio' => 1,
        ])->assertSessionHasErrors('mp_access_token');

        $this->actingAs($admin)->put('http://localhost/site/pagamento', [
            'mp_access_token' => 'APP_USR-1234-abc', 'mp_public_key' => 'APP_USR-pub-1', 'me_token' => 'eyJ0eXAi.token',
            'cep_origem' => '75280-000', 'peso_gramas' => 250, 'altura' => 4, 'largura' => 25, 'comprimento' => 30, 'prazo_manuseio' => 2,
            'retirada' => true, 'retirada_texto' => 'Loja', 'gratis_acima' => '299.90',
        ])->assertSessionHas('sucesso');

        $loja = $this->loja->fresh();
        $this->assertSame('APP_USR-1234-abc', $loja->mp_access_token);
        $this->assertStringNotContainsString('APP_USR-1234', DB::table('lojas')->where('id', $loja->id)->value('mp_access_token'));
        $this->assertSame(250, $loja->frete_config['peso_gramas']);
        $this->assertSame('75280000', $loja->frete_config['cep_origem']);

        // Em branco mantém o token guardado.
        $this->actingAs($admin)->put('http://localhost/site/pagamento', [
            'mp_access_token' => '', 'mp_public_key' => 'APP_USR-pub-1', 'peso_gramas' => 250, 'altura' => 4, 'largura' => 25, 'comprimento' => 30, 'prazo_manuseio' => 2,
        ]);
        $this->assertSame('APP_USR-1234-abc', $this->loja->fresh()->mp_access_token);
    }
}
