<?php

namespace App\Fiscal;

use App\Models\Fornecedor;
use App\Models\Loja;
use App\Models\NotaEntrada;
use App\Models\Variacao;
use App\Models\VinculoFornecedor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Importa o XML de uma NF-e de fornecedor (RF12, RF13, RF19).
 *
 * A nota fica "pendente": o estoque só entra depois da conferência (sprint 4).
 * Itens cujo EAN já está cadastrado, ou que já foram ligados a um produto numa
 * nota anterior do mesmo fornecedor, chegam identificados.
 */
class ImportarNota
{
    public function __construct(private LeitorNfe $leitor) {}

    public function executar(string $xml, Loja $loja, int $usuarioId, string $origem = 'xml'): NotaEntrada
    {
        $dados = $this->leitor->ler($xml);

        if ($dados['autorizada'] === false) {
            throw new NfeInvalida("Esta nota não está autorizada pela SEFAZ (situação {$dados['status']}).");
        }

        if ($loja->cnpj && $dados['destinatario_cnpj'] && $dados['destinatario_cnpj'] !== $loja->cnpj) {
            throw new NfeInvalida('Esta nota foi emitida para outro CNPJ, não para esta loja.');
        }

        $existente = NotaEntrada::query()->where('chave', $dados['chave'])->first();
        if ($existente) {
            throw new NotaJaImportada($existente);
        }

        $fornecedor = Fornecedor::query()->where('cnpj', $dados['emitente_cnpj'])->first();

        try {
            return DB::transaction(function () use ($dados, $xml, $fornecedor, $usuarioId, $origem) {
                $nota = NotaEntrada::create([
                    'chave' => $dados['chave'],
                    'numero' => $dados['numero'],
                    'serie' => $dados['serie'],
                    'emitida_em' => $dados['emitida_em'] ? Carbon::parse($dados['emitida_em']) : null,
                    'emitente_cnpj' => $dados['emitente_cnpj'],
                    'emitente_nome' => $dados['emitente_nome'],
                    'destinatario_cnpj' => $dados['destinatario_cnpj'],
                    'fornecedor_id' => $fornecedor?->id,
                    'valor_total' => $dados['valor_total'],
                    'origem' => $origem,
                    'usuario_id' => $usuarioId,
                    'xml' => $xml,
                ]);

                $vinculos = $this->vinculosAnteriores($dados['emitente_cnpj']);
                $porEan = Variacao::query()
                    ->whereIn('ean', array_filter(array_column($dados['itens'], 'ean')))
                    ->where('ativa', true)
                    ->pluck('id', 'ean');

                foreach ($dados['itens'] as $dadosItem) {
                    $variacaoId = ($dadosItem['ean'] ? $porEan[$dadosItem['ean']] ?? null : null)
                        ?? $vinculos[$dadosItem['codigo_fornecedor']] ?? null;
                    $item = $nota->itens()->create($dadosItem);

                    if ($variacaoId) {
                        $item->destinos()->create([
                            'variacao_id' => $variacaoId,
                            'quantidade' => max(1, (int) round((float) $dadosItem['quantidade'])),
                        ]);
                    }
                }

                return $nota;
            });
        } catch (UniqueConstraintViolationException) {
            // Duas pessoas importaram a mesma nota ao mesmo tempo.
            throw new NotaJaImportada(NotaEntrada::query()->where('chave', $dados['chave'])->firstOrFail());
        }
    }

    /**
     * Código do fornecedor (cProd) → variação, aprendido nas conferências anteriores (RF16).
     *
     * @return array<string, int>
     */
    private function vinculosAnteriores(string $cnpj): array
    {
        return VinculoFornecedor::query()
            ->where('fornecedor_cnpj', $cnpj)
            ->whereHas('variacao', fn ($q) => $q->where('ativa', true))
            ->pluck('variacao_id', 'codigo_fornecedor')
            ->all();
    }
}
