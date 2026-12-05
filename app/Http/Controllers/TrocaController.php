<?php

namespace App\Http\Controllers;

use App\Models\Troca;
use App\Models\TrocaItem;
use App\Models\Vale;
use App\Models\Venda;
use App\Support\LojaAtual;
use App\Vendas\RegistrarTroca;
use App\Vendas\VendaInvalida;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Trocas, devoluções e vales-troca no balcão. */
class TrocaController extends Controller
{
    public function index(Request $request): Response
    {
        $codigo = Vale::normalizar($request->query('busca'));

        return Inertia::render('trocas/index', [
            'trocas' => Troca::with(['venda:id,numero', 'cliente:id,nome', 'usuario:id,name', 'vale'])->orderByDesc('id')->paginate(25)->withQueryString()
                ->through(fn (Troca $t) => [
                    'id' => $t->id,
                    'numero' => $t->numeroFormatado(),
                    'quando' => $t->created_at->format('d/m/Y H:i'),
                    'venda' => $t->venda->numeroFormatado(),
                    'vendaId' => $t->venda_id,
                    'cliente' => $t->cliente?->nome,
                    'motivo' => Troca::MOTIVOS[$t->motivo] ?? $t->motivo,
                    'destino' => $t->destino === 'vale' ? 'Vale '.$t->vale?->codigo : 'Dinheiro',
                    'valor' => (float) $t->valor,
                    'quem' => $t->usuario->name,
                ]),
            'vale' => $codigo !== '' ? Vale::with('cliente:id,nome')->where('codigo', $codigo)->first()?->paraTela() : null,
            'busca' => $codigo,
            'valesAtivos' => Vale::whereNull('cancelado_em')->where('saldo', '>', 0)->whereDate('validade', '>=', today())->count(),
            'saldoAtivo' => (float) Vale::whereNull('cancelado_em')->where('saldo', '>', 0)->whereDate('validade', '>=', today())->sum('saldo'),
        ]);
    }

    /** Qualquer vendedor faz a troca: acha a venda pelo número do comprovante. */
    public function buscarVenda(Request $request): RedirectResponse
    {
        $numero = (int) preg_replace('/\D/', '', (string) $request->query('numero'));
        $venda = $numero > 0 ? Venda::where('numero', $numero)->first() : null;

        return $venda
            ? to_route('trocas.create', $venda)
            : back()->withErrors(['numero' => 'Nenhuma venda com esse número.']);
    }

    public function create(Request $request, Venda $venda, LojaAtual $lojaAtual): Response|RedirectResponse
    {
        $venda->load(['itens.variacao.produto:id,codigo,nome', 'cliente:id,nome', 'loja:id,prazo_troca_dias,validade_vale_dias']);
        $devolvido = TrocaItem::whereIn('venda_item_id', $venda->itens->pluck('id'))
            ->selectRaw('venda_item_id, SUM(quantidade) as q')->groupBy('venda_item_id')->pluck('q', 'venda_item_id');
        $subtotal = (float) $venda->subtotal;
        $fator = $subtotal > 0 ? 1 - (float) $venda->desconto / $subtotal : 1;

        return Inertia::render('vendas/troca', [
            'venda' => [
                'id' => $venda->id,
                'numero' => $venda->numeroFormatado(),
                'quando' => $venda->created_at->format('d/m/Y'),
                'dias' => (int) $venda->created_at->startOfDay()->diffInDays(today()),
                'cliente' => $venda->cliente?->nome,
                'cancelada' => $venda->cancelada(),
                'site' => $venda->canal === 'site',
                'itens' => $venda->itens->map(fn ($i) => [
                    'id' => $i->id,
                    'descricao' => trim($i->variacao->produto->nome.' '.$i->variacao->descricao()),
                    'codigo' => $i->variacao->produto->codigoFormatado(),
                    'vendidas' => $i->quantidade,
                    'resta' => $i->quantidade - (int) ($devolvido[$i->id] ?? 0),
                    'valor' => round((float) $i->preco_unitario * $fator, 2),
                ]),
            ],
            'prazo' => $venda->loja->prazo_troca_dias,
            'validadeVale' => $venda->loja->validade_vale_dias,
            'motivos' => collect(Troca::MOTIVOS)->map(fn ($r, $v) => ['valor' => $v, 'rotulo' => $r])->values(),
        ]);
    }

    public function store(Request $request, Venda $venda, RegistrarTroca $registrar): RedirectResponse
    {
        $dados = $request->validate([
            'itens' => ['required', 'array'],
            'itens.*' => ['integer', 'min:0', 'max:999'],
            'destino' => ['required', 'in:vale,dinheiro'],
            'motivo' => ['required', 'string'],
            'observacao' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $troca = $registrar->executar($venda, $request->user(), $dados['itens'], $dados['destino'], $dados['motivo'], $dados['observacao'] ?? null);
        } catch (VendaInvalida $e) {
            return back()->withErrors(['troca' => $e->getMessage()]);
        }

        return to_route('trocas.show', $troca);
    }

    public function show(Troca $troca): Response
    {
        $troca->load(['itens.variacao.produto:id,nome', 'venda:id,numero', 'cliente:id,nome', 'usuario:id,name', 'vale', 'loja:id,nome,razao_social,cnpj']);

        return Inertia::render('trocas/show', [
            'troca' => [
                'id' => $troca->id,
                'numero' => $troca->numeroFormatado(),
                'quando' => $troca->created_at->format('d/m/Y H:i'),
                'venda' => $troca->venda->numeroFormatado(),
                'vendaId' => $troca->venda_id,
                'cliente' => $troca->cliente?->nome,
                'motivo' => Troca::MOTIVOS[$troca->motivo] ?? $troca->motivo,
                'destino' => $troca->destino,
                'valor' => (float) $troca->valor,
                'quem' => $troca->usuario->name,
                'itens' => $troca->itens->map(fn ($i) => [
                    'descricao' => trim($i->variacao->produto->nome.' '.$i->variacao->descricao()),
                    'quantidade' => $i->quantidade,
                    'total' => (float) $i->total,
                ]),
                'vale' => $troca->vale?->paraTela(),
                'loja' => $troca->loja->nome,
            ],
        ]);
    }

    /** Caixa: confere o vale antes de usar. */
    public function vale(Request $request): JsonResponse
    {
        $vale = Vale::with('cliente:id,nome')->where('codigo', Vale::normalizar($request->query('codigo')))->first();

        return $vale ? response()->json($vale->paraTela()) : response()->json(['erro' => 'Vale-troca não encontrado.'], 404);
    }

    public function cancelarVale(Request $request, Vale $vale): RedirectResponse
    {
        $request->validate(['motivo' => ['nullable', 'string', 'max:200']]);
        abort_if($vale->cancelado_em !== null, 409);
        $vale->update(['cancelado_em' => now()]);

        return back()->with('sucesso', "Vale {$vale->codigo} cancelado.");
    }
}
