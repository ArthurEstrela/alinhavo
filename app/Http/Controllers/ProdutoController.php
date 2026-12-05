<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProdutoRequest;
use App\Models\Categoria;
use App\Models\Fornecedor;
use App\Models\Produto;
use App\Models\Variacao;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RF06–RF10. O vendedor consulta; o administrador cadastra, edita e inativa.
 */
class ProdutoController extends Controller
{
    public function index(Request $request): Response
    {
        $filtros = [
            'busca' => trim((string) $request->query('busca')),
            'categoria' => $request->integer('categoria') ?: null,
            'situacao' => in_array($request->query('situacao'), ['ativos', 'inativos', 'todos'], true) ? $request->query('situacao') : 'ativos',
        ];
        $verCusto = $request->user()->eAdministrador();

        $produtos = Produto::query()
            ->with(['categoria:id,nome,atributo1,atributo2', 'fornecedor:id,razao_social,nome_fantasia', 'variacoes'])
            ->buscar($filtros['busca'])
            ->when($filtros['categoria'], fn (Builder $q, int $id) => $q->where('categoria_id', $id))
            ->when($filtros['situacao'] !== 'todos', fn (Builder $q) => $q->where('ativo', $filtros['situacao'] === 'ativos'))
            ->orderBy('nome')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Produto $p) => [
                'id' => $p->id,
                'codigo' => $p->codigoFormatado(),
                'nome' => $p->nome,
                'categoria' => $p->categoria->nome,
                'fornecedor' => $p->fornecedor?->nome_fantasia ?: $p->fornecedor?->razao_social,
                'precoVenda' => (float) $p->preco_venda,
                'precoCusto' => $verCusto ? (float) $p->preco_custo : null,
                'ativo' => $p->ativo,
                'variacoes' => $p->variacoes->where('ativa', true)->values()->map(fn (Variacao $v) => [
                    'id' => $v->id,
                    'descricao' => $v->descricao(),
                    'codigo' => $v->codigoEtiqueta(),
                    'quantidade' => $v->quantidade,
                ]),
                'estoque' => $p->variacoes->where('ativa', true)->sum('quantidade'),
            ]);

        return Inertia::render('produtos/index', [
            'produtos' => $produtos,
            'filtros' => $filtros,
            'categorias' => Categoria::query()->orderBy('nome')->get(['id', 'nome']),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('produtos/form', $this->dadosDoFormulario($request, null));
    }

    public function store(ProdutoRequest $request): RedirectResponse
    {
        $produto = DB::transaction(function () use ($request) {
            $produto = Produto::create($request->safe()->except('variacoes'));
            $this->sincronizarVariacoes($produto, $request->validated('variacoes'));

            return $produto;
        });

        return to_route('produtos.index', ['busca' => $produto->codigoFormatado()])
            ->with('sucesso', "Produto {$produto->codigoFormatado()} cadastrado.");
    }

    public function edit(Request $request, Produto $produto): Response
    {
        return Inertia::render('produtos/form', $this->dadosDoFormulario($request, $produto));
    }

    public function update(ProdutoRequest $request, Produto $produto): RedirectResponse
    {
        DB::transaction(function () use ($request, $produto) {
            $produto->update($request->safe()->except('variacoes'));
            $this->sincronizarVariacoes($produto, $request->validated('variacoes'));
        });

        return to_route('produtos.index')->with('sucesso', 'Produto atualizado.');
    }

    public function alternarSituacao(Produto $produto): RedirectResponse
    {
        $produto->update(['ativo' => ! $produto->ativo]);

        return back()->with('sucesso', $produto->ativo ? 'Produto reativado.' : 'Produto inativado.');
    }

    /**
     * Cria, atualiza e inativa variações conforme a grade enviada.
     * Variações não são apagadas: quando saem da grade, ficam inativas
     * (o histórico de estoque e vendas continua apontando para elas).
     *
     * @param  array<int, array{id: ?int, valor1: ?string, valor2: ?string, ean: ?string}>  $linhas
     */
    private function sincronizarVariacoes(Produto $produto, array $linhas): void
    {
        $existentes = $produto->variacoes()->get();
        $mantidas = [];

        foreach ($linhas as $linha) {
            $variacao = $existentes->firstWhere('id', $linha['id'])
                ?? $existentes->first(fn (Variacao $v) => mb_strtolower((string) $v->valor1) === mb_strtolower((string) $linha['valor1'])
                    && mb_strtolower((string) $v->valor2) === mb_strtolower((string) $linha['valor2']))
                ?? new Variacao(['produto_id' => $produto->id]);

            $variacao->fill([
                'valor1' => $linha['valor1'],
                'valor2' => $linha['valor2'],
                'ean' => $linha['ean'],
                'ativa' => true,
            ])->save();

            $mantidas[] = $variacao->id;
        }

        $produto->variacoes()->whereNotIn('id', $mantidas)->update(['ativa' => false]);
    }

    /**
     * @return array<string, mixed>
     */
    private function dadosDoFormulario(Request $request, ?Produto $produto): array
    {
        $loja = $request->user()->loja;

        return [
            'produto' => $produto ? [
                'id' => $produto->id,
                'codigo' => $produto->codigoFormatado(),
                'nome' => $produto->nome,
                'categoriaId' => $produto->categoria_id,
                'fornecedorId' => $produto->fornecedor_id,
                'descricao' => $produto->descricao,
                'ncm' => $produto->ncm,
                'precoCusto' => (string) $produto->preco_custo,
                'precoVenda' => (string) $produto->preco_venda,
                'exibirNoSite' => $produto->exibir_no_site,
                'destaque' => $produto->destaque,
                'pesoGramas' => $produto->peso_gramas,
                'fotos' => $produto->fotos()->get()->map->paraTela(),
                'cores' => $produto->variacoes()->reorder()->where('ativa', true)->whereNotNull('valor2')->distinct()->orderBy('valor2')->pluck('valor2'),
                'urlSite' => $loja->site_ativo ? $loja->urlSite().'/p/'.$produto->slug : null,
                'estoqueMinimo' => $produto->estoque_minimo,
                'ativo' => $produto->ativo,
                'variacoes' => $produto->variacoes()->where('ativa', true)->get()->map(fn (Variacao $v) => [
                    'id' => $v->id,
                    'valor1' => $v->valor1,
                    'valor2' => $v->valor2,
                    'ean' => $v->ean,
                    'codigoInterno' => $v->codigo_barras,
                ]),
            ] : null,
            'categorias' => Categoria::query()
                ->where(fn (Builder $q) => $q->where('ativa', true)->when($produto, fn ($w) => $w->orWhere('id', $produto->categoria_id)))
                ->orderBy('nome')
                ->get()
                ->map(fn (Categoria $c) => CategoriaController::paraTela($c)),
            'fornecedores' => Fornecedor::query()
                ->where(fn (Builder $q) => $q->where('ativo', true)->when($produto?->fornecedor_id, fn ($w, $id) => $w->orWhere('id', $id)))
                ->orderBy('razao_social')
                ->get(['id', 'razao_social', 'nome_fantasia'])
                ->map(fn (Fornecedor $f) => ['id' => $f->id, 'nome' => $f->nome_fantasia ?: $f->razao_social]),
            'margemPadrao' => (float) $loja->margem_padrao,
            'estoqueMinimoPadrao' => $loja->estoque_minimo_padrao,
        ];
    }
}
