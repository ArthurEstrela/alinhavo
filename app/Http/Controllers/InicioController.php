<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\ConsultaSefaz;
use App\Models\Loja;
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
            // Loja nova: o que falta para começar (some quando tudo estiver feito ou a loja já vender).
            'primeirosPassos' => $usuario->eAdministrador() ? $this->primeirosPassos($loja) : null,
            // RF23: avisa o administrador antes de o certificado vencer.
            'certificado' => $request->user()->eAdministrador() ? $loja->certificado?->paraTela() : null,
        ]);
    }

    /**
     * @return array<int, array{titulo: string, rota: string, feito: bool}>|null
     */
    private function primeirosPassos(Loja $loja): ?array
    {
        if (Venda::count() >= 20) {
            return null;
        }

        $passos = [
            ['titulo' => 'Preencha os dados da empresa e o endereço', 'rota' => 'fiscal.edit', 'feito' => filled($loja->razao_social) && filled($loja->codigo_municipio)],
            ['titulo' => 'Envie o certificado digital (e-CNPJ A1)', 'rota' => 'certificado.edit', 'feito' => $loja->certificado()->exists()],
            ['titulo' => 'Cadastre os produtos (pela nota, por planilha ou um a um)', 'rota' => 'importacao.create', 'feito' => Produto::exists()],
            ['titulo' => 'Crie o acesso dos vendedores', 'rota' => 'usuarios.index', 'feito' => $loja->usuarios()->count() > 1],
            ['titulo' => 'Faça a primeira venda no caixa', 'rota' => 'vendas.create', 'feito' => Venda::exists()],
        ];

        return collect($passos)->every('feito') ? null : $passos;
    }
}
