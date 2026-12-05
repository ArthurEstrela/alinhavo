<?php

namespace App\Http\Controllers;

use App\Fiscal\Nfce\EmitirNfce;
use App\Models\NotaConsumidor;
use App\Models\Venda;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * NFC-e emitidas: acompanhar, emitir de novo as rejeitadas e transmitir as da contingência.
 */
class NfceController extends Controller
{
    public function index(Request $request): Response
    {
        $situacao = in_array($request->query('situacao'), ['autorizada', 'contingencia', 'rejeitada', 'cancelada'], true) ? $request->query('situacao') : null;

        return Inertia::render('nfce/index', [
            'notas' => NotaConsumidor::query()
                ->with('venda:id,numero,total,situacao')
                ->when($situacao, fn ($q, $s) => $q->where('situacao', $s))
                ->orderByDesc('id')
                ->paginate(30)
                ->withQueryString()
                ->through(fn (NotaConsumidor $n) => $n->paraTela() + [
                    'vendaId' => $n->venda_id,
                    'vendaNumero' => $n->venda->numeroFormatado(),
                    'total' => (float) $n->venda->total,
                ]),
            'filtros' => ['situacao' => $situacao],
            'contagem' => NotaConsumidor::query()->selectRaw('situacao, COUNT(*) as n')->groupBy('situacao')->pluck('n', 'situacao'),
            'ativa' => $request->user()->loja->nfce_ativa,
        ]);
    }

    /** Emite de novo uma NFC-e rejeitada (mesmo número), ou a primeira de uma venda sem nota. */
    public function emitir(Venda $venda, EmitirNfce $emitir): RedirectResponse
    {
        if ($venda->cancelada()) {
            return back()->withErrors(['nfce' => 'Venda cancelada não emite NFC-e.']);
        }

        $nota = $emitir->emitir($venda);

        return match ($nota?->situacao) {
            null => back()->withErrors(['nfce' => 'A NFC-e está desligada nas configurações fiscais da loja.']),
            'autorizada' => back()->with('sucesso', "NFC-e nº {$nota->numero} autorizada."),
            'contingencia' => back()->with('sucesso', 'SEFAZ sem resposta: NFC-e emitida em contingência.'),
            default => back()->withErrors(['nfce' => $nota->mensagem]),
        };
    }

    public function transmitir(NotaConsumidor $nota, EmitirNfce $emitir): RedirectResponse
    {
        $emitir->transmitir($nota);
        $nota->refresh();

        return $nota->situacao === 'autorizada'
            ? back()->with('sucesso', "NFC-e nº {$nota->numero} transmitida e autorizada.")
            : back()->withErrors(['nfce' => $nota->mensagem]);
    }
}
