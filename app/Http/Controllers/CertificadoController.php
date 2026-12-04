<?php

namespace App\Http\Controllers;

use App\Fiscal\Certificado\CertificadoInvalido;
use App\Fiscal\Certificado\LeitorCertificado;
use App\Fiscal\Sefaz\FabricaSefaz;
use App\Models\CertificadoDigital;
use App\Support\Documento;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RF23: o administrador envia e renova o certificado A1 da loja.
 */
class CertificadoController extends Controller
{
    public function edit(Request $request, FabricaSefaz $fabrica): Response
    {
        $loja = $request->user()->loja;

        return Inertia::render('loja/certificado', [
            'certificado' => $loja->certificado?->paraTela(),
            'loja' => [
                'cnpj' => $loja->cnpj ? Documento::formatarCnpj($loja->cnpj) : null,
                'uf' => $loja->uf,
                'ambiente' => $loja->ambiente_sefaz,
            ],
            'simulada' => $fabrica->simulada(),
        ]);
    }

    public function update(Request $request, LeitorCertificado $leitor): RedirectResponse
    {
        $request->validate([
            'arquivo' => ['required', 'file', 'max:100', 'extensions:pfx,p12'],
            'senha' => ['required', 'string', 'max:200'],
        ], [
            'arquivo.required' => 'Escolha o arquivo do certificado (.pfx ou .p12).',
            'arquivo.extensions' => 'O certificado A1 é um arquivo .pfx ou .p12.',
            'arquivo.max' => 'O arquivo é grande demais para um certificado A1.',
            'senha.required' => 'Informe a senha do certificado.',
        ]);

        $loja = $request->user()->loja;

        try {
            $lido = $leitor->ler((string) file_get_contents($request->file('arquivo')->getRealPath()), $request->input('senha'));
        } catch (CertificadoInvalido $e) {
            return back()->withErrors(['arquivo' => $e->getMessage()]);
        }

        // A SEFAZ exige que o CNPJ base do certificado seja o da loja (matriz e filiais têm o mesmo).
        if ($loja->cnpj && substr($loja->cnpj, 0, 8) !== substr($lido['cnpj'], 0, 8)) {
            return back()->withErrors(['arquivo' => 'Este certificado é de outro CNPJ ('.Documento::formatarCnpj($lido['cnpj']).'). A loja está cadastrada com '.Documento::formatarCnpj($loja->cnpj).'.']);
        }

        $certificado = CertificadoDigital::query()->firstOrNew();
        $certificado->fill([
            'pfx' => base64_encode($lido['pfx']),
            'senha' => $request->input('senha'),
            'cnpj' => $lido['cnpj'],
            'titular' => $lido['titular'],
            'valido_de' => $lido['valido_de'],
            'valido_ate' => $lido['valido_ate'],
            'enviado_por' => $request->user()->id,
        ])->save();

        if (! $loja->cnpj) {
            $loja->update(['cnpj' => $lido['cnpj'], 'razao_social' => $loja->razao_social ?: $lido['titular']]);
        }

        return back()->with('sucesso', "Certificado de {$lido['titular']} salvo. Válido até {$lido['valido_ate']->format('d/m/Y')}.");
    }

    public function configurar(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'uf' => ['required', 'string', 'size:2', 'in:AC,AL,AM,AP,BA,CE,DF,ES,GO,MA,MG,MS,MT,PA,PB,PE,PI,PR,RJ,RN,RO,RR,RS,SC,SE,SP,TO'],
            'ambiente' => ['required', 'integer', 'in:1,2'],
        ], [], ['uf' => 'estado']);

        $request->user()->loja->update(['uf' => $dados['uf'], 'ambiente_sefaz' => $dados['ambiente']]);

        return back()->with('sucesso', 'Configuração da SEFAZ salva.');
    }

    public function destroy(): RedirectResponse
    {
        CertificadoDigital::query()->delete();

        return back()->with('sucesso', 'Certificado removido. A busca de notas na SEFAZ fica desligada até enviar outro.');
    }
}
