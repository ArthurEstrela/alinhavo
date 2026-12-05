<?php

namespace App\Http\Controllers;

use App\Models\Loja;
use App\Models\Pedido;
use App\Models\PedidoEvento;
use App\Site\GestaoPedido;
use App\Site\PedidoInvalido;
use App\Support\Documento;
use App\Support\LojaAtual;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** RF74: pedidos do site, no sistema da loja. */
class PedidoSiteController extends Controller
{
    public function index(Request $request): Response
    {
        $situacao = array_key_exists($request->query('situacao'), Pedido::SITUACOES) ? $request->query('situacao') : null;
        $busca = trim((string) $request->query('busca'));

        $pedidos = Pedido::query()
            ->withSum('itens as pecas', 'quantidade')
            ->when($situacao, fn ($q) => $q->where('situacao', $situacao))
            ->when($busca !== '', function ($q) use ($busca) {
                $digitos = preg_replace('/\D/', '', $busca);
                $q->where(fn ($w) => $w->whereLike('nome', "%{$busca}%")->orWhereLike('email', "%{$busca}%")
                    ->when($digitos !== '', fn ($d) => $d->orWhere('numero', (int) $digitos)->orWhere('cpf', 'like', "{$digitos}%")));
            })
            ->orderByDesc('id')
            ->paginate(25)->withQueryString()
            ->through(fn (Pedido $p) => [
                'id' => $p->id,
                'numero' => $p->numeroFormatado(),
                'quando' => $p->created_at->format('d/m/Y H:i'),
                'nome' => $p->nome,
                'pecas' => (int) $p->pecas,
                'total' => (float) $p->total,
                'entrega' => $p->entrega === 'retirada' ? 'Retirada' : $p->frete_nome,
                'situacao' => $p->situacao,
                'rotulo' => $p->rotuloSituacao(),
            ]);

        return Inertia::render('pedidos/index', [
            'pedidos' => $pedidos,
            'filtros' => ['situacao' => $situacao, 'busca' => $busca],
            'contagem' => Pedido::query()->select('situacao', DB::raw('count(*) as n'))->groupBy('situacao')->pluck('n', 'situacao'),
        ]);
    }

    public function show(Pedido $pedido): Response
    {
        $pedido->load(['itens.variacao.produto:id,codigo,nome', 'eventos.usuario:id,name', 'cliente:id,nome']);

        return Inertia::render('pedidos/show', [
            'pedido' => [
                'id' => $pedido->id,
                'numero' => $pedido->numeroFormatado(),
                'quando' => $pedido->created_at->format('d/m/Y H:i'),
                'situacao' => $pedido->situacao,
                'rotulo' => $pedido->rotuloSituacao(),
                'nome' => $pedido->nome,
                'cpf' => Documento::formatarCpf($pedido->cpf),
                'email' => $pedido->email,
                'telefone' => $pedido->telefone,
                'clienteId' => $pedido->cliente_id,
                'entrega' => $pedido->entrega,
                'endereco' => $pedido->entrega === 'envio' ? [
                    'linha1' => trim("{$pedido->logradouro}, {$pedido->numero_endereco}".($pedido->complemento ? " – {$pedido->complemento}" : '')),
                    'linha2' => "{$pedido->bairro} · {$pedido->cidade}/{$pedido->uf} · CEP ".substr($pedido->cep, 0, 5).'-'.substr($pedido->cep, 5),
                ] : null,
                'freteNome' => $pedido->frete_nome,
                'fretePrazo' => $pedido->frete_prazo,
                'subtotal' => (float) $pedido->subtotal,
                'frete' => (float) $pedido->frete,
                'total' => (float) $pedido->total,
                'forma' => $pedido->forma_pagamento === 'pix' ? 'Pix' : "Cartão de crédito em {$pedido->parcelas}x",
                'mpId' => $pedido->mp_pagamento_id,
                'estornado' => $pedido->estornado,
                'vendaId' => $pedido->venda_id,
                'etiquetaUrl' => $pedido->etiqueta_url,
                'temEtiqueta' => $pedido->etiqueta_id !== null,
                'rastreio' => $pedido->rastreio,
                'linkRastreio' => $pedido->linkRastreio(),
                'motivoCancelamento' => $pedido->motivo_cancelamento,
                'whatsapp' => $pedido->telefone ? '55'.$pedido->telefone : null,
                'itens' => $pedido->itens->map(fn ($i) => [
                    'id' => $i->id,
                    'descricao' => $i->descricao,
                    'codigo' => $i->variacao?->produto?->codigoFormatado(),
                    'quantidade' => $i->quantidade,
                    'preco' => (float) $i->preco_unitario,
                    'total' => (float) $i->total,
                ]),
                'eventos' => $pedido->eventos->map(fn (PedidoEvento $e) => [
                    'id' => $e->id,
                    'rotulo' => Pedido::SITUACOES[$e->situacao] ?? $e->situacao,
                    'detalhe' => $e->detalhe,
                    'quem' => $e->usuario?->name,
                    'quando' => $e->created_at->format('d/m/Y H:i'),
                ]),
            ],
        ]);
    }

    public function acao(Request $request, Pedido $pedido, string $acao, GestaoPedido $gestao, LojaAtual $lojaAtual): RedirectResponse
    {
        $loja = Loja::findOrFail($lojaAtual->id());
        $usuario = $request->user();

        try {
            match ($acao) {
                'separar' => $gestao->separar($pedido, $usuario),
                'etiqueta' => $gestao->gerarEtiqueta($loja, $pedido, $usuario),
                'enviar' => $gestao->enviar($loja, $pedido, $usuario, $request->validate(['rastreio' => ['nullable', 'string', 'max:40']])['rastreio'] ?? null),
                'retirada' => $gestao->prontoParaRetirar($pedido, $usuario),
                'entregue' => $gestao->entregue($pedido, $usuario),
                'cancelar' => $gestao->cancelar($loja, $pedido, $usuario, $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:200']])['motivo']),
                default => abort(404),
            };
        } catch (PedidoInvalido $e) {
            return back()->withErrors(['pedido' => $e->getMessage()]);
        }

        return back()->with('sucesso', match ($acao) {
            'separar' => 'Pedido em separação.',
            'etiqueta' => 'Etiqueta gerada. Imprima e cole na embalagem.',
            'enviar' => 'Pedido marcado como enviado. O cliente recebeu o aviso por e-mail.',
            'retirada' => 'O cliente recebeu o aviso de que pode retirar.',
            'entregue' => 'Pedido entregue.',
            'cancelar' => 'Pedido cancelado. As peças voltaram ao estoque.',
        });
    }
}
