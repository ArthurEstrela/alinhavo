<?php

namespace App\Http\Controllers;

use App\Fiscal\Ibpt\ImportarTabelaIbpt;
use App\Fiscal\Ibpt\TabelaIbptInvalida;
use App\Fiscal\Nfce\RequisitosNfce;
use App\Fiscal\Sefaz\FabricaSefaz;
use App\Models\IbptAliquota;
use App\Models\Loja;
use App\Models\NotaConsumidor;
use App\Models\Produto;
use App\Support\Documento;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dados fiscais da loja e configuração da NFC-e (RF75).
 */
class FiscalController extends Controller
{
    public function edit(Request $request, RequisitosNfce $requisitos, FabricaSefaz $fabrica): Response
    {
        $loja = $request->user()->loja;

        return Inertia::render('loja/fiscal', [
            'loja' => [
                'razaoSocial' => $loja->razao_social,
                'cnpj' => $loja->cnpj ? Documento::formatarCnpj($loja->cnpj) : null,
                'inscricaoEstadual' => $loja->inscricao_estadual,
                'regimeTributario' => $loja->regime_tributario,
                'cep' => $loja->cep,
                'logradouro' => $loja->logradouro,
                'numero' => $loja->numero,
                'complemento' => $loja->complemento,
                'bairro' => $loja->bairro,
                'municipio' => $loja->municipio,
                'codigoMunicipio' => $loja->codigo_municipio,
                'uf' => $loja->uf,
                'telefone' => $loja->telefone,
                'nfceAtiva' => $loja->nfce_ativa,
                'nfceSerie' => $loja->nfce_serie,
                'nfceProximoNumero' => $loja->nfce_proximo_numero,
                'nfceCscId' => $loja->nfce_csc_id,
                'temCsc' => filled($loja->nfce_csc),
                'nfceCsosn' => $loja->nfce_csosn,
                'nfceCstPisCofins' => $loja->nfce_cst_pis_cofins,
                'nfceTipoPix' => $loja->nfce_tipo_pix,
                'nfcePrazoCancelamento' => $loja->nfce_prazo_cancelamento,
                'ambiente' => $loja->ambiente_sefaz,
            ],
            'faltas' => $requisitos->daLoja($loja),
            'ibpt' => $this->situacaoIbpt($loja),
            'simulada' => $fabrica->simulada(),
        ]);
    }

    public function update(Request $request, RequisitosNfce $requisitos): RedirectResponse
    {
        $loja = $request->user()->loja;
        $request->merge([
            'cep' => preg_replace('/\D/', '', (string) $request->input('cep')),
            'inscricao_estadual' => preg_replace('/\D/', '', (string) $request->input('inscricao_estadual')) ?: null,
            'telefone' => preg_replace('/\D/', '', (string) $request->input('telefone')) ?: null,
        ]);

        $dados = $request->validate([
            'razao_social' => ['required', 'string', 'max:60'],
            'inscricao_estadual' => ['nullable', 'digits_between:2,14'],
            'regime_tributario' => ['required', 'integer', 'in:1,3,4'],
            'cep' => ['nullable', 'digits:8'],
            'logradouro' => ['nullable', 'string', 'max:60'],
            'numero' => ['nullable', 'string', 'max:20'],
            'complemento' => ['nullable', 'string', 'max:60'],
            'bairro' => ['nullable', 'string', 'max:60'],
            'municipio' => ['nullable', 'string', 'max:60'],
            'codigo_municipio' => ['nullable', 'digits:7'],
            'uf' => ['required', 'string', 'size:2'],
            'telefone' => ['nullable', 'digits_between:10,11'],
            'nfce_ativa' => ['boolean'],
            'nfce_serie' => ['required', 'integer', 'min:1', 'max:999'],
            'nfce_proximo_numero' => ['required', 'integer', 'min:1', 'max:999999999'],
            'nfce_csc_id' => ['nullable', 'digits_between:1,6'],
            'nfce_csc' => ['nullable', 'string', 'max:36'],
            'nfce_csosn' => ['required', Rule::in(['101', '102', '103', '300', '400', '500', '900'])],
            'nfce_cst_pis_cofins' => ['required', Rule::in(['49', '99', '04', '06', '07', '08'])],
            'nfce_tipo_pix' => ['required', Rule::in(['17', '20'])],
            'nfce_prazo_cancelamento' => ['required', 'integer', 'min:1', 'max:1440'],
        ], [], [
            'razao_social' => 'razão social',
            'inscricao_estadual' => 'inscrição estadual',
            'codigo_municipio' => 'código do município (IBGE)',
            'nfce_proximo_numero' => 'próximo número',
            'nfce_csc_id' => 'ID do CSC',
            'nfce_csc' => 'CSC',
        ]);

        // Não deixa voltar a numeração para um número já usado nesta série.
        $maior = (int) NotaConsumidor::query()->where('serie', $dados['nfce_serie'])->max('numero');
        if ($dados['nfce_proximo_numero'] <= $maior) {
            return back()->withErrors(['nfce_proximo_numero' => "A série {$dados['nfce_serie']} já usou até o número {$maior}. O próximo precisa ser maior."]);
        }

        if (blank($dados['nfce_csc'] ?? null)) {
            unset($dados['nfce_csc']); // em branco = mantém o CSC guardado
        }
        $dados['nfce_ativa'] = $request->boolean('nfce_ativa');

        $loja->fill($dados);

        if ($loja->nfce_ativa && ($faltas = $requisitos->daLoja($loja)) !== []) {
            return back()->withErrors(['nfce_ativa' => 'Para ligar a NFC-e falta: '.implode(' ', $faltas)]);
        }

        $loja->save();

        return back()->with('sucesso', $loja->nfce_ativa ? 'Dados fiscais salvos. A NFC-e sai em toda venda do caixa.' : 'Dados fiscais salvos.');
    }

    /** Lei 12.741: importa a tabela do IBPT do estado da loja. */
    public function ibpt(Request $request, ImportarTabelaIbpt $importar): RedirectResponse
    {
        $request->validate(['arquivo' => ['required', 'file', 'max:20480']], [], ['arquivo' => 'tabela do IBPT']);
        $arquivo = $request->file('arquivo');

        try {
            $linhas = $importar->executar($request->user()->loja, (string) file_get_contents($arquivo->getRealPath()), $arquivo->getClientOriginalName());
        } catch (TabelaIbptInvalida $e) {
            return back()->withErrors(['arquivo' => $e->getMessage()]);
        }

        return back()->with('sucesso', 'Tabela do IBPT importada: '.number_format($linhas, 0, ',', '.').' NCMs.');
    }

    /** @return array<string, mixed>|null */
    private function situacaoIbpt(Loja $loja): ?array
    {
        if ($loja->ibpt_importada_em === null) {
            return null;
        }

        // NCMs dos produtos ativos que não estão na tabela (o tributo sai zerado neles).
        $semAliquota = Produto::query()->where('ativo', true)->whereNotNull('ncm')
            ->whereNotIn('ncm', IbptAliquota::query()->select('ncm'))
            ->distinct()->orderBy('ncm')->pluck('ncm');

        return [
            'versao' => $loja->ibpt_versao,
            'fonte' => trim($loja->ibpt_fonte.' '.$loja->ibpt_chave),
            'vigenciaInicio' => $loja->ibpt_vigencia_inicio?->format('d/m/Y'),
            'vigenciaFim' => $loja->ibpt_vigencia_fim?->format('d/m/Y'),
            'vencida' => $loja->ibpt_vigencia_fim !== null && $loja->ibpt_vigencia_fim->lt(today()),
            'importadaEm' => $loja->ibpt_importada_em->format('d/m/Y H:i'),
            'ncms' => IbptAliquota::query()->count(),
            'semAliquota' => $semAliquota->take(20)->values(),
            'totalSemAliquota' => $semAliquota->count(),
        ];
    }
}
