<?php

namespace App\Http\Controllers;

use App\Caixa\ControleCaixa;
use App\Enums\FormaPagamento;
use App\Fiscal\Ibpt\TributosAproximados;
use App\Fiscal\Nfce\EmitirNfce;
use App\Models\Cliente;
use App\Models\Produto;
use App\Models\Variacao;
use App\Models\Venda;
use App\Models\VendaItem;
use App\Models\VendaPagamento;
use App\Support\CodigoBarras;
use App\Support\Documento;
use App\Vendas\CancelarVenda;
use App\Vendas\Centavos;
use App\Vendas\RegistrarVenda;
use App\Vendas\VendaInvalida;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Caixa (PDV) e vendas do balcão (RF41–RF52).
 */
class VendaController extends Controller
{
    /** Tela de nova venda. */
    public function create(Request $request, ControleCaixa $controle): Response
    {
        $usuario = $request->user();
        $loja = $usuario->loja;

        return Inertia::render('vendas/caixa', [
            'formas' => FormaPagamento::opcoes(),
            'vendedores' => $loja->usuarios()->where('ativo', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($u) => ['id' => $u->id, 'nome' => $u->name]),
            'descontoMaximo' => $usuario->eAdministrador() ? 100 : (float) $loja->desconto_maximo_vendedor,
            'parcelasMaximas' => $loja->parcelas_maximas,
            'caixa' => $loja->controle_caixa ? $this->caixaAberto($controle) : false,
        ]);
    }

    /** @return array<string, mixed>|null */
    private function caixaAberto(ControleCaixa $controle): ?array
    {
        $caixa = $controle->aberto()?->load('abertoPor:id,name');

        return $caixa ? [
            'id' => $caixa->id,
            'numero' => $caixa->numeroFormatado(),
            'abertoPor' => $caixa->abertoPor->name,
            'abertura' => $caixa->aberto_em->format($caixa->aberto_em->isToday() ? 'H:i' : 'd/m H:i'),
            'deOutroDia' => ! $caixa->aberto_em->isToday(),
        ] : null;
    }

    /**
     * RF42: leitor (código de barras exato) ou busca por nome/código.
     * Devolve variações com preço e estoque para a tela conferir (RF43).
     */
    public function buscar(Request $request): JsonResponse
    {
        $termo = trim((string) $request->query('termo'));
        if ($termo === '') {
            return response()->json(['exato' => null, 'lista' => []]);
        }

        $codigo = CodigoBarras::limpar($termo);
        if (strlen($codigo) >= 8 && ctype_digit($codigo)) {
            $variacao = Variacao::query()->with('produto')->where('ativa', true)
                ->where(fn (Builder $q) => $q->where('ean', $codigo)->orWhere('codigo_barras', $codigo))
                ->whereHas('produto', fn ($q) => $q->where('ativo', true))
                ->first();

            if ($variacao) {
                return response()->json(['exato' => $this->paraCaixa($variacao), 'lista' => []]);
            }
        }

        $lista = Produto::query()
            ->where('ativo', true)
            ->buscar($termo)
            ->with(['variacoes' => fn ($q) => $q->where('ativa', true)])
            ->orderBy('nome')
            ->limit(6)
            ->get()
            ->flatMap(fn (Produto $p) => $p->variacoes->map(fn (Variacao $v) => $this->paraCaixa($v->setRelation('produto', $p))))
            ->take(30)
            ->values();

        return response()->json(['exato' => null, 'lista' => $lista]);
    }

    /** RF41: cliente por nome ou CPF. */
    public function clientes(Request $request): JsonResponse
    {
        $termo = trim((string) $request->query('busca'));
        if (mb_strlen($termo) < 2) {
            return response()->json([]);
        }

        $cpf = preg_replace('/\D/', '', $termo);

        return response()->json(Cliente::query()->identificados()
            ->where(fn (Builder $q) => $q->whereLike('nome', "%{$termo}%")
                ->when(strlen($cpf) >= 3, fn (Builder $c) => $c->orWhereLike('cpf', "{$cpf}%")))
            ->orderBy('nome')
            ->limit(8)
            ->get()
            ->map(fn (Cliente $c) => ClienteController::paraTela($c)));
    }

    public function store(Request $request, RegistrarVenda $registrar, EmitirNfce $nfce): RedirectResponse
    {
        $dados = $request->validate([
            'itens' => ['required', 'array', 'min:1', 'max:200'],
            'itens.*.variacao_id' => ['required', 'integer'],
            'itens.*.quantidade' => ['required', 'integer', 'min:1', 'max:999'],
            'pagamentos' => ['array', 'max:6'],
            'pagamentos.*.forma' => ['required', 'string'],
            'pagamentos.*.valor' => ['required', 'numeric', 'min:0.01'],
            'pagamentos.*.recebido' => ['nullable', 'numeric', 'min:0'],
            'pagamentos.*.parcelas' => ['nullable', 'integer', 'min:1', 'max:24'],
            'pagamentos.*.vale' => ['nullable', 'string', 'max:20'],
            'desconto' => ['nullable', 'numeric', 'min:0'],
            'cliente_id' => ['nullable', 'integer'],
            'vendedor_id' => ['nullable', 'integer'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ], ['itens.required' => 'Passe pelo menos uma peça.']);

        try {
            $venda = $registrar->executar(
                $request->user(),
                $dados['itens'],
                $dados['pagamentos'] ?? [],
                Centavos::de($dados['desconto'] ?? 0),
                $dados['cliente_id'] ?? null,
                $dados['vendedor_id'] ?? null,
                $dados['observacao'] ?? null,
            );
        } catch (VendaInvalida $e) {
            return back()->withErrors(['venda' => $e->getMessage()]);
        }

        // RF75: a NFC-e sai depois que a venda está gravada. Problema fiscal nunca desfaz a venda.
        try {
            $nfce->emitir($venda);
        } catch (\Throwable $e) {
            report($e);
        }

        return to_route('vendas.show', ['venda' => $venda, 'concluida' => 1]);
    }

    public function index(Request $request): Response
    {
        $usuario = $request->user();
        $de = $this->data($request->query('de')) ?? today();
        $ate = $this->data($request->query('ate')) ?? $de->copy();
        if ($ate->lt($de)) {
            [$de, $ate] = [$ate, $de];
        }

        $consulta = Venda::query()
            ->whereBetween('created_at', [$de->copy()->startOfDay(), $ate->copy()->endOfDay()])
            ->when(! $usuario->eAdministrador(), fn (Builder $q) => $q->where('vendedor_id', $usuario->id));

        $concluidas = (clone $consulta)->where('situacao', 'concluida');

        return Inertia::render('vendas/index', [
            'vendas' => (clone $consulta)
                ->with(['cliente:id,nome', 'vendedor:id,name', 'pagamentos'])
                ->withSum('itens as pecas', 'quantidade')
                ->orderByDesc('id')
                ->paginate(30)
                ->withQueryString()
                ->through(fn (Venda $v) => [
                    'id' => $v->id,
                    'numero' => $v->numeroFormatado(),
                    'hora' => $v->created_at->format($de->isSameDay($ate) ? 'H:i' : 'd/m H:i'),
                    'cliente' => $v->cliente?->nome,
                    'vendedor' => $v->vendedor?->name ?? 'Site',
                    'pecas' => (int) $v->pecas,
                    'total' => (float) $v->total,
                    'formas' => $v->pagamentos->map(fn (VendaPagamento $p) => $p->forma->rotulo())->unique()->values(),
                    'cancelada' => $v->cancelada(),
                ]),
            'resumo' => [
                'quantidade' => (clone $concluidas)->count(),
                'total' => (float) (clone $concluidas)->sum('total'),
                'canceladas' => (clone $consulta)->where('situacao', 'cancelada')->count(),
            ],
            'filtros' => ['de' => $de->toDateString(), 'ate' => $ate->toDateString()],
            'somenteMinhas' => ! $usuario->eAdministrador(),
        ]);
    }

    public function show(Request $request, Venda $venda): Response
    {
        $this->autorizarVer($request, $venda);

        return Inertia::render('vendas/show', [
            'venda' => $this->detalhe($venda),
            'concluida' => $request->boolean('concluida'),
        ]);
    }

    /** RF52: comprovante para impressora térmica de 80 mm (ou tela). */
    public function comprovante(Request $request, Venda $venda): Response
    {
        $this->autorizarVer($request, $venda);
        $loja = $request->user()->loja;

        return Inertia::render('vendas/comprovante', [
            'venda' => $this->detalhe($venda),
            'loja' => [
                'nome' => $loja->nome,
                'razaoSocial' => $loja->razao_social,
                'cnpj' => $loja->cnpj ? Documento::formatarCnpj($loja->cnpj) : null,
                'ie' => $loja->inscricao_estadual,
                'endereco' => $loja->logradouro ? "{$loja->logradouro}, ".($loja->numero ?: 'S/N')." - {$loja->bairro} - {$loja->municipio}/{$loja->uf}" : null,
                'homologacao' => $loja->ambiente_sefaz === 2,
            ],
        ]);
    }

    public function cancelar(Request $request, Venda $venda, CancelarVenda $cancelar): RedirectResponse
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:200']], ['motivo.required' => 'Informe o motivo do cancelamento.']);

        try {
            $cancelar->executar($venda, $request->user(), $dados['motivo']);
        } catch (VendaInvalida $e) {
            return back()->withErrors(['venda' => $e->getMessage()]);
        }

        return back()->with('sucesso', "Venda {$venda->numeroFormatado()} cancelada. As peças voltaram para o estoque.");
    }

    private function autorizarVer(Request $request, Venda $venda): void
    {
        $usuario = $request->user();
        abort_unless($usuario->eAdministrador() || $venda->vendedor_id === $usuario->id || $venda->registrada_por === $usuario->id, 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function detalhe(Venda $venda): array
    {
        $venda->load(['cliente', 'vendedor:id,name', 'operador:id,name', 'canceladaPor:id,name', 'pagamentos.vale:id,codigo', 'itens.variacao.produto:id,codigo,nome,ncm', 'nota', 'trocas.vale:id,troca_id,codigo']);

        return [
            'id' => $venda->id,
            'numero' => $venda->numeroFormatado(),
            'quando' => $venda->created_at->format('d/m/Y H:i'),
            'cliente' => $venda->cliente ? ['id' => $venda->cliente->id, 'nome' => $venda->cliente->nome, 'cpf' => $venda->cliente->cpfFormatado()] : null,
            'vendedor' => $venda->vendedor?->name ?? 'Site',
            'operador' => $venda->operador?->name ?? 'Site',
            'subtotal' => (float) $venda->subtotal,
            'desconto' => (float) $venda->desconto,
            'total' => (float) $venda->total,
            'troco' => (float) $venda->troco,
            'observacao' => $venda->observacao,
            'cancelada' => $venda->cancelada(),
            'canal' => $venda->canal,
            'canceladaEm' => $venda->cancelada_em?->format('d/m/Y H:i'),
            'canceladaPor' => $venda->canceladaPor?->name,
            'motivoCancelamento' => $venda->motivo_cancelamento,
            'nfce' => $venda->nota?->paraTela(),
            // Comprovante sem NFC-e: a mesma conta (a NFC-e guarda o texto que foi na nota).
            'tributos' => $venda->nota === null && $venda->canal !== 'site'
                ? app(TributosAproximados::class)->daVenda($venda, $venda->loja()->firstOrFail())['texto'] ?? null
                : null,
            'itens' => $venda->itens->map(fn (VendaItem $i) => [
                'id' => $i->id,
                'codigoFiscal' => $i->variacao->produto->codigoFormatado().'-'.$i->variacao_id,
                'produtoId' => $i->variacao->produto_id,
                'codigo' => $i->variacao->produto->codigoFormatado(),
                'produto' => $i->variacao->produto->nome,
                'variacao' => $i->variacao->descricao(),
                'quantidade' => $i->quantidade,
                'preco' => (float) $i->preco_unitario,
                'total' => (float) $i->total,
            ]),
            'pagamentos' => $venda->pagamentos->map(fn (VendaPagamento $p) => [
                'forma' => $p->forma->rotulo().($p->vale ? ' '.$p->vale->codigo : ''),
                'valor' => (float) $p->valor,
                'recebido' => $p->recebido !== null ? (float) $p->recebido : null,
                'parcelas' => $p->parcelas,
            ]),
            'trocas' => $venda->trocas->map(fn ($t) => [
                'id' => $t->id,
                'numero' => $t->numeroFormatado(),
                'quando' => $t->created_at->format('d/m/Y H:i'),
                'valor' => (float) $t->valor,
                'destino' => $t->destino === 'vale' ? 'vale '.$t->vale?->codigo : 'dinheiro',
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paraCaixa(Variacao $v): array
    {
        return [
            'variacaoId' => $v->id,
            'produtoId' => $v->produto_id,
            'codigo' => $v->produto->codigoFormatado(),
            'produto' => $v->produto->nome,
            'variacao' => $v->descricao(),
            'preco' => (float) $v->produto->preco_venda,
            'estoque' => $v->quantidade,
        ];
    }

    private function data(mixed $valor): ?Carbon
    {
        if (! is_string($valor) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $valor)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
