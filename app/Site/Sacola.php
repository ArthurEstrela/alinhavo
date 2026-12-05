<?php

namespace App\Site;

use App\Models\Loja;
use App\Models\Variacao;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Collection;

/**
 * RF68: sacola do site, guardada na sessão do visitante. Confere o estoque disponível
 * (estoque − segurança) ao adicionar e de novo ao fechar o pedido.
 */
class Sacola
{
    public const MAXIMO_POR_ITEM = 10;

    private ?Collection $cache = null;

    public function __construct(private Session $sessao, private Loja $loja) {}

    private function chave(): string
    {
        return 'sacola.'.$this->loja->id;
    }

    /** @return array<int, int> variacao_id => quantidade */
    public function itens(): array
    {
        return array_map('intval', (array) $this->sessao->get($this->chave(), []));
    }

    public function quantidadeTotal(): int
    {
        return array_sum($this->itens());
    }

    public function disponivel(Variacao $v): int
    {
        return max(0, (int) $v->quantidade - (int) $this->loja->estoque_seguranca);
    }

    /**
     * @throws SacolaInvalida
     */
    public function adicionar(int $variacaoId, int $quantidade): void
    {
        $variacao = $this->variacaoVendavel($variacaoId);
        $nova = ($this->itens()[$variacaoId] ?? 0) + max(1, $quantidade);
        $this->guardar($variacaoId, min($nova, $this->limite($variacao)), $variacao);
    }

    /**
     * @throws SacolaInvalida
     */
    public function alterar(int $variacaoId, int $quantidade): void
    {
        if ($quantidade <= 0) {
            $this->remover($variacaoId);

            return;
        }
        $variacao = $this->variacaoVendavel($variacaoId);
        $this->guardar($variacaoId, min($quantidade, $this->limite($variacao)), $variacao);
    }

    public function remover(int $variacaoId): void
    {
        $itens = $this->itens();
        unset($itens[$variacaoId]);
        $this->sessao->put($this->chave(), $itens);
        $this->cache = null;
    }

    public function limpar(): void
    {
        $this->sessao->forget($this->chave());
        $this->cache = null;
    }

    /**
     * Linhas com produto, preço atual e o que ainda dá para comprar.
     *
     * @return Collection<int, array{variacao: Variacao, quantidade: int, disponivel: int, preco: float, total: float}>
     */
    public function linhas(): Collection
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $itens = $this->itens();
        $variacoes = Variacao::with(['produto.fotos'])->whereKey(array_keys($itens))->get()->keyBy('id');

        return $this->cache = collect($itens)
            ->filter(fn ($q, $id) => $variacoes->has($id))
            ->map(function (int $q, int $id) use ($variacoes) {
                $v = $variacoes[$id];
                $preco = (float) $v->produto->preco_venda;

                return ['variacao' => $v, 'quantidade' => $q, 'disponivel' => $this->disponivel($v), 'preco' => $preco, 'total' => round($preco * $q, 2)];
            })->values();
    }

    public function subtotal(): float
    {
        return round($this->linhas()->sum('total'), 2);
    }

    /**
     * Tira o que acabou e diminui o que passou do estoque. Devolve avisos para mostrar.
     *
     * @return array<int, string>
     */
    public function ajustar(): array
    {
        $avisos = [];
        foreach ($this->linhas() as $l) {
            $v = $l['variacao'];
            $nome = trim($v->produto->nome.' '.$v->descricao());
            $vendavel = $v->ativa && $v->produto->ativo && $v->produto->exibir_no_site;
            if (! $vendavel || $l['disponivel'] === 0) {
                $this->remover($v->id);
                $avisos[] = "{$nome} acabou e saiu da sacola.";
            } elseif ($l['quantidade'] > $l['disponivel']) {
                $this->guardar($v->id, $l['disponivel'], $v);
                $avisos[] = "Só temos {$l['disponivel']} de {$nome}: a quantidade foi ajustada.";
            }
        }
        // Itens que sumiram do cadastro.
        foreach (array_keys($this->itens()) as $id) {
            if (! $this->linhas()->contains(fn ($l) => $l['variacao']->id === $id)) {
                $this->remover($id);
            }
        }

        return $avisos;
    }

    private function limite(Variacao $v): int
    {
        return min(self::MAXIMO_POR_ITEM, $this->disponivel($v));
    }

    private function guardar(int $id, int $quantidade, Variacao $v): void
    {
        $itens = $this->itens();
        $itens[$id] = $quantidade;
        $this->sessao->put($this->chave(), $itens);
        $this->cache = null;
    }

    /**
     * @throws SacolaInvalida
     */
    private function variacaoVendavel(int $id): Variacao
    {
        $v = Variacao::with('produto')->find($id); // escopo da loja: variação de outra loja não aparece
        if ($v === null || ! $v->ativa || ! $v->produto->ativo || ! $v->produto->exibir_no_site) {
            throw new SacolaInvalida('Produto indisponível.');
        }
        if ($this->disponivel($v) === 0) {
            throw new SacolaInvalida('Esse tamanho acabou.');
        }

        return $v;
    }
}
