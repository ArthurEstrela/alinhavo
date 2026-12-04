<?php

namespace App\Http\Controllers;

use App\Fiscal\ConferenciaInvalida;
use App\Fiscal\ConferenciaNota;
use App\Models\NotaEntrada;
use App\Models\NotaEntradaItem;
use App\Support\Dinheiro;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Ações da tela de conferência da nota (RF14–RF18). A tela em si é
 * NotaEntradaController@show.
 */
class ConferenciaNotaController extends Controller
{
    public function __construct(private ConferenciaNota $conferencia) {}

    /** Liga o item a uma ou mais variações (existentes ou novas de um produto existente). */
    public function destinos(Request $request, NotaEntrada $nota, NotaEntradaItem $item): RedirectResponse
    {
        $dados = $request->validate([
            'destinos' => ['required', 'array', 'min:1', 'max:60'],
            'destinos.*.variacao_id' => ['nullable', 'integer'],
            'destinos.*.produto_id' => ['nullable', 'integer', 'required_without:destinos.*.variacao_id'],
            'destinos.*.valor1' => ['nullable', 'string', 'max:40'],
            'destinos.*.valor2' => ['nullable', 'string', 'max:40'],
            'destinos.*.quantidade' => ['required', 'integer', 'min:1', 'max:99999'],
        ], [], ['destinos.*.quantidade' => 'quantidade']);

        return $this->tentar(fn () => $this->conferencia->definirDestinos($item, $dados['destinos']), "Item {$item->numero_item} ligado.");
    }

    public function ignorar(Request $request, NotaEntrada $nota, NotaEntradaItem $item): RedirectResponse
    {
        $ignorado = $request->boolean('ignorado');

        return $this->tentar(
            fn () => $this->conferencia->ignorar($item, $ignorado),
            $ignorado ? "Item {$item->numero_item} fora da entrada." : "Item {$item->numero_item} de volta à entrada.",
        );
    }

    /** RF17: cadastra um produto com os itens escolhidos como variações. */
    public function produto(Request $request, NotaEntrada $nota): RedirectResponse
    {
        $lojaId = $request->user()->loja_id;
        $request->merge([
            'preco_venda' => Dinheiro::normalizar($request->input('preco_venda')),
            'ncm' => filled($request->input('ncm')) ? preg_replace('/\D/', '', $request->input('ncm')) : null,
        ]);

        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'categoria_id' => ['required', 'integer', Rule::exists('categorias', 'id')->where('loja_id', $lojaId)->where('ativa', true)],
            'preco_venda' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'ncm' => ['nullable', 'digits:8'],
            'itens' => ['required', 'array', 'min:1', 'max:200'],
            'itens.*.item_id' => ['required', 'integer', 'distinct'],
            'itens.*.valor1' => ['nullable', 'string', 'max:40'],
            'itens.*.valor2' => ['nullable', 'string', 'max:40'],
        ], [], [
            'categoria_id' => 'categoria',
            'preco_venda' => 'preço de venda',
            'ncm' => 'NCM',
        ]);

        return $this->tentar(function () use ($nota, $dados) {
            $produto = $this->conferencia->criarProduto($nota, $dados);

            return "Produto {$produto->codigoFormatado()} cadastrado com ".count($dados['itens']).' '.(count($dados['itens']) === 1 ? 'item' : 'itens').' da nota.';
        });
    }

    public function confirmar(Request $request, NotaEntrada $nota): RedirectResponse
    {
        $request->merge([
            'precos' => collect($request->input('precos', []))->map(fn ($p) => [
                'produto_id' => $p['produto_id'] ?? null,
                'preco_venda' => Dinheiro::normalizar($p['preco_venda'] ?? null),
            ])->all(),
        ]);

        $dados = $request->validate([
            'quantidades' => ['array'],
            'quantidades.*.destino_id' => ['required', 'integer'],
            'quantidades.*.quantidade' => ['required', 'integer', 'min:0', 'max:99999'],
            'precos' => ['array'],
            'precos.*.produto_id' => ['required', 'integer'],
            'precos.*.preco_venda' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'atualizar_custo' => ['boolean'],
        ], [
            'precos.*.preco_venda.required' => 'Informe o preço de venda de todos os produtos.',
            'precos.*.preco_venda.min' => 'O preço de venda precisa ser maior que zero.',
        ], ['quantidades.*.quantidade' => 'quantidade']);

        $quantidades = collect($dados['quantidades'] ?? [])->pluck('quantidade', 'destino_id')->map(fn ($q) => (int) $q)->all();
        $precos = collect($dados['precos'] ?? [])->pluck('preco_venda', 'produto_id')->map(fn ($p) => (float) $p)->all();

        try {
            $entrada = $this->conferencia->confirmar($nota, $quantidades, $precos, $request->boolean('atualizar_custo', true), $request->user()->id);
        } catch (ConferenciaInvalida $e) {
            return back()->withErrors(['conferencia' => $e->getMessage()]);
        }

        $pecas = $entrada->itens()->sum('quantidade');

        return to_route('notas.show', $nota)->with('sucesso', "Entrada confirmada: {$pecas} peças somadas ao estoque.");
    }

    public function descartar(NotaEntrada $nota): RedirectResponse
    {
        return $this->tentar(fn () => $this->conferencia->descartar($nota), 'Nota descartada. O estoque não foi alterado.');
    }

    public function reabrir(NotaEntrada $nota): RedirectResponse
    {
        return $this->tentar(fn () => $this->conferencia->reabrir($nota), 'Nota de volta para conferência.');
    }

    private function tentar(Closure $acao, ?string $mensagem = null): RedirectResponse
    {
        try {
            $retorno = $acao();
        } catch (ConferenciaInvalida $e) {
            return back()->withErrors(['conferencia' => $e->getMessage()]);
        }

        return back()->with('sucesso', is_string($retorno) ? $retorno : $mensagem);
    }
}
