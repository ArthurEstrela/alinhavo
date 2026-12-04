<?php

namespace App\Http\Controllers;

use App\Models\Categoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Categorias definem a grade de variações dos produtos.
 */
class CategoriaController extends Controller
{
    public function index(): Response
    {
        $categorias = Categoria::query()
            ->withCount('produtos')
            ->orderByDesc('ativa')
            ->orderBy('nome')
            ->get();

        return Inertia::render('categorias/index', [
            'categorias' => $categorias->map(fn (Categoria $c) => self::paraTela($c) + ['produtos' => $c->produtos_count]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('categorias/form', ['categoria' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        Categoria::create($this->validar($request));

        return to_route('categorias.index')->with('sucesso', 'Categoria cadastrada.');
    }

    public function edit(Categoria $categoria): Response
    {
        return Inertia::render('categorias/form', ['categoria' => self::paraTela($categoria)]);
    }

    public function update(Request $request, Categoria $categoria): RedirectResponse
    {
        $categoria->update($this->validar($request, $categoria));

        return to_route('categorias.index')->with('sucesso', 'Categoria atualizada.');
    }

    public function alternarSituacao(Categoria $categoria): RedirectResponse
    {
        $categoria->update(['ativa' => ! $categoria->ativa]);

        return back()->with('sucesso', $categoria->ativa ? 'Categoria reativada.' : 'Categoria inativada.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validar(Request $request, ?Categoria $categoria = null): array
    {
        $grade = collect($request->input('grade', []))
            ->map(fn ($v) => trim((string) $v))
            ->filter()
            ->unique(fn ($v) => mb_strtolower($v))
            ->values()
            ->all();

        $request->merge([
            'grade' => $grade,
            'atributo1' => filled($request->input('atributo1')) ? trim($request->input('atributo1')) : null,
            'atributo2' => filled($request->input('atributo2')) ? trim($request->input('atributo2')) : null,
        ]);

        return $request->validate([
            'nome' => [
                'required', 'string', 'max:80',
                Rule::unique('categorias', 'nome')->where('loja_id', $request->user()->loja_id)->ignore($categoria?->id),
            ],
            'atributo1' => ['nullable', 'string', 'max:30'],
            'atributo2' => ['nullable', 'string', 'max:30', 'different:atributo1'],
            'grade' => ['array', 'max:30'],
            'grade.*' => ['string', 'max:20'],
            'usa_validade' => ['boolean'],
        ], [], [
            'atributo1' => 'primeiro atributo',
            'atributo2' => 'segundo atributo',
            'grade' => 'grade',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function paraTela(Categoria $c): array
    {
        return [
            'id' => $c->id,
            'nome' => $c->nome,
            'atributo1' => $c->atributo1,
            'atributo2' => $c->atributo2,
            'grade' => $c->grade ?? [],
            'usaValidade' => $c->usa_validade,
            'ativa' => $c->ativa,
        ];
    }
}
