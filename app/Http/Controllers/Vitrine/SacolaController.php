<?php

namespace App\Http\Controllers\Vitrine;

use App\Http\Controllers\Controller;
use App\Models\Loja;
use App\Site\Catalogo;
use App\Site\Sacola;
use App\Site\SacolaInvalida;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** RF68: sacola do site. */
class SacolaController extends Controller
{
    private function sacola(Request $request): Sacola
    {
        return new Sacola($request->session(), $request->attributes->get('loja'));
    }

    public function show(Request $request): View
    {
        $sacola = $this->sacola($request);
        $avisos = $sacola->ajustar();
        /** @var Loja $loja */
        $loja = $request->attributes->get('loja');

        return view('vitrine.sacola', [
            'menu' => (new Catalogo($loja))->menu(),
            'linhas' => $sacola->linhas(),
            'subtotal' => $sacola->subtotal(),
            'avisos' => $avisos,
            'qtdSacola' => $sacola->quantidadeTotal(),
        ]);
    }

    public function adicionar(Request $request): RedirectResponse
    {
        $dados = $request->validate(['variacao_id' => ['required', 'integer'], 'quantidade' => ['nullable', 'integer', 'min:1', 'max:10']]);

        try {
            $this->sacola($request)->adicionar((int) $dados['variacao_id'], (int) ($dados['quantidade'] ?? 1));
        } catch (SacolaInvalida $e) {
            return back()->withErrors(['sacola' => $e->getMessage()]);
        }

        return to_route('vitrine.sacola')->with('adicionado', true);
    }

    public function alterar(Request $request, int $variacao): RedirectResponse
    {
        $dados = $request->validate(['quantidade' => ['required', 'integer', 'min:0', 'max:10']]);

        try {
            $this->sacola($request)->alterar($variacao, (int) $dados['quantidade']);
        } catch (SacolaInvalida $e) {
            $this->sacola($request)->remover($variacao);

            return back()->withErrors(['sacola' => $e->getMessage()]);
        }

        return to_route('vitrine.sacola');
    }

    public function remover(Request $request, int $variacao): RedirectResponse
    {
        $this->sacola($request)->remover($variacao);

        return to_route('vitrine.sacola');
    }
}
