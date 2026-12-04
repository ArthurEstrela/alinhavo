<?php

namespace App\Http\Controllers;

use App\Enums\MotivoAjuste;
use App\Estoque\Estoque;
use App\Models\Categoria;
use App\Models\Entrada;
use App\Models\Movimentacao;
use App\Models\Produto;
use App\Models\Variacao;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RF24–RF30: saldo por variação, histórico e ajuste com motivo.
 * Todos consultam; só o administrador ajusta.
 */
class EstoqueController extends Controller
{
    public function index(Request $request): Response
    {
        $loja = $request->user()->loja;
        $filtros = [
            'busca' => trim((string) $request->query('busca')),
            'categoria' => $request->integer('categoria') ?: null,
            'filtro' => in_array($request->query('filtro'), ['baixo', 'zerado'], true) ? $request->query('filtro') : 'todos',
        ];

        $produtos = Produto::query()
            ->where('ativo', true)
            ->with(['categoria:id,nome,atributo1,atributo2', 'variacoes' => fn ($q) => $q->where('ativa', true)])
            ->buscar($filtros['busca'])
            ->when($filtros['categoria'], fn (Builder $q, int $id) => $q->where('categoria_id', $id))
            ->when($filtros['filtro'] === 'baixo', fn (Builder $q) => $q->comEstoqueBaixo($loja))
            ->when($filtros['filtro'] === 'zerado', fn (Builder $q) => $q->comEstoqueZerado())
            ->orderBy('nome')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Produto $p) => $this->paraTela($p, $p->estoqueMinimo($loja)));

        return Inertia::render('estoque/index', [
            'produtos' => $produtos,
            'filtros' => $filtros,
            'categorias' => Categoria::query()->orderBy('nome')->get(['id', 'nome']),
            'contagem' => [
                'baixo' => Produto::where('ativo', true)->comEstoqueBaixo($loja)->count(),
                'zerado' => Produto::where('ativo', true)->comEstoqueZerado()->count(),
            ],
        ]);
    }

    public function show(Request $request, Produto $produto): Response
    {
        $loja = $request->user()->loja;
        $produto->load(['categoria:id,nome,atributo1,atributo2', 'variacoes' => fn ($q) => $q->where('ativa', true)]);

        $movimentacoes = Movimentacao::query()
            ->whereIn('variacao_id', $produto->variacoes()->pluck('id'))
            ->with(['variacao:id,valor1,valor2', 'usuario:id,name'])
            ->orderByDesc('id')
            ->paginate(25)
            ->through(fn (Movimentacao $m) => [
                'id' => $m->id,
                'quando' => $m->created_at->format('d/m/Y H:i'),
                'variacao' => $m->variacao->descricao(),
                'tipo' => $m->tipo->rotulo(),
                'quantidade' => $m->quantidade,
                'saldo' => $m->saldo,
                'motivo' => $m->motivo,
                'usuario' => $m->usuario?->name,
                'entradaId' => $m->origem_type === (new Entrada)->getMorphClass() ? $m->origem_id : null,
            ]);

        return Inertia::render('estoque/show', [
            'produto' => $this->paraTela($produto, $produto->estoqueMinimo($loja)),
            'movimentacoes' => $movimentacoes,
            'motivos' => MotivoAjuste::opcoes(),
        ]);
    }

    public function ajustar(Request $request, Produto $produto, Estoque $estoque): RedirectResponse
    {
        $dados = $request->validate([
            'variacao_id' => ['required', 'integer', Rule::exists('variacoes', 'id')->where('produto_id', $produto->id)->where('ativa', true)],
            'quantidade' => ['required', 'integer', 'min:0', 'max:99999'],
            'motivo' => ['required', Rule::enum(MotivoAjuste::class)],
            'observacao' => ['nullable', 'string', 'max:200', Rule::requiredIf($request->input('motivo') === MotivoAjuste::Outro->value)],
        ], [], ['quantidade' => 'quantidade contada', 'observacao' => 'observação']);

        $motivo = MotivoAjuste::from($dados['motivo'])->rotulo().(filled($dados['observacao'] ?? null) ? ' — '.$dados['observacao'] : '');
        $mov = $estoque->definirQuantidade((int) $dados['variacao_id'], (int) $dados['quantidade'], $motivo);

        return back()->with('sucesso', $mov
            ? 'Estoque ajustado: '.($mov->quantidade > 0 ? '+' : '').$mov->quantidade.' (agora '.$mov->saldo.').'
            : 'A contagem bate com o sistema; nada foi alterado.');
    }

    /**
     * @return array<string, mixed>
     */
    private function paraTela(Produto $p, int $minimo): array
    {
        return [
            'id' => $p->id,
            'codigo' => $p->codigoFormatado(),
            'nome' => $p->nome,
            'categoria' => $p->categoria->nome,
            'atributo1' => $p->categoria->atributo1,
            'atributo2' => $p->categoria->atributo2,
            'minimo' => $minimo,
            'total' => $p->variacoes->sum('quantidade'),
            'variacoes' => $p->variacoes->map(fn (Variacao $v) => [
                'id' => $v->id,
                'valor1' => $v->valor1,
                'valor2' => $v->valor2,
                'descricao' => $v->descricao(),
                'quantidade' => $v->quantidade,
                'baixo' => $v->quantidade < $minimo,
            ])->values(),
        ];
    }
}
