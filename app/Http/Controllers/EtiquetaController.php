<?php

namespace App\Http\Controllers;

use App\Models\Produto;
use App\Models\Variacao;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Etiquetas com código de barras para as peças.
 * Recebe ?produtos=1,2,3 e traz as variações ativas de cada um.
 */
class EtiquetaController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $ids = collect(explode(',', (string) $request->query('produtos')))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->take(100);

        $produtos = Produto::query()
            ->whereIn('id', $ids)
            ->with(['variacoes' => fn ($q) => $q->where('ativa', true)])
            ->orderBy('nome')
            ->get();

        return Inertia::render('produtos/etiquetas', [
            'itens' => $produtos->flatMap(fn (Produto $p) => $p->variacoes->map(fn (Variacao $v) => [
                'variacaoId' => $v->id,
                'produto' => $p->nome,
                'codigoProduto' => $p->codigoFormatado(),
                'variacao' => $v->descricao(),
                'preco' => (float) $p->preco_venda,
                'codigoBarras' => $v->codigoEtiqueta(),
            ]))->values(),
            'loja' => $request->user()->loja->nome,
        ]);
    }
}
