<?php

namespace App\Http\Controllers;

use App\Enums\FormaPagamento;
use App\Models\Entrada;
use App\Models\Loja;
use App\Models\Produto;
use App\Models\Variacao;
use App\Models\Venda;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Relatórios gerenciais (RF36–RF40, RF53). Só o administrador.
 */
class RelatorioController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $loja = $request->user()->loja;
        [$de, $ate] = $this->periodo($request);
        $inicio = $de->copy()->startOfDay();
        $fim = $ate->copy()->endOfDay();

        $vendas = fn () => Venda::query()->where('vendas.situacao', 'concluida')->whereBetween('vendas.created_at', [$inicio, $fim]);

        // Totais e lucro bruto (preço − custo guardado na hora da venda).
        $totais = $vendas()->selectRaw('COUNT(*) as quantidade, COALESCE(SUM(total), 0) as total, COALESCE(SUM(desconto), 0) as descontos')->first();
        $itens = $vendas()->join('venda_itens as i', 'i.venda_id', '=', 'vendas.id')
            ->selectRaw('COALESCE(SUM(i.quantidade), 0) as pecas, COALESCE(SUM(i.quantidade * i.custo_unitario), 0) as custo')
            ->first();
        $total = (float) $totais->total;
        $custo = (float) $itens->custo;

        return Inertia::render('relatorios/index', [
            'filtros' => ['de' => $de->toDateString(), 'ate' => $ate->toDateString()],
            'resumo' => [
                'vendas' => (int) $totais->quantidade,
                'total' => $total,
                'pecas' => (int) $itens->pecas,
                'descontos' => (float) $totais->descontos,
                'ticketMedio' => $totais->quantidade ? round($total / $totais->quantidade, 2) : 0,
                'lucroBruto' => round($total - $custo, 2),
                'margem' => $total > 0 ? round(($total - $custo) / $total * 100, 1) : null,
                'canceladas' => Venda::query()->where('situacao', 'cancelada')->whereBetween('created_at', [$inicio, $fim])->count(),
            ],
            'porDia' => $this->porDia($vendas(), $de, $ate),
            'porForma' => $vendas()->join('venda_pagamentos as p', 'p.venda_id', '=', 'vendas.id')
                ->groupBy('p.forma')
                ->selectRaw('p.forma, COUNT(DISTINCT vendas.id) as vendas, SUM(p.valor) as total')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($l) => ['forma' => FormaPagamento::from($l->forma)->rotulo(), 'vendas' => (int) $l->vendas, 'total' => (float) $l->total]),
            'porVendedor' => $vendas()->join('users as u', 'u.id', '=', 'vendas.vendedor_id')
                ->groupBy('u.id', 'u.name')
                ->selectRaw('u.name as nome, COUNT(*) as vendas, SUM(vendas.total) as total, SUM(vendas.desconto) as descontos')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($l) => ['nome' => $l->nome, 'vendas' => (int) $l->vendas, 'total' => (float) $l->total, 'descontos' => (float) $l->descontos]),
            'porCanal' => $vendas()->groupBy('canal')
                ->selectRaw('canal, COUNT(*) as vendas, SUM(total) as total')
                ->get()
                ->map(fn ($l) => ['canal' => $l->canal === 'site' ? 'Site' : 'Loja física', 'vendas' => (int) $l->vendas, 'total' => (float) $l->total]),
            'maisVendidos' => $vendas()->join('venda_itens as i', 'i.venda_id', '=', 'vendas.id')
                ->join('variacoes as v', 'v.id', '=', 'i.variacao_id')
                ->join('produtos as pr', 'pr.id', '=', 'v.produto_id')
                ->groupBy('pr.id', 'pr.codigo', 'pr.nome')
                ->selectRaw('pr.id, pr.codigo, pr.nome, SUM(i.quantidade) as pecas, SUM(i.total) as total')
                ->orderByDesc('pecas')
                ->orderByDesc('total')
                ->limit(15)
                ->get()
                ->map(fn ($l) => ['id' => (int) $l->id, 'codigo' => str_pad((string) $l->codigo, 5, '0', STR_PAD_LEFT), 'nome' => $l->nome, 'pecas' => (int) $l->pecas, 'total' => (float) $l->total]),
            'entradas' => $this->entradas($inicio, $fim),
            'estoque' => $this->estoque($loja),
        ]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function periodo(Request $request): array
    {
        $ler = function (mixed $v): ?Carbon {
            if (! is_string($v) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                return null;
            }
            try {
                return Carbon::createFromFormat('Y-m-d', $v)->startOfDay();
            } catch (\Throwable) {
                return null;
            }
        };

        $de = $ler($request->query('de')) ?? today()->startOfMonth();
        $ate = $ler($request->query('ate')) ?? today();
        if ($ate->lt($de)) {
            [$de, $ate] = [$ate, $de];
        }
        if ($de->diffInDays($ate) > 366) {
            $de = $ate->copy()->subDays(366);
        }

        return [$de, $ate];
    }

    /**
     * RF36: total por dia, com os dias sem venda zerados.
     *
     * @return array<int, array{data: string, total: float, vendas: int}>
     */
    private function porDia(Builder $vendas, Carbon $de, Carbon $ate): array
    {
        $linhas = $vendas->selectRaw('DATE(vendas.created_at) as dia, COUNT(*) as vendas, SUM(total) as total')
            ->groupByRaw('DATE(vendas.created_at)')
            ->get()
            ->keyBy(fn ($l) => substr((string) $l->dia, 0, 10));

        $dias = [];
        for ($d = $de->copy(); $d->lte($ate); $d->addDay()) {
            $l = $linhas[$d->toDateString()] ?? null;
            $dias[] = ['data' => $d->toDateString(), 'total' => (float) ($l->total ?? 0), 'vendas' => (int) ($l->vendas ?? 0)];
        }

        return $dias;
    }

    /**
     * RF39: entradas de mercadoria por fornecedor no período.
     *
     * @return array<int, array<string, mixed>>
     */
    private function entradas(Carbon $inicio, Carbon $fim): array
    {
        return Entrada::query()
            ->whereBetween('entradas.created_at', [$inicio, $fim])
            ->join('entrada_itens as i', 'i.entrada_id', '=', 'entradas.id')
            ->leftJoin('fornecedores as f', 'f.id', '=', 'entradas.fornecedor_id')
            ->groupBy('f.id', 'f.razao_social', 'f.nome_fantasia')
            ->selectRaw('f.id, f.razao_social, f.nome_fantasia, COUNT(DISTINCT entradas.id) as entradas, SUM(i.quantidade) as pecas, SUM(i.quantidade * COALESCE(i.custo_unitario, 0)) as custo')
            ->orderByDesc('pecas')
            ->get()
            ->map(fn ($l) => [
                'fornecedor' => $l->nome_fantasia ?: ($l->razao_social ?: 'Sem fornecedor'),
                'entradas' => (int) $l->entradas,
                'pecas' => (int) $l->pecas,
                'custo' => (float) $l->custo,
            ])
            ->all();
    }

    /**
     * RF38: o que está abaixo do mínimo ou zerado agora.
     *
     * @return array<string, mixed>
     */
    private function estoque(Loja $loja): array
    {
        $baixas = Variacao::query()
            ->join('produtos as p', 'p.id', '=', 'variacoes.produto_id')
            ->where('variacoes.ativa', true)
            ->where('p.ativo', true)
            ->whereRaw('variacoes.quantidade < COALESCE(p.estoque_minimo, ?)', [$loja->estoque_minimo_padrao])
            ->orderBy('variacoes.quantidade')
            ->orderBy('p.nome')
            ->select('variacoes.*', 'p.nome as produto_nome', DB::raw('COALESCE(p.estoque_minimo, '.(int) $loja->estoque_minimo_padrao.') as minimo'));

        return [
            'zeradas' => (clone $baixas)->where('variacoes.quantidade', 0)->count(),
            'baixas' => (clone $baixas)->count(),
            'produtosBaixos' => Produto::where('ativo', true)->comEstoqueBaixo($loja)->count(),
            'lista' => $baixas->limit(20)->get()->map(fn (Variacao $v) => [
                'produtoId' => $v->produto_id,
                'produto' => $v->getAttribute('produto_nome'),
                'variacao' => $v->descricao(),
                'quantidade' => $v->quantidade,
                'minimo' => (int) $v->getAttribute('minimo'),
            ]),
        ];
    }
}
