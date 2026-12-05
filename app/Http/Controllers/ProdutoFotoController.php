<?php

namespace App\Http\Controllers;

use App\Models\Produto;
use App\Models\ProdutoFoto;
use App\Site\Imagens;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** RF55: fotos do produto para o site. */
class ProdutoFotoController extends Controller
{
    public const MAXIMO = 12;

    public function store(Request $request, Produto $produto): RedirectResponse
    {
        $request->validate([
            'fotos' => ['required', 'array', 'max:'.self::MAXIMO],
            'fotos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:min_width=400,min_height=400,max_width=8000,max_height=8000'],
            'cor' => ['nullable', 'string', 'max:255'],
        ], [
            'fotos.*.dimensions' => 'A foto precisa ter pelo menos 400 × 400 pixels.',
            'fotos.*.max' => 'Cada foto pode ter até 10 MB.',
            'fotos.*.mimes' => 'Use fotos JPG, PNG ou WebP.',
        ]);

        $existentes = $produto->fotos()->count();
        abort_if($existentes + count($request->file('fotos')) > self::MAXIMO, 422, 'No máximo '.self::MAXIMO.' fotos por produto.');

        $ordem = (int) $produto->fotos()->max('ordem');
        foreach ($request->file('fotos') as $arquivo) {
            $guardada = Imagens::guardar($arquivo, 'fotos/'.$produto->loja_id);
            $produto->fotos()->create([...$guardada, 'cor' => $request->input('cor') ?: null, 'ordem' => ++$ordem]);
        }

        return back()->with('sucesso', count($request->file('fotos')) === 1 ? 'Foto adicionada.' : 'Fotos adicionadas.');
    }

    public function update(Request $request, Produto $produto, ProdutoFoto $foto): RedirectResponse
    {
        abort_unless($foto->produto_id === $produto->id, 404);
        $cores = $produto->variacoes()->reorder()->whereNotNull('valor2')->distinct()->pluck('valor2')->all();
        $dados = $request->validate(['cor' => ['nullable', Rule::in($cores)]]);

        $foto->update(['cor' => $dados['cor'] ?? null]);

        return back();
    }

    public function ordenar(Request $request, Produto $produto): RedirectResponse
    {
        $ids = $request->validate(['ordem' => ['required', 'array'], 'ordem.*' => ['integer']])['ordem'];

        foreach (array_values($ids) as $posicao => $id) {
            $produto->fotos()->whereKey($id)->update(['ordem' => $posicao]);
        }

        return back();
    }

    public function destroy(Produto $produto, ProdutoFoto $foto): RedirectResponse
    {
        abort_unless($foto->produto_id === $produto->id, 404);
        Imagens::apagar($foto->caminho);
        $foto->delete();

        return back()->with('sucesso', 'Foto removida.');
    }
}
