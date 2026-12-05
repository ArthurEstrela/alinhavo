<?php

namespace Tests\Feature;

use App\Cobranca\Cobranca;
use App\Models\Assinatura;
use App\Models\Fatura;
use App\Models\Loja;
use App\Models\Operador;
use App\Models\User;
use App\Notifications\AvisoFatura;
use App\Plataforma\SituacaoLoja;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CobrancaTest extends TestCase
{
    use RefreshDatabase;

    private Loja $loja;

    private User $admin;

    private Operador $operador;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        config(['alinhavo.cobranca.gateway' => 'manual', 'alinhavo.cobranca.dias_antes' => 10, 'alinhavo.cobranca.carencia' => 10]);
        $this->travelTo(Carbon::parse('2027-04-01 08:00'));

        $this->loja = Loja::factory()->create(['cnpj' => '11222333000181']);
        $this->admin = User::factory()->administrador()->for($this->loja)->create();
        $this->operador = Operador::create(['nome' => 'Arthur', 'email' => 'arthur@alinhavo.test', 'password' => 'senha-muito-segura']);
    }

    private function assinatura(string $inicio = '2027-04-10', int $dia = 10, float $valor = 350): Assinatura
    {
        return app(Cobranca::class)->criarAssinatura($this->loja, $valor, $dia, Carbon::parse($inicio));
    }

    private function processarEm(string $data): array
    {
        $this->travelTo(Carbon::parse("{$data} 07:10"));

        return app(Cobranca::class)->processar();
    }

    public function test_nova_loja_ganha_mensalidade_do_plano_com_periodo_gratis(): void
    {
        config(['alinhavo.cobranca.teste_dias' => 14, 'alinhavo.cobranca.precos.loja_fisica' => 199]);

        $this->actingAs($this->operador, 'plataforma')->post('/plataforma/lojas', [
            'nome' => 'Boutique Bela', 'plano' => 'loja_fisica', 'admin_nome' => 'Bela',
            'admin_email' => 'bela@boutique.test', 'admin_senha' => 'senha-inicial',
        ])->assertSessionHasNoErrors();

        $assinatura = Loja::where('nome', 'Boutique Bela')->firstOrFail()->assinatura;
        $this->assertSame('199.00', $assinatura->valor_mensal);
        $this->assertSame(10, $assinatura->dia_vencimento);
        $this->assertSame('2027-04-15', $assinatura->inicio_cobranca->toDateString());
    }

    public function test_gera_a_fatura_dez_dias_antes_e_so_uma_vez_por_mes(): void
    {
        $assinatura = $this->assinatura('2027-04-25', dia: 10);

        // Primeiro vencimento: 10/05 (o dia 10 de abril é antes do início).
        $this->assertSame(0, $this->processarEm('2027-04-29')['geradas']);
        $this->assertSame(1, $this->processarEm('2027-04-30')['geradas']);
        $this->assertSame(0, $this->processarEm('2027-04-30')['geradas'], 'rodar duas vezes no mesmo dia não duplica');

        $fatura = $assinatura->faturas()->firstOrFail();
        $this->assertSame('2027-05', $fatura->referencia);
        $this->assertSame('2027-05-10', $fatura->vencimento->toDateString());
        $this->assertSame('350.00', $fatura->valor);
        Notification::assertSentTo($this->admin, AvisoFatura::class, fn ($n) => $n->tipo === AvisoFatura::CRIADA);

        // Mudou o valor: vale para a próxima fatura.
        $assinatura->update(['valor_mensal' => 399]);
        app(Cobranca::class)->registrarPagamento($fatura);
        $this->processarEm('2027-05-31');
        $this->assertSame(['2027-06' => '399.00', '2027-05' => '350.00'], $assinatura->faturas()->pluck('valor', 'referencia')->all());
    }

    public function test_avisa_suspende_depois_da_carencia_e_volta_quando_paga(): void
    {
        $vendedor = User::factory()->for($this->loja)->create();
        $this->assinatura('2027-04-10');

        $this->processarEm('2027-04-10'); // gera e vence no mesmo dia
        $fatura = Fatura::firstOrFail();
        Notification::assertSentTo($this->admin, AvisoFatura::class, fn ($n) => $n->tipo === AvisoFatura::VENCE_HOJE);

        $this->processarEm('2027-04-11');
        Notification::assertSentTo($this->admin, AvisoFatura::class, fn ($n) => $n->tipo === AvisoFatura::VENCIDA && $n->dataSuspensao === '20/04/2027');

        // A faixa aparece para o administrador, não para o vendedor.
        $this->actingAs($this->admin->fresh(), 'web')->get('/inicio')
            ->assertInertia(fn (Assert $p) => $p->where('avisoCobranca.tipo', 'atraso'));
        $this->actingAs($vendedor->fresh(), 'web')->get('/inicio')
            ->assertInertia(fn (Assert $p) => $p->where('avisoCobranca', null));

        $this->processarEm('2027-04-18');
        Notification::assertSentTo($this->admin, AvisoFatura::class, fn ($n) => $n->tipo === AvisoFatura::SUSPENSAO && $n->dataSuspensao === '21/04/2027');

        $this->assertSame(0, $this->processarEm('2027-04-20')['suspensas'], 'último dia da carência');
        $this->assertTrue($this->loja->fresh()->ativa);

        $this->assertSame(1, $this->processarEm('2027-04-21')['suspensas']);
        $loja = $this->loja->fresh();
        $this->assertFalse($loja->ativa);
        $this->assertSame('cobranca', $loja->suspensa_por);
        Notification::assertSentTo($this->admin, AvisoFatura::class, fn ($n) => $n->tipo === AvisoFatura::SUSPENSA);
        auth('web')->logout();
        $this->post('/login', ['email' => $vendedor->email, 'password' => 'password'])->assertSessionHasErrors('email');

        // Cada aviso sai uma vez só.
        $this->processarEm('2027-04-22');
        Notification::assertSentToTimes($this->admin, AvisoFatura::class, 5);

        // Operador marca como paga: a loja volta.
        $this->actingAs($this->operador, 'plataforma')
            ->post("/plataforma/faturas/{$fatura->id}/pagar", ['pago_em' => '2027-04-22', 'forma' => 'Pix'])
            ->assertSessionHas('sucesso');
        $this->assertSame('paga', $fatura->fresh()->situacao);
        $this->assertTrue($this->loja->fresh()->ativa);
        $this->assertNull($this->loja->fresh()->suspensa_por);
    }

    public function test_pagamento_nao_reativa_loja_suspensa_pelo_operador(): void
    {
        $this->assinatura('2027-04-10');
        $this->processarEm('2027-04-10');
        app(SituacaoLoja::class)->suspender($this->loja, 'Pediu para sair', $this->operador);

        app(Cobranca::class)->registrarPagamento(Fatura::firstOrFail());

        $this->assertFalse($this->loja->fresh()->ativa);
    }

    public function test_cancelar_a_fatura_atrasada_tambem_reativa(): void
    {
        $this->assinatura('2027-04-10');
        $this->processarEm('2027-04-10');
        $this->processarEm('2027-04-25');
        $this->assertFalse($this->loja->fresh()->ativa);

        $this->actingAs($this->operador, 'plataforma')->post('/plataforma/faturas/'.Fatura::firstOrFail()->id.'/cancelar')->assertSessionHas('sucesso');

        $this->assertSame('cancelada', Fatura::firstOrFail()->situacao);
        $this->assertTrue($this->loja->fresh()->ativa);
    }

    public function test_assinatura_cancelada_nao_gera_faturas(): void
    {
        $this->assinatura('2027-04-10')->update(['situacao' => 'cancelada']);

        $this->assertSame(0, $this->processarEm('2027-04-05')['geradas']);
    }

    public function test_tela_da_assinatura_so_para_administrador(): void
    {
        $this->assinatura('2027-04-10');
        $this->processarEm('2027-04-05');

        $this->actingAs($this->admin->fresh(), 'web')->get('/loja/assinatura')
            ->assertInertia(fn (Assert $p) => $p->component('loja/assinatura')
                ->where('assinatura.valorMensal', 350)
                ->has('faturas', 1)
                ->where('faturas.0.situacao', 'aberta'));

        $vendedor = User::factory()->for($this->loja)->create();
        $this->actingAs($vendedor, 'web')->get('/loja/assinatura')->assertForbidden();
    }

    public function test_operador_cria_e_altera_mensalidade(): void
    {
        $this->actingAs($this->operador, 'plataforma')->put("/plataforma/lojas/{$this->loja->id}/assinatura", [
            'valor_mensal' => 350, 'dia_vencimento' => 5, 'inicio_cobranca' => '2027-05-05', 'situacao' => 'ativa',
        ])->assertSessionHas('sucesso');

        $this->assertSame(5, $this->loja->assinatura()->firstOrFail()->dia_vencimento);

        $this->actingAs($this->operador, 'plataforma')->put("/plataforma/lojas/{$this->loja->id}/assinatura", [
            'valor_mensal' => 350, 'dia_vencimento' => 31, 'inicio_cobranca' => '2027-05-05', 'situacao' => 'ativa',
        ])->assertSessionHasErrors('dia_vencimento');

        $this->assertSame(['mensalidade criada'], $this->loja->eventos()->pluck('acao')->all());
    }

    // Asaas -----------------------------------------------------------------

    private function usarAsaas(): void
    {
        config([
            'alinhavo.cobranca.gateway' => 'asaas',
            'alinhavo.cobranca.asaas.url' => 'https://api-sandbox.asaas.com/v3',
            'alinhavo.cobranca.asaas.chave' => '$aact_hmlg_teste',
            'alinhavo.cobranca.asaas.token_webhook' => str_repeat('t', 40),
        ]);
    }

    public function test_asaas_cria_cliente_e_cobranca_e_o_webhook_confirma(): void
    {
        $this->usarAsaas();
        Http::fake([
            '*/customers' => Http::response(['id' => 'cus_123']),
            '*/payments' => Http::response(['id' => 'pay_456', 'invoiceUrl' => 'https://sandbox.asaas.com/i/456', 'status' => 'PENDING']),
        ]);
        $this->assinatura('2027-04-10');
        $this->processarEm('2027-04-10');
        $this->processarEm('2027-04-25');
        $this->assertFalse($this->loja->fresh()->ativa);

        $fatura = Fatura::firstOrFail();
        $this->assertSame('pay_456', $fatura->gateway_id);
        $this->assertSame('https://sandbox.asaas.com/i/456', $fatura->link_pagamento);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/payments')
            && $r['customer'] === 'cus_123' && $r['value'] === 350.0 && $r['dueDate'] === '2027-04-10'
            && $r->hasHeader('access_token', '$aact_hmlg_teste'));

        $evento = ['id' => 'evt_1', 'event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_456', 'billingType' => 'PIX', 'paymentDate' => '2027-04-25']];

        $this->postJson('/webhooks/asaas', $evento, ['asaas-access-token' => 'errado'])->assertUnauthorized();
        $this->assertSame('aberta', $fatura->fresh()->situacao);

        $this->postJson('/webhooks/asaas', $evento, ['asaas-access-token' => str_repeat('t', 40)])->assertOk();
        $fatura->refresh();
        $this->assertSame('paga', $fatura->situacao);
        $this->assertSame('Pix', $fatura->forma_pagamento);
        $this->assertTrue($this->loja->fresh()->ativa);

        // O Asaas repete eventos: o segundo é ignorado.
        $this->postJson('/webhooks/asaas', $evento, ['asaas-access-token' => str_repeat('t', 40)])->assertJson(['repetido' => true]);
    }

    public function test_asaas_fora_do_ar_deixa_a_fatura_para_tentar_de_novo(): void
    {
        $this->usarAsaas();
        $this->loja->update(['cnpj' => null]);
        Http::fake([
            '*/customers' => Http::response(['id' => 'cus_1']),
            '*/payments' => Http::response(['id' => 'pay_1', 'invoiceUrl' => 'https://x.test/i/1']),
        ]);
        $this->assinatura('2027-04-10');

        $this->processarEm('2027-04-05');
        $fatura = Fatura::firstOrFail();
        $this->assertNull($fatura->gateway_id);
        $this->assertStringContainsString('CNPJ', $fatura->observacao);
        Http::assertNothingSent();

        // Cadastrou o CNPJ: a rotina do dia seguinte cobra.
        $this->loja->update(['cnpj' => '11222333000181']);
        $this->processarEm('2027-04-06');
        $this->assertSame('pay_1', $fatura->fresh()->gateway_id);
        $this->assertNull($fatura->fresh()->observacao);
    }
}
