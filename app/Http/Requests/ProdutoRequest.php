<?php

namespace App\Http\Requests;

use App\Models\Categoria;
use App\Models\Fornecedor;
use App\Models\Variacao;
use App\Rules\Gtin;
use App\Support\CodigoBarras;
use App\Support\Dinheiro;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * RF06: nome, categoria, tamanho, cor, preço de custo, preço de venda e fornecedor.
 * RF07: código interno automático e EAN do fabricante por variação.
 */
class ProdutoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->eAdministrador();
    }

    protected function prepareForValidation(): void
    {
        $variacoes = collect($this->input('variacoes', []))->map(fn ($v) => [
            'id' => $v['id'] ?? null,
            'valor1' => filled($v['valor1'] ?? null) ? trim($v['valor1']) : null,
            'valor2' => filled($v['valor2'] ?? null) ? trim($v['valor2']) : null,
            'ean' => filled($v['ean'] ?? null) ? CodigoBarras::limpar($v['ean']) : null,
        ])->values()->all();

        $this->merge([
            'preco_custo' => Dinheiro::normalizar($this->input('preco_custo', 0)),
            'preco_venda' => Dinheiro::normalizar($this->input('preco_venda')),
            'ncm' => filled($this->input('ncm')) ? preg_replace('/\D/', '', $this->input('ncm')) : null,
            'variacoes' => $variacoes,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $lojaId = $this->user()->loja_id;

        return [
            'nome' => ['required', 'string', 'max:255'],
            'categoria_id' => ['required', 'integer', Rule::exists(Categoria::class, 'id')->where('loja_id', $lojaId)],
            'fornecedor_id' => ['nullable', 'integer', Rule::exists(Fornecedor::class, 'id')->where('loja_id', $lojaId)],
            'descricao' => ['nullable', 'string', 'max:5000'],
            'ncm' => ['nullable', 'digits:8'],
            'preco_custo' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'preco_venda' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'exibir_no_site' => ['boolean'],
            'destaque' => ['boolean'],
            'peso_gramas' => ['nullable', 'integer', 'min:1', 'max:30000'],
            'estoque_minimo' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'variacoes' => ['required', 'array', 'min:1', 'max:200'],
            'variacoes.*.id' => ['nullable', 'integer'],
            'variacoes.*.valor1' => ['nullable', 'string', 'max:40'],
            'variacoes.*.valor2' => ['nullable', 'string', 'max:40'],
            'variacoes.*.ean' => ['nullable', new Gtin],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $variacoes = collect($this->input('variacoes', []));

                // Sem combinações repetidas (ex.: duas vezes "M · Preta").
                $chaves = $variacoes->map(fn ($v) => mb_strtolower(($v['valor1'] ?? '').'|'.($v['valor2'] ?? '')));
                if ($chaves->duplicates()->isNotEmpty()) {
                    $validator->errors()->add('variacoes', 'Há variações repetidas.');
                }

                // EAN não pode repetir na lista nem em outra peça da loja.
                $eans = $variacoes->pluck('ean')->filter();
                if ($eans->duplicates()->isNotEmpty()) {
                    $validator->errors()->add('variacoes', 'O mesmo código de barras aparece em duas variações.');
                }

                $produtoId = $this->route('produto')?->id;
                $emUso = Variacao::query()
                    ->whereIn('ean', $eans->all())
                    ->when($produtoId, fn ($q) => $q->where('produto_id', '!=', $produtoId))
                    ->with('produto:id,nome')
                    ->first();

                if ($emUso) {
                    $validator->errors()->add('variacoes', "O código de barras {$emUso->ean} já está no produto \"{$emUso->produto->nome}\".");
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'categoria_id' => 'categoria',
            'fornecedor_id' => 'fornecedor',
            'descricao' => 'descrição',
            'ncm' => 'NCM',
            'preco_custo' => 'preço de custo',
            'preco_venda' => 'preço de venda',
            'estoque_minimo' => 'estoque mínimo',
            'variacoes' => 'variações',
            'variacoes.*.ean' => 'código de barras',
        ];
    }
}
