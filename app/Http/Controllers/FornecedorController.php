<?php

namespace App\Http\Controllers;

use App\Models\Fornecedor;
use App\Models\NotaEntrada;
use App\Rules\Cnpj;
use App\Support\Documento;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RF04 (cadastro) e RF05 (editar, inativar, buscar por nome ou CNPJ).
 */
class FornecedorController extends Controller
{
    public function index(Request $request): Response
    {
        $busca = trim((string) $request->query('busca'));
        $cnpj = Documento::limparCnpj($busca);

        $fornecedores = Fornecedor::query()
            ->when($busca !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereLike('razao_social', "%{$busca}%")
                ->orWhereLike('nome_fantasia', "%{$busca}%")
                ->when(strlen($cnpj) >= 4, fn (Builder $c) => $c->orWhereLike('cnpj', "%{$cnpj}%"))))
            ->orderByDesc('ativo')
            ->orderBy('razao_social')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Fornecedor $f) => self::paraTela($f));

        return Inertia::render('fornecedores/index', [
            'fornecedores' => $fornecedores,
            'filtros' => ['busca' => $busca],
        ]);
    }

    public function create(Request $request): Response
    {
        // Vindo de uma nota importada: já chega com CNPJ e razão social preenchidos.
        return Inertia::render('fornecedores/form', [
            'fornecedor' => null,
            'sugestao' => [
                'cnpj' => (string) $request->query('cnpj', ''),
                'razaoSocial' => (string) $request->query('razao_social', ''),
                'nota' => $request->integer('nota') ?: null,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $fornecedor = Fornecedor::create($this->validar($request));

        if ($request->integer('nota')) {
            NotaEntrada::query()->whereKey($request->integer('nota'))->where('emitente_cnpj', $fornecedor->cnpj)
                ->update(['fornecedor_id' => $fornecedor->id]);

            return to_route('notas.show', $request->integer('nota'))->with('sucesso', 'Fornecedor cadastrado e ligado à nota.');
        }

        return to_route('fornecedores.index')->with('sucesso', 'Fornecedor cadastrado.');
    }

    public function edit(Fornecedor $fornecedor): Response
    {
        return Inertia::render('fornecedores/form', ['fornecedor' => self::paraTela($fornecedor)]);
    }

    public function update(Request $request, Fornecedor $fornecedor): RedirectResponse
    {
        $fornecedor->update($this->validar($request, $fornecedor));

        return to_route('fornecedores.index')->with('sucesso', 'Fornecedor atualizado.');
    }

    public function alternarSituacao(Fornecedor $fornecedor): RedirectResponse
    {
        $fornecedor->update(['ativo' => ! $fornecedor->ativo]);

        return back()->with('sucesso', $fornecedor->ativo ? 'Fornecedor reativado.' : 'Fornecedor inativado.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validar(Request $request, ?Fornecedor $fornecedor = null): array
    {
        $request->merge(['cnpj' => Documento::limparCnpj($request->input('cnpj'))]);

        return $request->validate([
            'cnpj' => [
                'required', new Cnpj,
                Rule::unique('fornecedores', 'cnpj')->where('loja_id', $request->user()->loja_id)->ignore($fornecedor?->id),
            ],
            'razao_social' => ['required', 'string', 'max:255'],
            'nome_fantasia' => ['nullable', 'string', 'max:255'],
            'telefone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
        ], [
            'cnpj.unique' => 'Já existe um fornecedor com este CNPJ.',
        ], [
            'razao_social' => 'razão social',
            'nome_fantasia' => 'nome fantasia',
            'email' => 'e-mail',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function paraTela(Fornecedor $f): array
    {
        return [
            'id' => $f->id,
            'cnpj' => $f->cnpjFormatado(),
            'razaoSocial' => $f->razao_social,
            'nomeFantasia' => $f->nome_fantasia,
            'telefone' => $f->telefone,
            'email' => $f->email,
            'ativo' => $f->ativo,
        ];
    }
}
