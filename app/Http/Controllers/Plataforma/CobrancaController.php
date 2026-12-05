<?php

namespace App\Http\Controllers\Plataforma;

use App\Cobranca\Cobranca;
use App\Cobranca\FalhaGateway;
use App\Http\Controllers\Controller;
use App\Models\Assinatura;
use App\Models\EventoPlataforma;
use App\Models\Fatura;
use App\Models\Loja;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

/** Mensalidade de uma loja, pelo painel da plataforma. */
class CobrancaController extends Controller
{
    public function assinatura(Request $request, Loja $loja): RedirectResponse
    {
        $dados = $request->validate([
            'valor_mensal' => ['required', 'numeric', 'min:0', 'max:99999'],
            'dia_vencimento' => ['required', 'integer', 'between:1,28'],
            'inicio_cobranca' => ['required', 'date'],
            'situacao' => ['required', 'in:ativa,cancelada'],
        ], [], ['valor_mensal' => 'mensalidade', 'dia_vencimento' => 'dia de vencimento', 'inicio_cobranca' => 'primeira cobrança']);

        $assinatura = Assinatura::firstOrNew(['loja_id' => $loja->id]);
        $nova = ! $assinatura->exists;
        $assinatura->fill([
            ...$dados,
            'cancelada_em' => $dados['situacao'] === 'cancelada' ? ($assinatura->cancelada_em ?? now()) : null,
        ])->save();

        $valor = Number::currency((float) $dados['valor_mensal'], 'BRL', 'pt_BR');
        EventoPlataforma::registrar(
            $loja,
            $nova ? 'mensalidade criada' : 'mensalidade alterada',
            "{$valor}, dia {$dados['dia_vencimento']}, a partir de ".Carbon::parse($dados['inicio_cobranca'])->format('d/m/Y').($dados['situacao'] === 'cancelada' ? ', cancelada' : ''),
            $request->user('plataforma'),
        );

        return back()->with('sucesso', 'Mensalidade salva. Faturas que já existem continuam com o valor antigo.');
    }

    public function gerar(Loja $loja, Cobranca $cobranca): RedirectResponse
    {
        $assinatura = $loja->assinatura;
        abort_if($assinatura === null || ! $assinatura->ativa(), 409, 'A loja não tem mensalidade ativa.');

        $criadas = $cobranca->gerarFaturas($assinatura);

        return back()->with('sucesso', $criadas->isEmpty()
            ? 'Nenhuma fatura nova: a próxima aparece '.config('alinhavo.cobranca.dias_antes').' dias antes do vencimento.'
            : "Faturas geradas: {$criadas->map->rotuloReferencia()->implode(', ')}.");
    }

    public function pagar(Request $request, Fatura $fatura, Cobranca $cobranca): RedirectResponse
    {
        $dados = $request->validate([
            'pago_em' => ['required', 'date', 'before_or_equal:today'],
            'forma' => ['required', 'string', 'max:30'],
        ], [], ['pago_em' => 'data do pagamento', 'forma' => 'forma de pagamento']);
        abort_unless($fatura->aberta(), 409, 'Esta fatura não está em aberto.');

        $cobranca->registrarPagamento($fatura, Carbon::parse($dados['pago_em'])->setTimeFrom(now()), $dados['forma'], $request->user('plataforma'));

        return back()->with('sucesso', "Fatura de {$fatura->rotuloReferencia()} marcada como paga.");
    }

    public function cancelar(Request $request, Fatura $fatura, Cobranca $cobranca): RedirectResponse
    {
        abort_unless($fatura->aberta(), 409, 'Esta fatura não está em aberto.');

        try {
            $cobranca->cancelarFatura($fatura, $request->user('plataforma'));
        } catch (FalhaGateway $e) {
            return back()->withErrors(['fatura' => $e->getMessage()]);
        }

        return back()->with('sucesso', "Fatura de {$fatura->rotuloReferencia()} cancelada.");
    }

    public function reemitir(Fatura $fatura, Cobranca $cobranca): RedirectResponse
    {
        abort_unless($fatura->aberta() && $fatura->gateway_id === null, 409);

        $cobranca->emitirNoGateway($fatura);
        $fatura->refresh();

        return $fatura->observacao
            ? back()->withErrors(['fatura' => $fatura->observacao])
            : back()->with('sucesso', 'Cobrança criada no gateway.');
    }
}
