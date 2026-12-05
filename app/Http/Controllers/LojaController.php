<?php

namespace App\Http\Controllers;

use App\Rules\Cnpj;
use App\Support\Dinheiro;
use App\Support\Documento;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Configurações da loja (RF66, primeira parte): dados e margem padrão (RF08).
 */
class LojaController extends Controller
{
    public function edit(Request $request): Response
    {
        $loja = $request->user()->loja;

        return Inertia::render('loja/configuracoes', [
            'loja' => [
                'nome' => $loja->nome,
                'razaoSocial' => $loja->razao_social,
                'cnpj' => $loja->cnpj ? Documento::formatarCnpj($loja->cnpj) : null,
                'margemPadrao' => (string) $loja->margem_padrao,
                'estoqueMinimoPadrao' => $loja->estoque_minimo_padrao,
                'descontoMaximoVendedor' => (string) $loja->desconto_maximo_vendedor,
                'parcelasMaximas' => $loja->parcelas_maximas,
                'prazoTrocaDias' => $loja->prazo_troca_dias,
                'controleCaixa' => $loja->controle_caixa,
                'validadeValeDias' => $loja->validade_vale_dias,
                'plano' => $loja->plano->rotulo(),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $loja = $request->user()->loja;

        $request->merge([
            'cnpj' => filled($request->input('cnpj')) ? Documento::limparCnpj($request->input('cnpj')) : null,
            'margem_padrao' => Dinheiro::normalizar($request->input('margem_padrao')),
            'desconto_maximo_vendedor' => Dinheiro::normalizar($request->input('desconto_maximo_vendedor')),
        ]);

        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'razao_social' => ['nullable', 'string', 'max:255'],
            'cnpj' => ['nullable', new Cnpj, Rule::unique('lojas', 'cnpj')->ignore($loja->id)],
            'margem_padrao' => ['required', 'numeric', 'min:0', 'max:1000'],
            'estoque_minimo_padrao' => ['required', 'integer', 'min:0', 'max:9999'],
            'desconto_maximo_vendedor' => ['required', 'numeric', 'min:0', 'max:100'],
            'parcelas_maximas' => ['required', 'integer', 'min:1', 'max:12'],
            'controle_caixa' => ['sometimes', 'boolean'],
            'prazo_troca_dias' => ['sometimes', 'required', 'integer', 'min:0', 'max:365'],
            'validade_vale_dias' => ['sometimes', 'required', 'integer', 'min:1', 'max:1825'],
        ], [], [
            'prazo_troca_dias' => 'prazo de troca',
            'validade_vale_dias' => 'validade do vale-troca',
            'razao_social' => 'razão social',
            'margem_padrao' => 'margem padrão',
            'estoque_minimo_padrao' => 'estoque mínimo padrão',
            'desconto_maximo_vendedor' => 'desconto máximo do vendedor',
            'parcelas_maximas' => 'parcelas sem juros',
        ]);

        $loja->update($dados);

        return back()->with('sucesso', 'Configurações salvas.');
    }
}
