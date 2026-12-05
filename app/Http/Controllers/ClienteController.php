<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Venda;
use App\Rules\Cpf;
use App\Support\Documento;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RF31 (cadastro), RF32 (CPF único), RF33 (busca por nome ou CPF), RF34 (edição).
 * Administrador e vendedor têm acesso.
 */
class ClienteController extends Controller
{
    public function index(Request $request): Response
    {
        $busca = trim((string) $request->query('busca'));
        $cpf = Documento::limparCpf($busca);

        $clientes = Cliente::query()->identificados()
            ->when($busca !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereLike('nome', "%{$busca}%")
                ->when(strlen($cpf) >= 3, fn (Builder $c) => $c->orWhereLike('cpf', "{$cpf}%"))))
            ->orderBy('nome')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Cliente $c) => self::paraTela($c));

        return Inertia::render('clientes/index', [
            'clientes' => $clientes,
            'filtros' => ['busca' => $busca],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('clientes/form', ['cliente' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $cliente = Cliente::create($this->validar($request));

        // RF41: cadastro rápido pelo caixa volta para a venda com o cliente escolhido.
        if ($request->boolean('caixa')) {
            return back()->with('clienteCriado', self::paraTela($cliente));
        }

        return to_route('clientes.index')->with('sucesso', 'Cliente cadastrado.');
    }

    public function edit(Cliente $cliente): Response
    {
        // RF35: histórico de compras (loja e, na fase 2, site).
        $compras = $cliente->vendas()->with('vendedor:id,name')->withSum('itens as pecas', 'quantidade')->orderByDesc('id')->limit(30)->get();
        $concluidas = $cliente->vendas()->where('situacao', 'concluida');

        return Inertia::render('clientes/form', [
            'cliente' => self::paraTela($cliente),
            'historico' => [
                'total' => (float) (clone $concluidas)->sum('total'),
                'compras' => (clone $concluidas)->count(),
                'ultima' => (clone $concluidas)->max('created_at') ? Carbon::parse((clone $concluidas)->max('created_at'))->format('d/m/Y') : null,
                'lista' => $compras->map(fn (Venda $v) => [
                    'id' => $v->id,
                    'numero' => $v->numeroFormatado(),
                    'quando' => $v->created_at->format('d/m/Y H:i'),
                    'canal' => $v->canal === 'site' ? 'Site' : 'Loja',
                    'pecas' => (int) $v->pecas,
                    'total' => (float) $v->total,
                    'vendedor' => $v->vendedor?->name ?? 'Site',
                    'cancelada' => $v->cancelada(),
                ]),
            ],
            'vales' => $cliente->vales()->orderByDesc('id')->limit(20)->get()->map(fn ($v) => $v->setRelation('cliente', null)->paraTela()),
        ]);
    }

    public function update(Request $request, Cliente $cliente): RedirectResponse
    {
        abort_if($cliente->anonimizado(), 410, 'Os dados deste cliente foram excluídos.');
        $cliente->update($this->validar($request, $cliente));

        return to_route('clientes.index')->with('sucesso', 'Cliente atualizado.');
    }

    /**
     * LGPD (art. 18): cópia de tudo o que a loja guarda sobre o cliente.
     */
    public function exportar(Cliente $cliente): JsonResponse
    {
        abort_if($cliente->anonimizado(), 410, 'Os dados deste cliente foram excluídos.');

        $compras = $cliente->vendas()->with(['itens.variacao.produto', 'pagamentos'])->orderBy('id')->get();

        $dados = [
            'gerado_em' => now()->toIso8601String(),
            'controlador' => $cliente->loja()->value('nome') ?? null,
            'cliente' => [
                'nome' => $cliente->nome,
                'cpf' => $cliente->cpfFormatado(),
                'telefone' => $cliente->telefone,
                'email' => $cliente->email,
                'cadastrado_em' => $cliente->created_at?->toIso8601String(),
            ],
            'compras' => $compras->map(fn (Venda $v) => [
                'numero' => $v->numeroFormatado(),
                'data' => $v->created_at->toIso8601String(),
                'situacao' => $v->situacao,
                'total' => (float) $v->total,
                'itens' => $v->itens->map(fn ($i) => [
                    'descricao' => $i->variacao->produto->nome.' '.$i->variacao->descricao(),
                    'quantidade' => $i->quantidade,
                    'preco' => (float) $i->preco_unitario,
                ]),
                'pagamentos' => $v->pagamentos->map(fn ($p) => ['forma' => $p->forma->rotulo(), 'valor' => (float) $p->valor]),
            ]),
        ];

        $arquivo = 'dados-cliente-'.$cliente->id.'.json';

        return response()->json($dados, 200, [
            'Content-Disposition' => "attachment; filename=\"{$arquivo}\"",
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * LGPD (art. 18): exclusão dos dados pessoais. As compras continuam (registro
     * fiscal da loja), mas sem nada que identifique a pessoa.
     */
    public function anonimizar(Request $request, Cliente $cliente): RedirectResponse
    {
        $request->validate(['confirmacao' => ['required', 'in:EXCLUIR']], ['confirmacao.in' => 'Digite EXCLUIR para confirmar.']);
        abort_if($cliente->anonimizado(), 410, 'Os dados deste cliente já foram excluídos.');

        $cliente->forceFill([
            'nome' => 'Cliente excluído',
            'cpf' => null,
            'telefone' => null,
            'email' => null,
            'anonimizado_em' => now(),
        ])->save();

        return to_route('clientes.index')->with('sucesso', 'Dados pessoais do cliente excluídos. As compras continuam nos relatórios, sem identificação.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validar(Request $request, ?Cliente $cliente = null): array
    {
        $request->merge(['cpf' => Documento::limparCpf($request->input('cpf'))]);

        $duplicado = Cliente::query()
            ->where('cpf', $request->input('cpf'))
            ->when($cliente, fn (Builder $q) => $q->whereKeyNot($cliente->id))
            ->first(['id', 'nome']);

        return $request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'cpf' => [
                'required', new Cpf,
                Rule::unique('clientes', 'cpf')->where('loja_id', $request->user()->loja_id)->ignore($cliente?->id),
            ],
            'telefone' => ['required', 'string', 'min:8', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
        ], [
            'cpf.unique' => $duplicado ? "CPF já cadastrado: {$duplicado->nome}." : 'CPF já cadastrado.',
        ], [
            'email' => 'e-mail',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function paraTela(Cliente $c): array
    {
        return [
            'id' => $c->id,
            'nome' => $c->nome,
            'cpf' => $c->cpfFormatado(),
            'telefone' => $c->telefone,
            'email' => $c->email,
            'desde' => $c->created_at?->format('d/m/Y'),
            'anonimizado' => $c->anonimizado(),
        ];
    }
}
