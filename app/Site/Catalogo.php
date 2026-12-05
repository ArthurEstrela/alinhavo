<?php

namespace App\Site;

use App\Models\Categoria;
use App\Models\Loja;
use App\Models\Produto;
use App\Models\Variacao;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * O que o site mostra (RF54, RF57): produtos marcados para o site, ativos e, salvo
 * configuração, com alguma peça disponível. Disponível = estoque − estoque de segurança.
 */
class Catalogo
{
    public function __construct(private Loja $loja) {}

    public function seguranca(): int
    {
        return (int) $this->loja->estoque_seguranca;
    }

    public function disponivel(Variacao $v): int
    {
        return max(0, (int) $v->quantidade - $this->seguranca());
    }

    public function produtos(): Builder
    {
        $seguranca = $this->seguranca();

        return Produto::query()
            ->where('ativo', true)
            ->where('exibir_no_site', true)
            ->when(! Tema::config($this->loja)['mostrar_esgotados'], fn (Builder $q) => $q->whereHas(
                'variacoes',
                fn (Builder $v) => $v->where('ativa', true)->where('quantidade', '>', $seguranca),
            ))
            ->with(['fotos', 'variacoes' => fn ($v) => $v->where('ativa', true), 'categoria']);
    }

    /**
     * @param  array{tamanho?: array<int, string>, cor?: array<int, string>, min?: ?float, max?: ?float, ordem?: ?string}  $filtros
     */
    public function filtrar(Builder $q, array $filtros): Builder
    {
        $seguranca = $this->seguranca();

        foreach (['tamanho' => 'valor1', 'cor' => 'valor2'] as $filtro => $coluna) {
            if (! empty($filtros[$filtro])) {
                $q->whereHas('variacoes', fn (Builder $v) => $v->where('ativa', true)
                    ->where('quantidade', '>', $seguranca)
                    ->whereIn($coluna, $filtros[$filtro]));
            }
        }

        if (isset($filtros['min'])) {
            $q->where('preco_venda', '>=', $filtros['min']);
        }
        if (isset($filtros['max'])) {
            $q->where('preco_venda', '<=', $filtros['max']);
        }

        return match ($filtros['ordem'] ?? null) {
            'menor-preco' => $q->orderBy('preco_venda')->orderByDesc('id'),
            'maior-preco' => $q->orderByDesc('preco_venda')->orderByDesc('id'),
            default => $q->orderByDesc('destaque')->orderByDesc('id'),
        };
    }

    /**
     * Menu do site: "Feminino › Calças" vira o grupo Feminino com a subcategoria Calças.
     *
     * @return Collection<int, array{nome: string, slug: string, filhas: array<int, array{nome: string, slug: string}>}>
     */
    public function menu(): Collection
    {
        $comProdutos = $this->produtos()->reorder()->select('categoria_id')->distinct()->pluck('categoria_id');

        return Categoria::where('ativa', true)->whereIn('id', $comProdutos)->orderBy('nome')->get()
            ->groupBy(fn (Categoria $c) => trim(Str::before($c->nome, '›')))
            ->map(function (Collection $categorias, string $grupo) {
                $filhas = $categorias->filter(fn (Categoria $c) => str_contains($c->nome, '›'))
                    ->map(fn (Categoria $c) => ['nome' => trim(Str::after($c->nome, '›')), 'slug' => $c->slug])->values()->all();
                $propria = $categorias->first(fn (Categoria $c) => ! str_contains($c->nome, '›'));

                return ['nome' => $grupo, 'slug' => $propria?->slug ?? Str::slug($grupo), 'filhas' => $filhas];
            })->values();
    }

    /**
     * Categoria pelo endereço: uma categoria ou um grupo inteiro ("feminino" = todas as "Feminino › ...").
     *
     * @return array{titulo: string, ids: array<int, int>}|null
     */
    public function categoriaPeloSlug(string $slug): ?array
    {
        $ativas = Categoria::where('ativa', true)->get(['id', 'nome', 'slug']);

        if ($categoria = $ativas->firstWhere('slug', $slug)) {
            $grupo = str_contains($categoria->nome, '›') ? null : $categoria->nome;
            $ids = $ativas->filter(fn ($c) => $c->id === $categoria->id || ($grupo && trim(Str::before($c->nome, '›')) === $grupo))->pluck('id');

            return ['titulo' => trim(Str::afterLast($categoria->nome, '›')), 'ids' => $ids->all()];
        }

        $grupo = $ativas->filter(fn ($c) => str_contains($c->nome, '›') && Str::slug(trim(Str::before($c->nome, '›'))) === $slug);

        return $grupo->isEmpty() ? null : ['titulo' => trim(Str::before($grupo->first()->nome, '›')), 'ids' => $grupo->pluck('id')->all()];
    }

    /**
     * Cartão do produto nas listas.
     *
     * @return array<string, mixed>
     */
    public function cartao(Produto $p): array
    {
        $fotos = $p->fotos;
        $disponivel = $p->variacoes->sum(fn (Variacao $v) => $this->disponivel($v));
        $cores = $p->variacoes->pluck('valor2')->filter()->unique()->values();

        return [
            'nome' => $p->nome,
            'slug' => $p->slug,
            'preco' => (float) $p->preco_venda,
            'foto' => $fotos->first()?->url(800),
            'fotoMiniatura' => $fotos->first()?->url(400),
            'segundaFoto' => $fotos->get(1)?->url(800),
            'esgotado' => $disponivel === 0,
            'cores' => $cores->count(),
        ];
    }

    /**
     * Opções de filtro presentes num conjunto de produtos.
     *
     * @return array{tamanhos: array<int, string>, cores: array<int, string>}
     */
    public function opcoesDeFiltro(Builder $q): array
    {
        $ids = (clone $q)->reorder()->pluck('produtos.id');
        $variacoes = Variacao::whereIn('produto_id', $ids)->where('ativa', true)
            ->where('quantidade', '>', $this->seguranca())->get(['valor1', 'valor2']);

        return [
            'tamanhos' => self::ordenarTamanhos($variacoes->pluck('valor1')->filter()->unique()->values()->all()),
            'cores' => $variacoes->pluck('valor2')->filter()->unique()->sort()->values()->all(),
        ];
    }

    /**
     * PP, P, M, G, GG, XG e numeração em ordem natural.
     *
     * @param  array<int, string>  $tamanhos
     * @return array<int, string>
     */
    public static function ordenarTamanhos(array $tamanhos): array
    {
        $ordem = ['RN' => 0, 'PP' => 1, 'P' => 2, 'M' => 3, 'G' => 4, 'GG' => 5, 'XG' => 6, 'XGG' => 7, 'EG' => 8, 'EGG' => 9, 'U' => 10, 'ÚNICO' => 10];
        usort($tamanhos, function ($a, $b) use ($ordem) {
            $ka = mb_strtoupper($a);
            $kb = mb_strtoupper($b);
            if (is_numeric($a) && is_numeric($b)) {
                return (float) $a <=> (float) $b;
            }
            if (isset($ordem[$ka], $ordem[$kb])) {
                return $ordem[$ka] <=> $ordem[$kb];
            }
            if (is_numeric($a) !== is_numeric($b)) {
                return is_numeric($a) ? 1 : -1;
            }

            return strnatcasecmp($a, $b);
        });

        return array_values($tamanhos);
    }
}
