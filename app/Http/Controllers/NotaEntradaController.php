<?php

namespace App\Http\Controllers;

use App\Fiscal\ChaveAcesso;
use App\Fiscal\DescricaoItem;
use App\Fiscal\ImportarNota;
use App\Fiscal\NfeInvalida;
use App\Fiscal\NotaJaImportada;
use App\Fiscal\Sefaz\FabricaSefaz;
use App\Models\Categoria;
use App\Models\ConsultaSefaz;
use App\Models\Fornecedor;
use App\Models\NotaEntrada;
use App\Models\NotaEntradaItem;
use App\Models\NotaItemDestino;
use App\Models\Produto;
use App\Support\Documento;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RF12, RF13, RF19: notas de fornecedor importadas pelo XML.
 * A conferência e a entrada no estoque vêm na sprint 4 (RF14–RF18).
 */
class NotaEntradaController extends Controller
{
    public function index(Request $request, FabricaSefaz $fabrica): Response
    {
        $situacao = in_array($request->query('situacao'), ['pendente', 'confirmada', 'descartada'], true) ? $request->query('situacao') : null;

        $notas = NotaEntrada::query()
            ->with('fornecedor:id,razao_social,nome_fantasia')
            ->withCount('itens')
            ->withCount(['itens as identificados_count' => fn ($q) => $q->whereHas('destinos')])
            ->when($situacao, fn ($q, $s) => $q->where('situacao', $s))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (NotaEntrada $n) => [
                'id' => $n->id,
                'numero' => $n->numero,
                'serie' => $n->serie,
                'emitidaEm' => $n->emitida_em?->format('d/m/Y'),
                'importadaEm' => $n->created_at->format('d/m/Y H:i'),
                'fornecedor' => $n->fornecedor?->nome_fantasia ?: $n->emitente_nome,
                'cnpj' => $n->emitenteCnpjFormatado(),
                'valorTotal' => (float) $n->valor_total,
                'itens' => $n->itens_count,
                'identificados' => $n->identificados_count,
                'situacao' => $n->situacao,
            ]);

        $loja = $request->user()->loja;
        $certificado = $loja->certificado;

        return Inertia::render('notas/index', [
            'notas' => $notas,
            'filtros' => ['situacao' => $situacao],
            // Notas lidas pelo DANFE que ainda estão na SEFAZ (ou deram erro).
            'consultas' => ConsultaSefaz::query()
                ->whereIn('situacao', ['aguardando', 'erro'])
                ->orderByDesc('id')
                ->get()
                ->map(fn (ConsultaSefaz $c) => [
                    'id' => $c->id,
                    'chave' => trim(chunk_split($c->chave, 4, ' ')),
                    'emitente' => Documento::formatarCnpj(ChaveAcesso::partes($c->chave)['cnpj']),
                    'numero' => ltrim(ChaveAcesso::partes($c->chave)['numero'], '0'),
                    'situacao' => $c->situacao,
                    'mensagem' => $c->mensagem,
                    'tentativas' => $c->tentativas,
                    'proximaTentativa' => $c->proxima_tentativa_em?->format('d/m H:i'),
                    'podeTentar' => $c->podeTentarAgora(),
                    'lidaEm' => $c->created_at->format('d/m/Y H:i'),
                ]),
            'sefaz' => [
                'simulada' => $fabrica->simulada(),
                'pronta' => $fabrica->simulada() || ($certificado && ! $certificado->vencido() && $loja->cnpj),
                'certificado' => $certificado?->paraTela(),
            ],
        ]);
    }

    public function store(Request $request, ImportarNota $importar): RedirectResponse
    {
        $request->validate([
            'arquivo' => ['required', 'file', 'max:2048', 'extensions:xml'],
        ], [
            'arquivo.required' => 'Escolha o arquivo XML da nota.',
            'arquivo.extensions' => 'Envie o arquivo .xml da nota (não o PDF do DANFE).',
            'arquivo.max' => 'O arquivo passa de 2 MB; confira se é mesmo o XML da nota.',
        ]);

        try {
            $nota = $importar->executar(
                file_get_contents($request->file('arquivo')->getRealPath()),
                $request->user()->loja,
                $request->user()->id,
            );
        } catch (NotaJaImportada $e) {
            return back()->withErrors(['arquivo' => $e->getMessage()])->with('notaExistente', $e->nota->id);
        } catch (NfeInvalida $e) {
            return back()->withErrors(['arquivo' => $e->getMessage()]);
        }

        $identificados = $nota->itens()->whereHas('destinos')->count();

        return to_route('notas.show', $nota)->with('sucesso', "Nota nº {$nota->numero} importada: {$identificados} de {$nota->itens()->count()} itens já reconhecidos.");
    }

    /**
     * Detalhe da nota. Enquanto pendente, é a tela de conferência (RF15–RF18).
     */
    public function show(Request $request, NotaEntrada $nota): Response
    {
        // Fornecedor cadastrado depois da importação: liga agora.
        if ($nota->fornecedor_id === null && ($f = Fornecedor::query()->where('cnpj', $nota->emitente_cnpj)->first())) {
            $nota->update(['fornecedor_id' => $f->id]);
        }

        $loja = $request->user()->loja;
        $nota->load(['fornecedor', 'usuario:id,name', 'conferente:id,name', 'itens.destinos.variacao.produto']);

        $produtos = $nota->itens->flatMap->destinos->map->variacao->map->produto->unique('id')->sortBy('nome')->values();

        return Inertia::render('notas/show', [
            'nota' => [
                'id' => $nota->id,
                'numero' => $nota->numero,
                'serie' => $nota->serie,
                'chave' => $nota->chaveFormatada(),
                'emitidaEm' => $nota->emitida_em?->format('d/m/Y H:i'),
                'importadaEm' => $nota->created_at->format('d/m/Y H:i'),
                'importadaPor' => $nota->usuario->name,
                'conferidaEm' => $nota->conferida_em?->format('d/m/Y H:i'),
                'conferidaPor' => $nota->conferente?->name,
                'emitenteNome' => $nota->emitente_nome,
                'emitenteCnpj' => $nota->emitenteCnpjFormatado(),
                'fornecedorCadastrado' => $nota->fornecedor !== null,
                'cadastrarFornecedorUrl' => $nota->fornecedor ? null : route('fornecedores.create', [
                    'cnpj' => Documento::formatarCnpj($nota->emitente_cnpj),
                    'razao_social' => $nota->emitente_nome,
                    'nota' => $nota->id,
                ]),
                'valorTotal' => (float) $nota->valor_total,
                'situacao' => $nota->situacao,
                'entradaId' => $nota->entrada_id,
                'itens' => $nota->itens->map(fn (NotaEntradaItem $i) => [
                    'id' => $i->id,
                    'numero' => $i->numero_item,
                    'codigoFornecedor' => $i->codigo_fornecedor,
                    'ean' => $i->ean,
                    'descricao' => $i->descricao,
                    'ncm' => $i->ncm,
                    'unidade' => $i->unidade,
                    'quantidade' => (float) $i->quantidade,
                    'valorUnitario' => (float) $i->valor_unitario,
                    'valorTotal' => (float) $i->valor_total,
                    'lote' => $i->lote,
                    'validade' => $i->validade?->format('d/m/Y'),
                    'ignorado' => $i->ignorado,
                    'sugestao' => DescricaoItem::sugerir($i->descricao),
                    'destinos' => $i->destinos->map(fn (NotaItemDestino $d) => [
                        'id' => $d->id,
                        'variacaoId' => $d->variacao_id,
                        'produtoId' => $d->variacao->produto_id,
                        'produto' => $d->variacao->produto->nome,
                        'codigo' => $d->variacao->produto->codigoFormatado(),
                        'variacao' => $d->variacao->descricao(),
                        'quantidade' => $d->quantidade,
                        // Códigos que o leitor pode ler na etiqueta da peça.
                        'codigos' => array_values(array_filter([$d->variacao->ean, $d->variacao->codigo_barras])),
                    ])->values(),
                ]),
                'produtos' => $produtos->map(fn (Produto $p) => [
                    'id' => $p->id,
                    'codigo' => $p->codigoFormatado(),
                    'nome' => $p->nome,
                    'precoVenda' => (float) $p->preco_venda,
                    'precoCusto' => (float) $p->preco_custo,
                ]),
            ],
            'categorias' => $nota->pendente()
                ? Categoria::query()->where('ativa', true)->orderBy('nome')->get()->map(fn (Categoria $c) => CategoriaController::paraTela($c))
                : [],
            'margemPadrao' => (float) $loja->margem_padrao,
        ]);
    }
}
