<?php

namespace App\Http\Controllers;

use App\Caixa\CaixaInvalido;
use App\Caixa\ControleCaixa;
use App\Enums\FormaPagamento;
use App\Models\Caixa;
use App\Models\CaixaMovimento;
use App\Vendas\Centavos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Controle de caixa: abertura, sangria, suprimento, fechamento e histórico. */
class CaixaController extends Controller
{
    public function __construct(private ControleCaixa $controle) {}

    /** Histórico dos caixas (administrador). */
    public function index(): Response
    {
        return Inertia::render('caixas/index', [
            'caixas' => Caixa::with(['abertoPor:id,name', 'fechadoPor:id,name'])
                ->withSum(['vendas as vendido' => fn ($q) => $q->where('situacao', '!=', 'cancelada')], 'total')
                ->orderByDesc('id')->paginate(25)->withQueryString()
                ->through(fn (Caixa $c) => [
                    'id' => $c->id,
                    'numero' => $c->numeroFormatado(),
                    'aberto' => $c->aberto(),
                    'abertura' => $c->aberto_em->format('d/m/Y H:i'),
                    'abertoPor' => $c->abertoPor->name,
                    'fechamento' => $c->fechado_em?->format('d/m/Y H:i'),
                    'fechadoPor' => $c->fechadoPor?->name,
                    'vendido' => (float) ($c->vendido ?? 0),
                    'diferenca' => $c->diferenca_dinheiro !== null ? (float) $c->diferenca_dinheiro : null,
                ]),
        ]);
    }

    public function abrir(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'troco' => ['required', 'numeric', 'min:0', 'max:100000'],
            'observacao' => ['nullable', 'string', 'max:255'],
        ], [], ['troco' => 'troco']);

        try {
            $caixa = $this->controle->abrir($request->user(), Centavos::de($dados['troco']), $dados['observacao'] ?? null);
        } catch (CaixaInvalido $e) {
            return back()->withErrors(['caixa' => $e->getMessage()]);
        }

        return back()->with('sucesso', "Caixa nº {$caixa->numeroFormatado()} aberto. Boas vendas!");
    }

    public function movimento(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'tipo' => ['required', 'in:sangria,suprimento'],
            'valor' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'motivo' => ['required', 'string', 'max:200'],
        ], [], ['valor' => 'valor', 'motivo' => 'motivo']);

        try {
            $m = $this->controle->movimentar($request->user(), $dados['tipo'], Centavos::de($dados['valor']), $dados['motivo']);
        } catch (CaixaInvalido $e) {
            return back()->withErrors(['caixa' => $e->getMessage()]);
        }

        return back()->with('sucesso', CaixaMovimento::TIPOS[$m->tipo].' de '.Centavos::formatar(Centavos::de($m->valor)).' registrada.');
    }

    /** Fechamento: o vendedor conta sem ver o esperado (fechamento cego); o administrador vê. */
    public function fechamento(Request $request, Caixa $caixa): Response|RedirectResponse
    {
        if (! $caixa->aberto()) {
            return to_route('caixas.show', $caixa);
        }

        return Inertia::render('caixas/fechar', [
            'caixa' => $this->paraTela($caixa, mostrarEsperado: $request->user()->eAdministrador()),
        ]);
    }

    public function fechar(Request $request, Caixa $caixa): RedirectResponse
    {
        $dados = $request->validate([
            'contado.dinheiro' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'contado.pix' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'contado.debito' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'contado.credito' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'observacao' => ['nullable', 'string', 'max:255'],
        ], [], ['contado.dinheiro' => 'dinheiro contado']);

        $contado = [];
        foreach (ControleCaixa::CONFERIDAS as $f) {
            $v = $dados['contado'][$f] ?? null;
            $contado[$f] = $v === null || $v === '' ? null : Centavos::de($v);
        }

        try {
            $this->controle->fechar($request->user(), $caixa, $contado, $dados['observacao'] ?? null);
        } catch (CaixaInvalido $e) {
            return back()->withErrors(['caixa' => $e->getMessage()]);
        }

        return to_route('caixas.show', $caixa)->with('sucesso', 'Caixa fechado.');
    }

    public function show(Request $request, Caixa $caixa): Response
    {
        // Caixa aberto: só o administrador acompanha as contas parciais.
        abort_if($caixa->aberto() && ! $request->user()->eAdministrador(), 403);

        return Inertia::render('caixas/show', [
            'caixa' => $this->paraTela($caixa, mostrarEsperado: true),
            // O atalho para vender só faz sentido logo depois de fechar o último caixa.
            'ultimo' => ! $caixa->aberto() && ! Caixa::where('numero', '>', $caixa->numero)->exists() && ! Caixa::emAberto()->exists(),
        ]);
    }

    /** @return array<string, mixed> */
    private function paraTela(Caixa $caixa, bool $mostrarEsperado): array
    {
        $caixa->load(['abertoPor:id,name', 'fechadoPor:id,name', 'movimentos.usuario:id,name', 'loja:id,nome']);
        $resumo = $this->controle->resumo($caixa);
        $reais = fn (int $c) => $c / 100;

        // Fechado: vale o retrato guardado no fechamento (uma venda cancelada depois não muda o fechamento).
        $esperado = $caixa->aberto()
            ? array_map($reais, $resumo['esperado'])
            : array_map(fn ($v) => (float) $v, $caixa->esperado ?? []);

        $formas = collect(FormaPagamento::cases())->map(fn (FormaPagamento $f) => [
            'forma' => $f->value,
            'rotulo' => $f->rotulo(),
            'vendas' => $mostrarEsperado ? $reais($resumo['porForma'][$f->value]['valor']) : null,
            'qtd' => $resumo['porForma'][$f->value]['qtd'],
            'confere' => in_array($f->value, ControleCaixa::CONFERIDAS, true),
            'esperado' => $mostrarEsperado ? ($esperado[$f->value] ?? 0) : null,
            'contado' => isset($caixa->contado[$f->value]) ? (float) $caixa->contado[$f->value] : null,
        ])->values();

        return [
            'id' => $caixa->id,
            'numero' => $caixa->numeroFormatado(),
            'loja' => $caixa->loja->nome,
            'aberto' => $caixa->aberto(),
            'abertura' => $caixa->aberto_em->format('d/m/Y H:i'),
            'abertoPor' => $caixa->abertoPor->name,
            'fechamento' => $caixa->fechado_em?->format('d/m/Y H:i'),
            'fechadoPor' => $caixa->fechadoPor?->name,
            'observacaoAbertura' => $caixa->observacao_abertura,
            'observacaoFechamento' => $caixa->observacao_fechamento,
            'troco' => $reais($resumo['troco']),
            'vendido' => $mostrarEsperado ? $reais($resumo['vendas']) : null,
            'qtdVendas' => $resumo['qtdVendas'],
            'suprimentos' => $reais($resumo['suprimentos']),
            'sangrias' => $reais($resumo['sangrias']),
            'devolucoes' => $reais($resumo['devolucoes']),
            'cego' => ! $mostrarEsperado,
            'formas' => $formas,
            'diferenca' => $caixa->diferenca_dinheiro !== null ? (float) $caixa->diferenca_dinheiro : null,
            'movimentos' => $caixa->movimentos->sortBy('id')->values()->map(fn (CaixaMovimento $m) => [
                'id' => $m->id,
                'tipo' => $m->tipo,
                'rotulo' => CaixaMovimento::TIPOS[$m->tipo],
                'valor' => (float) $m->valor,
                'motivo' => $m->motivo,
                'quem' => $m->usuario->name,
                'hora' => $m->created_at->format('d/m H:i'),
            ]),
        ];
    }
}
