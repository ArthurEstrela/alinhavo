<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Loja;
use App\Models\Pedido;
use App\Models\Produto;
use App\Models\User;
use App\Models\Variacao;
use App\Models\Venda;
use App\Notifications\AvisoPedido;
use App\Notifications\LinkConta;
use App\Notifications\PedidoPagoLoja;
use App\Support\LojaAtual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PedidoGestaoTest extends TestCase
{
    use RefreshDatabase;

    private Loja $loja;

    private User $admin;

    private Variacao $camiseta;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        config(['alinhavo.site.dominio' => 'lojas.test', 'alinhavo.site.integracoes' => 'simulada']);
        $this->loja = Loja::factory()->create([
            'slug' => 'bela', 'site_ativo' => true, 'estoque_seguranca' => 0, 'cnpj' => '11222333000181',
            'logradouro' => 'Rua A', 'numero' => '1', 'bairro' => 'Centro', 'municipio' => 'Orizona', 'uf' => 'GO', 'telefone' => '64999990000',
            'frete_config' => ['cep_origem' => '75280000', 'retirada' => true],
        ]);
        $this->admin = User::factory()->administrador()->for($this->loja)->create(['email' => 'dona@bela.test']);
        $cat = Categoria::factory()->create(['loja_id' => $this->loja->id]);
        $produto = Produto::factory()->create(['loja_id' => $this->loja->id, 'categoria_id' => $cat->id, 'nome' => 'Camiseta', 'preco_venda' => 50]);
        $this->camiseta = Variacao::factory()->create(['produto_id' => $produto->id, 'valor1' => 'M', 'valor2' => 'Preta', 'quantidade' => 5]);
    }

    private function site(string $caminho): string
    {
        return 'http://bela.lojas.test'.$caminho;
    }

    private function comprar(array $extra = [], int $quantidade = 2): Pedido
    {
        $this->post($this->site('/sacola'), ['variacao_id' => $this->camiseta->id, 'quantidade' => $quantidade]);
        $this->postJson($this->site('/finalizar'), [
            'nome' => 'Maria Souza', 'cpf' => '529.982.247-25', 'email' => 'maria@email.com', 'telefone' => '64999990000',
            'frete_servico' => 1, 'cep' => '74000000', 'logradouro' => 'Rua 1', 'numero_endereco' => '10', 'bairro' => 'Centro',
            'cidade' => 'Goiânia', 'uf' => 'GO', 'forma' => 'pix', ...$extra,
        ])->assertOk();

        return app(LojaAtual::class)->comLoja($this->loja->id, fn () => Pedido::latest('id')->firstOrFail());
    }

    private function pagar(Pedido $pedido): void
    {
        $this->post($this->site('/pedido/'.$pedido->token.'/simular'));
    }

    private function acao(Pedido $pedido, string $acao, array $dados = [])
    {
        return $this->actingAs($this->admin, 'web')->post("http://localhost/pedidos/{$pedido->id}/{$acao}", $dados);
    }

    private function emailAoCliente(string $tipo): void
    {
        Notification::assertSentOnDemand(AvisoPedido::class, fn (AvisoPedido $n, $canais, AnonymousNotifiable $quem) => $n->tipo === $tipo && array_key_exists('maria@email.com', $quem->routes['mail']));
    }

    public function test_caminho_do_pedido_enviado(): void
    {
        $pedido = $this->comprar();
        $this->emailAoCliente('recebido');
        $this->pagar($pedido);
        $this->emailAoCliente('pago');
        Notification::assertSentTo($this->admin, PedidoPagoLoja::class);

        $this->actingAs($this->admin, 'web')->get('http://localhost/pedidos')
            ->assertInertia(fn (Assert $p) => $p->component('pedidos/index')->where('pedidos.data.0.situacao', 'pago')->where('pedidosParaSeparar', 1));

        $this->acao($pedido, 'entregue')->assertSessionHasErrors('pedido'); // fora de ordem
        $this->acao($pedido, 'separar')->assertSessionHas('sucesso');
        $this->acao($pedido, 'etiqueta')->assertSessionHas('sucesso');
        $this->acao($pedido, 'etiqueta')->assertSessionHasErrors('pedido');
        $pedido->refresh();
        $this->assertSame('SIM-'.$pedido->id, $pedido->etiqueta_id);

        $this->acao($pedido, 'enviar')->assertSessionHas('sucesso');
        $pedido->refresh();
        $this->assertSame('enviado', $pedido->situacao);
        $this->assertMatchesRegularExpression('/^SM\d{9}BR$/', $pedido->rastreio, 'rastreio buscado no Melhor Envio');
        $this->emailAoCliente('enviado');
        $this->get($this->site('/pedido/'.$pedido->token))->assertSee('Pedido a caminho')->assertSee($pedido->rastreio);

        $this->acao($pedido, 'entregue')->assertSessionHas('sucesso');
        $this->assertSame('entregue', $pedido->fresh()->situacao);
        $this->assertSame(['aguardando_pagamento', 'pago', 'em_separacao', 'em_separacao', 'enviado', 'entregue'], $pedido->eventos()->pluck('situacao')->all());

        $this->actingAs($this->admin, 'web')->get("http://localhost/pedidos/{$pedido->id}")
            ->assertInertia(fn (Assert $p) => $p->component('pedidos/show')->where('pedido.situacao', 'entregue')->has('pedido.eventos', 6));
    }

    public function test_retirada_na_loja(): void
    {
        $pedido = $this->comprar(['frete_servico' => 0]);
        $this->pagar($pedido);

        $this->acao($pedido, 'etiqueta')->assertSessionHasErrors('pedido');
        $this->acao($pedido, 'retirada')->assertSessionHas('sucesso');
        $this->emailAoCliente('pronto_retirada');
        $this->acao($pedido, 'entregue');
        $this->assertSame('entregue', $pedido->fresh()->situacao);
    }

    public function test_cancelar_pedido_pago_devolve_dinheiro_e_pecas(): void
    {
        $pedido = $this->comprar();
        $this->pagar($pedido);
        $this->assertSame(3, $this->camiseta->fresh()->quantidade);

        $this->acao($pedido, 'cancelar', ['motivo' => ''])->assertSessionHasErrors('motivo');
        $this->acao($pedido, 'cancelar', ['motivo' => 'Peça com defeito'])->assertSessionHas('sucesso');

        $pedido->refresh();
        $this->assertSame('cancelado', $pedido->situacao);
        $this->assertTrue($pedido->estornado);
        $this->assertSame(5, $this->camiseta->fresh()->quantidade);
        $this->assertSame('cancelada', app(LojaAtual::class)->comLoja($this->loja->id, fn () => Venda::findOrFail($pedido->venda_id))->situacao);
        $this->emailAoCliente('cancelado');
        $this->acao($pedido, 'cancelar', ['motivo' => 'de novo'])->assertSessionHasErrors('pedido');
    }

    public function test_estorno_recusado_nao_cancela_nada(): void
    {
        $pedido = $this->comprar();
        $this->pagar($pedido);

        config(['alinhavo.site.integracoes' => 'real']);
        $this->loja->update(['mp_access_token' => 'APP_USR-x']);
        Http::fake(['api.mercadopago.com/*' => Http::response(['message' => 'Payment too old to be refunded'], 400)]);

        $this->acao($pedido, 'cancelar', ['motivo' => 'Desistiu'])->assertSessionHasErrors('pedido');
        $this->assertSame('pago', $pedido->fresh()->situacao);
        $this->assertSame(3, $this->camiseta->fresh()->quantidade);
    }

    public function test_pix_vencido_avisa_o_cliente(): void
    {
        $this->comprar();
        $this->travel(31)->minutes();
        $this->artisan('alinhavo:expirar-pedidos');

        $this->emailAoCliente('expirado');
    }

    public function test_etiqueta_pelo_melhor_envio(): void
    {
        $pedido = $this->comprar();
        $this->pagar($pedido);
        config(['alinhavo.site.integracoes' => 'real']);
        $this->loja->update(['me_token' => 'me-token']);
        Http::fake([
            'melhorenvio.com.br/api/v2/me/cart' => Http::sequence()->push(['id' => 'uuid-1', 'protocol' => 'ORD-1'])->push(['id' => 'uuid-2']),
            'melhorenvio.com.br/api/v2/me/shipment/checkout' => Http::sequence()->push(['purchase' => ['id' => 'p1']])->push(['message' => 'Saldo insuficiente'], 422),
            'melhorenvio.com.br/api/v2/me/shipment/generate' => Http::response(['uuid-1' => ['status' => true]]),
            'melhorenvio.com.br/api/v2/me/shipment/print' => Http::response(['url' => 'https://melhorenvio.com.br/imprimir/abc']),
        ]);

        $this->acao($pedido, 'etiqueta')->assertSessionHas('sucesso');

        $this->assertSame('https://melhorenvio.com.br/imprimir/abc', $pedido->fresh()->etiqueta_url);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/me/cart')
            && $r['service'] === 1 && $r['to']['document'] === '52998224725' && $r['to']['postal_code'] === '74000000'
            && $r['from']['company_document'] === '11222333000181' && $r['products'][0]['quantity'] === 2
            && $r['volumes'][0]['weight'] === 0.6 && $r['options']['insurance_value'] === 100.0);

        // Sem saldo no Melhor Envio: a mensagem chega à tela.
        config(['alinhavo.site.integracoes' => 'simulada']);
        $outro = $this->comprar(['frete_servico' => 1], 1);
        $this->pagar($outro);
        config(['alinhavo.site.integracoes' => 'real']);
        $this->acao($outro, 'etiqueta')->assertSessionHasErrors(['pedido' => 'O Melhor Envio não conseguiu pagar a etiqueta (confira o saldo no Melhor Envio): Saldo insuficiente']);
    }

    public function test_vendedor_nao_mexe_em_pedidos(): void
    {
        $pedido = $this->comprar();
        $vendedor = User::factory()->for($this->loja)->create();

        $this->actingAs($vendedor, 'web')->get('http://localhost/pedidos')->assertForbidden();
        $this->actingAs($vendedor, 'web')->post("http://localhost/pedidos/{$pedido->id}/cancelar", ['motivo' => 'x'])->assertForbidden();
    }

    public function test_meus_pedidos_por_link_no_email(): void
    {
        $pedido = $this->comprar();

        // E-mail sem pedido: mesma resposta, nenhum e-mail.
        $this->post($this->site('/conta'), ['email' => 'ninguem@email.com'])->assertSessionHas('linkEnviado');
        Notification::assertNotSentTo(new AnonymousNotifiable, LinkConta::class);

        $this->post($this->site('/conta'), ['email' => 'MARIA@email.com'])->assertSessionHas('linkEnviado');
        $link = null;
        Notification::assertSentOnDemand(LinkConta::class, function (LinkConta $n) use (&$link) {
            $link = $n->link;

            return true;
        });
        $this->assertStringStartsWith('http://bela.lojas.test/conta/entrar?', $link);

        $this->get($this->site('/conta'))->assertSee('Receber o link')->assertDontSee($pedido->numeroFormatado());
        $this->get($link)->assertRedirect($this->site('/conta'));
        $this->get($this->site('/conta'))->assertSee('Pedido '.$pedido->numeroFormatado())->assertSee('maria@email.com');

        // Link adulterado ou vencido não entra.
        $this->post($this->site('/conta/sair'));
        $this->get(str_replace('maria%40email.com', 'outra%40email.com', $link))->assertRedirect($this->site('/conta'))->assertSessionHas('linkVencido');
        $this->get($this->site('/conta'))->assertDontSee($pedido->numeroFormatado());
        $this->travel(31)->minutes();
        $this->get($link)->assertRedirect($this->site('/conta'));
        $this->get($this->site('/conta'))->assertSee('Este link venceu')->assertDontSee('outra@email.com');
    }
}
