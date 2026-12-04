<?php

namespace App\Http\Controllers;

use App\Fiscal\NfeInvalida;
use App\Fiscal\NotaJaImportada;
use App\Fiscal\Sefaz\BuscarNotaNaSefaz;
use App\Models\ConsultaSefaz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * RF21: leitura do código de barras do DANFE (ou chave digitada).
 */
class SefazController extends Controller
{
    public function buscar(Request $request, BuscarNotaNaSefaz $buscar): RedirectResponse
    {
        $request->validate(['chave' => ['required', 'string', 'max:80']], ['chave.required' => 'Leia o código de barras do DANFE.']);

        try {
            $consulta = $buscar->solicitar($request->input('chave'), $request->user()->loja, $request->user()->id);
        } catch (NotaJaImportada $e) {
            return to_route('notas.show', $e->nota)->with('sucesso', $e->getMessage());
        } catch (NfeInvalida $e) {
            return back()->withErrors(['chave' => $e->getMessage()]);
        }

        return $this->responder($consulta);
    }

    public function tentar(Request $request, ConsultaSefaz $consulta, BuscarNotaNaSefaz $buscar): RedirectResponse
    {
        if (! $consulta->podeTentarAgora()) {
            return back()->withErrors(['chave' => 'Ainda não dá para consultar esta nota de novo: a SEFAZ limita as consultas. O sistema tenta sozinho no horário indicado.']);
        }

        $buscar->tentar($consulta, $request->user()->loja);

        return $this->responder($consulta->refresh());
    }

    public function destroy(ConsultaSefaz $consulta): RedirectResponse
    {
        $consulta->delete();

        return back()->with('sucesso', 'Consulta removida.');
    }

    private function responder(ConsultaSefaz $consulta): RedirectResponse
    {
        return match ($consulta->situacao) {
            'concluida' => to_route('notas.show', $consulta->nota_entrada_id)->with('sucesso', 'Nota baixada da SEFAZ. Confira os itens e dê entrada.'),
            'erro' => back()->withErrors(['chave' => $consulta->mensagem]),
            default => back()->with('sucesso', $consulta->mensagem ?? 'Consulta registrada.'),
        };
    }
}
