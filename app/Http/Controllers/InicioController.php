<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\ConsultaSefaz;
use App\Models\NotaEntrada;
use App\Models\Produto;
use App\Models\Venda;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InicioController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $loja = $request->user()->loja;

        $usuario = $request->user();
        $hoje = Venda::query()->where('vendas.situacao', 'concluida')->whereDate('vendas.created_at', today())
            ->when(! $usuario->eAdministrador(), fn ($q) => $q->where('vendas.vendedor_id', $usuario->id));

        return Inertia::render('inicio', [
            'hoje' => [
                'vendas' => (clone $hoje)->count(),
                'total' => (float) (clone $hoje)->sum('total'),
                'pecas' => (int) (clone $hoje)->join('venda_itens as i', 'i.venda_id', '=', 'vendas.id')->sum('i.quantidade'),
                'somenteMinhas' => ! $usuario->eAdministrador(),
            ],
            'resumo' => [
                'usuariosAtivos' => $loja->usuarios()->where('ativo', true)->count(),
                'produtosAtivos' => Produto::where('ativo', true)->count(),
                'clientes' => Cliente::count(),
                'produtosEstoqueBaixo' => Produto::where('ativo', true)->comEstoqueBaixo($loja)->count(),
                'notasPendentes' => NotaEntrada::where('situacao', 'pendente')->count(),
                'notasNaSefaz' => ConsultaSefaz::where('situacao', 'aguardando')->count(),
            ],
            // RF23: avisa o administrador antes de o certificado vencer.
            'certificado' => $request->user()->eAdministrador() ? $loja->certificado?->paraTela() : null,
        ]);
    }
}
