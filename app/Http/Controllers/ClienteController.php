<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Venda;
use App\Rules\Cpf;
use App\Support\Documento;
use Illuminate\Database\Eloquent\Builder;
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

        $clientes = Cliente::query()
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
                    'vendedor' => $v->vendedor->name,
                    'cancelada' => $v->cancelada(),
                ]),
            ],
        ]);
    }

    public function update(Request $request, Cliente $cliente): RedirectResponse
    {
        $cliente->update($this->validar($request, $cliente));

        return to_route('clientes.index')->with('sucesso', 'Cliente atualizado.');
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
        ];
    }
}
