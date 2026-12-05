<?php

namespace App\Http\Controllers\Vitrine;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Loja;
use App\Models\Produto;
use App\Models\Variacao;
use App\Site\Catalogo;
use App\Site\Tema;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** O site da loja (RF54–RF57, RF67): páginas geradas no servidor, para o Google ler. */
class VitrineController extends Controller
{
    private function loja(Request $request): Loja
    {
        return $request->attributes->get('loja');
    }

    private function catalogo(Request $request): Catalogo
    {
        return new Catalogo($this->loja($request));
    }

    public function inicio(Request $request): View
    {
        $catalogo = $this->catalogo($request);
        $base = $catalogo->produtos();

        return view('vitrine.inicio', [
            'menu' => $catalogo->menu(),
            'banners' => Banner::where('ativo', true)->orderBy('ordem')->orderBy('id')->get(),
            'destaques' => (clone $base)->where('destaque', true)->latest('id')->limit(8)->get()->map(fn ($p) => $catalogo->cartao($p)),
            'novidades' => (clone $base)->latest('id')->limit(12)->get()->map(fn ($p) => $catalogo->cartao($p)),
        ]);
    }

    public function categoria(Request $request, string $slug): View
    {
        $catalogo = $this->catalogo($request);
        $categoria = $catalogo->categoriaPeloSlug($slug);
        abort_if($categoria === null, 404);

        return $this->lista($request, $catalogo, $categoria['titulo'], $catalogo->produtos()->whereIn('categoria_id', $categoria['ids']));
    }

    public function busca(Request $request): View
    {
        $catalogo = $this->catalogo($request);
        $termo = trim((string) $request->query('q'));
        $q = $catalogo->produtos();

        foreach (array_filter(explode(' ', mb_substr($termo, 0, 80))) as $palavra) {
            $q->whereLike('nome', '%'.$palavra.'%');
        }

        return $this->lista($request, $catalogo, $termo === '' ? 'Todos os produtos' : "Busca: {$termo}", $q, $termo);
    }

    private function lista(Request $request, Catalogo $catalogo, string $titulo, $q, ?string $termo = null): View
    {
        $filtros = [
            'tamanho' => array_filter((array) $request->query('tamanho', []), 'is_string'),
            'cor' => array_filter((array) $request->query('cor', []), 'is_string'),
            'min' => is_numeric($request->query('min')) ? (float) $request->query('min') : null,
            'max' => is_numeric($request->query('max')) ? (float) $request->query('max') : null,
            'ordem' => in_array($request->query('ordem'), ['menor-preco', 'maior-preco'], true) ? $request->query('ordem') : null,
        ];

        $opcoes = $catalogo->opcoesDeFiltro($q);
        $produtos = $catalogo->filtrar($q, $filtros)->paginate(24)->withQueryString();

        return view('vitrine.lista', [
            'menu' => $catalogo->menu(),
            'titulo' => $titulo,
            'termo' => $termo,
            'produtos' => $produtos,
            'cartoes' => $produtos->getCollection()->map(fn ($p) => $catalogo->cartao($p)),
            'opcoes' => $opcoes,
            'filtros' => $filtros,
        ]);
    }

    public function produto(Request $request, string $slug): View
    {
        $catalogo = $this->catalogo($request);
        $produto = Produto::where('slug', $slug)->where('ativo', true)->where('exibir_no_site', true)
            ->with(['fotos', 'categoria', 'variacoes' => fn ($v) => $v->where('ativa', true)])->firstOrFail();

        $variacoes = $produto->variacoes->map(fn (Variacao $v) => [
            'id' => $v->id,
            'tamanho' => $v->valor1,
            'cor' => $v->valor2,
            'disponivel' => $catalogo->disponivel($v),
        ]);
        abort_if($variacoes->sum('disponivel') === 0 && ! Tema::config($this->loja($request))['mostrar_esgotados'], 404);

        $relacionados = $catalogo->produtos()->where('categoria_id', $produto->categoria_id)->whereKeyNot($produto->id)
            ->latest('id')->limit(4)->get()->map(fn ($p) => $catalogo->cartao($p));

        return view('vitrine.produto', [
            'menu' => $catalogo->menu(),
            'produto' => $produto,
            'variacoes' => $variacoes->values(),
            'tamanhos' => Catalogo::ordenarTamanhos($variacoes->pluck('tamanho')->filter()->unique()->values()->all()),
            'cores' => $variacoes->pluck('cor')->filter()->unique()->values()->all(),
            'rotuloTamanho' => $produto->categoria?->atributo1 ?: 'Tamanho',
            'rotuloCor' => $produto->categoria?->atributo2 ?: 'Cor',
            'fotos' => $produto->fotos->map->paraTela()->values(),
            'relacionados' => $relacionados,
            'descricaoCurta' => Str::limit(trim(strip_tags((string) $produto->descricao)) ?: $produto->nome, 155),
        ]);
    }

    public function pagina(Request $request, string $pagina): View
    {
        $config = Tema::config($this->loja($request));
        $campo = ['sobre' => 'sobre', 'trocas' => 'trocas'][$pagina] ?? abort(404);
        abort_if(blank($config[$campo]), 404);

        return view('vitrine.pagina', [
            'menu' => $this->catalogo($request)->menu(),
            'titulo' => $pagina === 'sobre' ? 'Sobre a loja' : 'Trocas e devoluções',
            'texto' => $config[$campo],
        ]);
    }
}
