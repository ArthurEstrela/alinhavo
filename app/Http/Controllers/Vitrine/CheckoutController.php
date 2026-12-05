<?php

namespace App\Http\Controllers\Vitrine;

use App\Http\Controllers\Controller;
use App\Models\Loja;
use App\Rules\Cpf;
use App\Site\Catalogo;
use App\Site\FecharPedido;
use App\Site\Frete\FalhaFrete;
use App\Site\Frete\OpcoesDeEntrega;
use App\Site\PedidoInvalido;
use App\Site\Sacola;
use App\Support\Documento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** RF69–RF71: finalizar a compra (dados, entrega e pagamento numa página só). */
class CheckoutController extends Controller
{
    private function loja(Request $request): Loja
    {
        return $request->attributes->get('loja');
    }

    private function sacola(Request $request): Sacola
    {
        return new Sacola($request->session(), $this->loja($request));
    }

    public function show(Request $request): View|RedirectResponse
    {
        $sacola = $this->sacola($request);
        $avisos = $sacola->ajustar();
        if ($sacola->linhas()->isEmpty()) {
            return to_route('vitrine.sacola');
        }
        $loja = $this->loja($request);

        return view('vitrine.checkout', [
            'menu' => (new Catalogo($loja))->menu(),
            'linhas' => $sacola->linhas(),
            'subtotal' => $sacola->subtotal(),
            'avisos' => $avisos,
            'mpPublicKey' => config('alinhavo.site.integracoes') === 'simulada' ? null : $loja->mp_public_key,
            'simulada' => config('alinhavo.site.integracoes') === 'simulada',
            'parcelasMaximas' => max(1, (int) $loja->parcelas_maximas),
            'pagamentoPronto' => config('alinhavo.site.integracoes') === 'simulada' || (filled($loja->mp_access_token) && filled($loja->mp_public_key)),
        ]);
    }

    public function frete(Request $request, OpcoesDeEntrega $opcoes): JsonResponse
    {
        $request->validate(['cep' => ['required', 'string']]);

        try {
            $lista = $opcoes->para($this->loja($request), $request->input('cep'), $this->sacola($request));
        } catch (FalhaFrete $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json(['opcoes' => array_map(fn ($o) => $o->paraTela(), $lista)]);
    }

    public function store(Request $request, OpcoesDeEntrega $opcoes, FecharPedido $fechar): JsonResponse
    {
        // Contra robôs testando cartões: poucas tentativas por visitante.
        $chave = 'checkout:'.$this->loja($request)->id.':'.$request->ip();
        if (RateLimiter::tooManyAttempts($chave, 8)) {
            return response()->json(['erro' => 'Muitas tentativas. Espere alguns minutos e tente de novo.'], 429);
        }
        RateLimiter::hit($chave, 600);

        $request->merge([
            'cpf' => Documento::limparCpf($request->input('cpf')),
            'cep' => preg_replace('/\D/', '', (string) $request->input('cep')),
            'telefone' => preg_replace('/\D/', '', (string) $request->input('telefone')),
        ]);
        $retirada = (int) $request->input('frete_servico') === 0;

        $dados = $request->validate([
            'nome' => ['required', 'string', 'min:3', 'max:120'],
            'cpf' => ['required', new Cpf],
            'email' => ['required', 'email', 'max:255'],
            'telefone' => ['required', 'string', 'min:10', 'max:11'],
            'frete_servico' => ['required', 'integer', 'min:0'],
            'cep' => [Rule::requiredIf(! $retirada), 'nullable', 'digits:8'],
            'logradouro' => [Rule::requiredIf(! $retirada), 'nullable', 'string', 'max:120'],
            'numero_endereco' => [Rule::requiredIf(! $retirada), 'nullable', 'string', 'max:20'],
            'complemento' => ['nullable', 'string', 'max:80'],
            'bairro' => [Rule::requiredIf(! $retirada), 'nullable', 'string', 'max:80'],
            'cidade' => [Rule::requiredIf(! $retirada), 'nullable', 'string', 'max:80'],
            'uf' => [Rule::requiredIf(! $retirada), 'nullable', 'string', 'size:2'],
            'forma' => ['required', Rule::in(['pix', 'cartao'])],
            'cartao' => ['required_if:forma,cartao', 'nullable', 'array'],
            'cartao.token' => ['required_if:forma,cartao', 'nullable', 'string'],
            'cartao.payment_method_id' => ['required_if:forma,cartao', 'nullable', 'string'],
            'cartao.issuer_id' => ['nullable'],
            'cartao.installments' => ['nullable', 'integer', 'min:1', 'max:24'],
            'cartao.payer' => ['nullable', 'array'],
        ], [
            'telefone.min' => 'Informe o celular com DDD.',
            'cep.digits' => 'O CEP tem 8 números.',
        ], ['numero_endereco' => 'número', 'frete_servico' => 'entrega']);

        $loja = $this->loja($request);
        $sacola = $this->sacola($request);
        if ($avisos = $sacola->ajustar()) {
            return response()->json(['erro' => implode(' ', $avisos), 'recarregar' => true], 409);
        }

        if ($retirada) {
            $frete = $opcoes->retirada($loja);
        } else {
            try {
                // O preço do frete vem da cotação no servidor, nunca do navegador.
                $frete = $opcoes->escolher($loja, $dados['cep'], $sacola, (int) $dados['frete_servico']);
            } catch (FalhaFrete $e) {
                return response()->json(['erro' => $e->getMessage()], 422);
            }
        }
        if ($frete === null) {
            return response()->json(['erro' => 'Escolha a entrega de novo: o frete mudou.'], 422);
        }

        $uf = isset($dados['uf']) ? strtoupper($dados['uf']) : null;

        try {
            $pedido = $fechar->executar($loja, $sacola, [...$dados, 'uf' => $uf], $frete, $dados['cartao'] ?? null);
        } catch (PedidoInvalido $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        RateLimiter::clear($chave);

        return response()->json(['redirect' => route('vitrine.pedido', $pedido->token)]);
    }
}
