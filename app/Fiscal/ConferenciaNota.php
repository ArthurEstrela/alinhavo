<?php

namespace App\Fiscal;

use App\Estoque\RegistrarEntrada;
use App\Models\Entrada;
use App\Models\Fornecedor;
use App\Models\NotaEntrada;
use App\Models\NotaEntradaItem;
use App\Models\Produto;
use App\Models\Variacao;
use App\Models\VinculoFornecedor;
use App\Support\CodigoBarras;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Conferência da nota do fornecedor antes de o estoque entrar (RF14–RF18).
 *
 * Cada item da nota vai para uma ou mais variações ("destinos"). O item pode ser
 * ligado a uma variação que já existe, virar um produto novo junto com outros
 * itens (tamanhos e cores do mesmo modelo) ou ficar de fora. Ao confirmar, o
 * estoque entra de uma vez e os vínculos ficam guardados para a próxima nota.
 */
class ConferenciaNota
{
    public function __construct(private RegistrarEntrada $registrar) {}

    /**
     * RF14: cadastra o fornecedor da nota se ele ainda não existir.
     */
    public function garantirFornecedor(NotaEntrada $nota): Fornecedor
    {
        $fornecedor = $nota->fornecedor_id ? Fornecedor::find($nota->fornecedor_id) : null;

        $fornecedor ??= Fornecedor::query()->firstOrCreate(
            ['cnpj' => $nota->emitente_cnpj],
            ['razao_social' => $nota->emitente_nome, 'ativo' => true],
        );

        if ($nota->fornecedor_id !== $fornecedor->id) {
            $nota->update(['fornecedor_id' => $fornecedor->id]);
        }

        return $fornecedor;
    }

    /**
     * RF16 e RF18: liga o item a variações existentes ou a novas variações de um
     * produto existente, com a quantidade de cada uma.
     *
     * @param  array<int, array{variacao_id?: int|null, produto_id?: int|null, valor1?: string|null, valor2?: string|null, quantidade: int}>  $destinos
     */
    public function definirDestinos(NotaEntradaItem $item, array $destinos): void
    {
        $this->exigirPendente($item->loadMissing('nota')->nota);

        if ($destinos === []) {
            throw new ConferenciaInvalida('Informe pelo menos um tamanho/cor para o item.');
        }

        DB::transaction(function () use ($item, $destinos) {
            $quantidades = [];

            foreach ($destinos as $d) {
                if (($d['quantidade'] ?? 0) < 1) {
                    throw new ConferenciaInvalida('A quantidade de cada tamanho/cor precisa ser pelo menos 1.');
                }

                $variacao = ! empty($d['variacao_id'])
                    ? Variacao::query()->where('ativa', true)->find($d['variacao_id'])
                    : $this->variacaoDoProduto(Produto::query()->find($d['produto_id'] ?? 0), $d['valor1'] ?? null, $d['valor2'] ?? null, $item->ean);

                if (! $variacao) {
                    throw new ConferenciaInvalida('Produto ou variação não encontrado.');
                }

                $quantidades[$variacao->id] = ($quantidades[$variacao->id] ?? 0) + (int) $d['quantidade'];
            }

            $this->substituirDestinos($item, $quantidades);
        });
    }

    /**
     * RF17: cadastra um produto novo a partir de um ou mais itens da nota
     * (normalmente os tamanhos e cores do mesmo modelo).
     *
     * @param  array{nome: string, categoria_id: int, preco_venda: float, ncm?: string|null, descricao?: string|null, itens: array<int, array{item_id: int, valor1: ?string, valor2: ?string}>}  $dados
     */
    public function criarProduto(NotaEntrada $nota, array $dados): Produto
    {
        $this->exigirPendente($nota);

        return DB::transaction(function () use ($nota, $dados) {
            $itens = $nota->itens()->whereIn('id', array_column($dados['itens'], 'item_id'))->get()->keyBy('id');

            if ($itens->count() !== count(array_unique(array_column($dados['itens'], 'item_id')))) {
                throw new ConferenciaInvalida('Algum item não pertence a esta nota.');
            }

            $primeiro = $itens->first();
            $produto = Produto::create([
                'nome' => $dados['nome'],
                'categoria_id' => $dados['categoria_id'],
                'fornecedor_id' => $this->garantirFornecedor($nota)->id,
                'descricao' => $dados['descricao'] ?? null,
                'ncm' => $dados['ncm'] ?? $primeiro->ncm,
                'preco_custo' => $primeiro->custoPorPeca(),
                'preco_venda' => $dados['preco_venda'],
            ]);

            foreach ($dados['itens'] as $linha) {
                $item = $itens[$linha['item_id']];
                $variacao = $this->variacaoDoProduto($produto, $linha['valor1'] ?? null, $linha['valor2'] ?? null, $item->ean);
                $this->substituirDestinos($item, [$variacao->id => max(1, (int) round((float) $item->quantidade))]);
                $item->update(['ignorado' => false]);
            }

            return $produto;
        });
    }

    /**
     * RF18: tira o item da entrada (ex.: brinde, peça que não veio) ou devolve.
     */
    public function ignorar(NotaEntradaItem $item, bool $ignorado): void
    {
        $this->exigirPendente($item->loadMissing('nota')->nota);
        $item->update(['ignorado' => $ignorado]);
    }

    /**
     * Confirma a conferência: soma o estoque, atualiza preços e guarda os vínculos.
     *
     * @param  array<int, int>  $quantidades  destino_id → quantidade conferida (0 tira o destino)
     * @param  array<int, float>  $precos  produto_id → preço de venda
     */
    public function confirmar(NotaEntrada $nota, array $quantidades, array $precos, bool $atualizarCusto, int $usuarioId): Entrada
    {
        return DB::transaction(function () use ($nota, $quantidades, $precos, $atualizarCusto, $usuarioId) {
            // Trava a nota: dois cliques em "Confirmar" não dão entrada duas vezes.
            $nota = NotaEntrada::query()->lockForUpdate()->findOrFail($nota->id);
            $this->exigirPendente($nota);

            $itens = $nota->itens()->with('destinos.variacao.produto')->get();

            foreach ($itens->flatMap->destinos as $destino) {
                if (array_key_exists($destino->id, $quantidades)) {
                    $q = (int) $quantidades[$destino->id];
                    $q > 0 ? $destino->update(['quantidade' => $q]) : $destino->delete();
                }
            }
            $itens = $nota->itens()->with('destinos.variacao.produto')->get();
            $validos = $itens->where('ignorado', false);

            foreach ($validos as $item) {
                if ($item->destinos->sum('quantidade') < 1) {
                    throw new ConferenciaInvalida("O item {$item->numero_item} ({$item->descricao}) ainda não foi ligado a um produto. Ligue, cadastre ou tire da entrada.");
                }
            }

            if ($validos->isEmpty()) {
                throw new ConferenciaInvalida('Nenhum item vai entrar no estoque. Para não usar a nota, descarte-a.');
            }

            /** @var Collection<int, Produto> $produtos */
            $produtos = $validos->flatMap->destinos->map->variacao->map->produto->unique('id')->keyBy('id');

            foreach ($produtos as $produto) {
                $preco = $precos[$produto->id] ?? (float) $produto->preco_venda;
                if (! ($preco > 0)) {
                    throw new ConferenciaInvalida("Informe o preço de venda de {$produto->nome}.");
                }
            }

            $fornecedor = $this->garantirFornecedor($nota);

            // Junta por variação: o mesmo tamanho/cor pode vir em mais de um item.
            $porVariacao = [];
            $custoPorProduto = [];
            foreach ($validos as $item) {
                $pecas = $item->destinos->sum('quantidade');
                $custo = $item->custoPorPeca($pecas);

                foreach ($item->destinos as $destino) {
                    $v = &$porVariacao[$destino->variacao_id];
                    $v ??= ['variacao_id' => $destino->variacao_id, 'quantidade' => 0, 'valor' => 0.0, 'lote' => $item->lote, 'validade' => $item->validade?->format('Y-m-d')];
                    $v['quantidade'] += $destino->quantidade;
                    $v['valor'] += $custo * $destino->quantidade;
                    unset($v);

                    $p = &$custoPorProduto[$destino->variacao->produto_id];
                    $p ??= ['pecas' => 0, 'valor' => 0.0];
                    $p['pecas'] += $destino->quantidade;
                    $p['valor'] += $custo * $destino->quantidade;
                    unset($p);
                }
            }

            $entrada = $this->registrar->executar(
                array_map(fn ($v) => [
                    'variacao_id' => $v['variacao_id'],
                    'quantidade' => $v['quantidade'],
                    'custo_unitario' => round($v['valor'] / $v['quantidade'], 2),
                    'lote' => $v['lote'],
                    'validade' => $v['validade'],
                ], array_values($porVariacao)),
                $fornecedor->id,
                "Nota nº {$nota->numero}",
                'nota',
                $usuarioId,
            );

            foreach ($produtos as $produto) {
                $produto->fill(['preco_venda' => $precos[$produto->id] ?? $produto->preco_venda]);
                if ($atualizarCusto && isset($custoPorProduto[$produto->id])) {
                    $c = $custoPorProduto[$produto->id];
                    $produto->preco_custo = round($c['valor'] / $c['pecas'], 2);
                }
                $produto->fornecedor_id ??= $fornecedor->id;
                $produto->save();
            }

            $this->aprender($nota, $validos);

            $nota->update([
                'situacao' => 'confirmada',
                'entrada_id' => $entrada->id,
                'conferida_em' => now(),
                'conferida_por' => $usuarioId,
            ]);

            return $entrada;
        });
    }

    public function descartar(NotaEntrada $nota): void
    {
        $this->exigirPendente($nota);
        $nota->update(['situacao' => 'descartada']);
    }

    public function reabrir(NotaEntrada $nota): void
    {
        if ($nota->situacao !== 'descartada') {
            throw new ConferenciaInvalida('Só uma nota descartada pode voltar para conferência.');
        }
        $nota->update(['situacao' => 'pendente']);
    }

    /**
     * RF16: guarda "código do fornecedor → variação" e o EAN da nota na variação
     * que ainda não tinha, para a próxima nota e o leitor já reconhecerem.
     *
     * @param  Collection<int, NotaEntradaItem>  $itens
     */
    private function aprender(NotaEntrada $nota, Collection $itens): void
    {
        foreach ($itens as $item) {
            if ($item->destinos->count() !== 1) {
                continue; // item dividido em vários tamanhos não identifica um só
            }

            $variacao = $item->destinos->first()->variacao;

            VinculoFornecedor::query()->updateOrCreate(
                ['fornecedor_cnpj' => $nota->emitente_cnpj, 'codigo_fornecedor' => $item->codigo_fornecedor],
                ['variacao_id' => $variacao->id],
            );

            if ($item->ean && ! $variacao->ean && $this->eanLivre($item->ean)) {
                $variacao->update(['ean' => $item->ean]);
            }
        }
    }

    /**
     * Acha a variação do produto com estes valores (sem diferenciar maiúsculas)
     * ou cria uma nova. Uma variação inativa com os mesmos valores volta a ficar ativa.
     */
    private function variacaoDoProduto(?Produto $produto, ?string $valor1, ?string $valor2, ?string $ean): ?Variacao
    {
        if (! $produto) {
            return null;
        }

        $valor1 = filled($valor1) ? trim($valor1) : null;
        $valor2 = filled($valor2) ? trim($valor2) : null;

        $existente = $produto->variacoes()->get()->first(fn (Variacao $v) => mb_strtolower((string) $v->valor1) === mb_strtolower((string) $valor1)
            && mb_strtolower((string) $v->valor2) === mb_strtolower((string) $valor2));

        if ($existente) {
            if (! $existente->ativa) {
                $existente->update(['ativa' => true]);
            }

            return $existente;
        }

        return $produto->variacoes()->create([
            'valor1' => $valor1,
            'valor2' => $valor2,
            'ean' => $ean && $this->eanLivre($ean) ? $ean : null,
        ]);
    }

    private function eanLivre(string $ean): bool
    {
        return CodigoBarras::gtinValido($ean) && ! Variacao::query()->where('ean', $ean)->where('ativa', true)->exists();
    }

    /**
     * @param  array<int, int>  $quantidades  variacao_id → quantidade
     */
    private function substituirDestinos(NotaEntradaItem $item, array $quantidades): void
    {
        $item->destinos()->delete();
        foreach ($quantidades as $variacaoId => $quantidade) {
            $item->destinos()->create(['variacao_id' => $variacaoId, 'quantidade' => $quantidade]);
        }
    }

    private function exigirPendente(NotaEntrada $nota): void
    {
        if (! $nota->pendente()) {
            throw new ConferenciaInvalida($nota->situacao === 'confirmada'
                ? 'Esta nota já foi conferida e o estoque já entrou.'
                : 'Esta nota foi descartada. Reabra para conferir.');
        }
    }
}
