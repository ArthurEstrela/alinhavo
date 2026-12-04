<?php

namespace App\Http\Controllers;

use App\Estoque\RegistrarEntrada;
use App\Models\Entrada;
use App\Models\EntradaItem;
use App\Models\Fornecedor;
use App\Models\Produto;
use App\Models\Variacao;
use App\Support\Dinheiro;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RF11: entrada manual de mercadoria (sem nota ou com nota que não veio em XML).
 */
class EntradaController extends Controller
{
    public function index(): Response
    {
        $entradas = Entrada::query()
            ->with(['fornecedor:id,razao_social,nome_fantasia', 'usuario:id,name', 'nota:id,entrada_id,numero'])
            ->withSum('itens as pecas', 'quantidade')
            ->withCount('itens')
            ->orderByDesc('id')
            ->paginate(20)
            ->through(fn (Entrada $e) => [
                'id' => $e->id,
                'quando' => $e->created_at->format('d/m/Y H:i'),
                'origem' => $e->origem === 'nota' ? 'Nota nº '.$e->nota?->numero : 'Manual',
                'fornecedor' => $e->fornecedor?->nome_fantasia ?: $e->fornecedor?->razao_social,
                'itens' => $e->itens_count,
                'pecas' => (int) $e->pecas,
                'usuario' => $e->usuario->name,
                'observacao' => $e->observacao,
            ]);

        return Inertia::render('entradas/index', ['entradas' => $entradas]);
    }

    public function create(Request $request): Response
    {
        $produto = $request->integer('produto') ? Produto::with(['variacoes' => fn ($q) => $q->where('ativa', true)])->find($request->integer('produto')) : null;

        return Inertia::render('entradas/form', [
            'fornecedores' => Fornecedor::query()->where('ativo', true)->orderBy('razao_social')->get()
                ->map(fn (Fornecedor $f) => ['id' => $f->id, 'nome' => $f->nome_fantasia ?: $f->razao_social]),
            'produtoInicial' => $produto ? $this->produtoParaBusca($produto) : null,
        ]);
    }

    /**
     * Busca para a tela de entrada: produtos com as variações e o custo atual.
     */
    public function buscar(Request $request): JsonResponse
    {
        $termo = trim((string) $request->query('busca'));

        if (mb_strlen($termo) < 2) {
            return response()->json([]);
        }

        $produtos = Produto::query()
            ->where('ativo', true)
            ->with(['variacoes' => fn ($q) => $q->where('ativa', true)])
            ->buscar($termo)
            ->orderBy('nome')
            ->limit(8)
            ->get();

        return response()->json($produtos->map(fn (Produto $p) => $this->produtoParaBusca($p)));
    }

    public function store(Request $request, RegistrarEntrada $registrar): RedirectResponse
    {
        $lojaId = $request->user()->loja_id;

        $request->merge([
            'itens' => collect($request->input('itens', []))->map(fn ($i) => [
                'variacao_id' => $i['variacao_id'] ?? null,
                'quantidade' => $i['quantidade'] ?? null,
                'custo_unitario' => filled($i['custo_unitario'] ?? null) ? Dinheiro::normalizar($i['custo_unitario']) : null,
            ])->all(),
        ]);

        $dados = $request->validate([
            'fornecedor_id' => ['nullable', 'integer', Rule::exists('fornecedores', 'id')->where('loja_id', $lojaId)],
            'observacao' => ['nullable', 'string', 'max:500'],
            'itens' => ['required', 'array', 'min:1', 'max:300'],
            'itens.*.variacao_id' => ['required', 'integer', 'distinct', Rule::exists('variacoes', 'id')->where('loja_id', $lojaId)->where('ativa', true)],
            'itens.*.quantidade' => ['required', 'integer', 'min:1', 'max:9999'],
            'itens.*.custo_unitario' => ['nullable', 'numeric', 'min:0', 'max:999999'],
        ], [
            'itens.required' => 'Adicione pelo menos um item.',
            'itens.*.variacao_id.distinct' => 'Esta variação aparece duas vezes.',
            'itens.*.variacao_id.exists' => 'Variação não encontrada.',
        ], [
            'fornecedor_id' => 'fornecedor',
            'observacao' => 'observação',
            'itens.*.quantidade' => 'quantidade',
            'itens.*.custo_unitario' => 'custo',
        ]);

        $entrada = $registrar->executar(
            array_map(fn ($i) => [
                'variacao_id' => (int) $i['variacao_id'],
                'quantidade' => (int) $i['quantidade'],
                'custo_unitario' => $i['custo_unitario'] !== null ? (float) $i['custo_unitario'] : null,
            ], $dados['itens']),
            $dados['fornecedor_id'] ?? null,
            $dados['observacao'] ?? null,
        );

        $pecas = array_sum(array_column($dados['itens'], 'quantidade'));

        return to_route('entradas.show', $entrada)->with('sucesso', "Entrada registrada: {$pecas} peças somadas ao estoque.");
    }

    public function show(Entrada $entrada): Response
    {
        $entrada->load(['fornecedor', 'usuario:id,name', 'nota:id,entrada_id,numero', 'itens.variacao.produto:id,codigo,nome']);

        return Inertia::render('entradas/show', [
            'entrada' => [
                'id' => $entrada->id,
                'quando' => $entrada->created_at->format('d/m/Y H:i'),
                'origem' => $entrada->origem === 'nota' ? 'Nota nº '.$entrada->nota?->numero : 'Manual',
                'notaId' => $entrada->nota?->id,
                'fornecedor' => $entrada->fornecedor?->nome_fantasia ?: $entrada->fornecedor?->razao_social,
                'usuario' => $entrada->usuario->name,
                'observacao' => $entrada->observacao,
                'itens' => $entrada->itens->map(fn (EntradaItem $i) => [
                    'id' => $i->id,
                    'produtoId' => $i->variacao->produto_id,
                    'codigo' => $i->variacao->produto->codigoFormatado(),
                    'produto' => $i->variacao->produto->nome,
                    'variacao' => $i->variacao->descricao(),
                    'quantidade' => $i->quantidade,
                    'custo' => $i->custo_unitario !== null ? (float) $i->custo_unitario : null,
                ]),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function produtoParaBusca(Produto $p): array
    {
        return [
            'id' => $p->id,
            'codigo' => $p->codigoFormatado(),
            'nome' => $p->nome,
            'custo' => (float) $p->preco_custo,
            'variacoes' => $p->variacoes->map(fn (Variacao $v) => [
                'id' => $v->id,
                'descricao' => $v->descricao(),
                'valor1' => $v->valor1,
                'valor2' => $v->valor2,
                'quantidade' => $v->quantidade,
            ])->values(),
        ];
    }
}
