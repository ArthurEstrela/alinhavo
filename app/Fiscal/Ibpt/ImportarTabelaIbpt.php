<?php

namespace App\Fiscal\Ibpt;

use App\Models\IbptAliquota;
use App\Models\Loja;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Importa o CSV do IBPT (De Olho no Imposto), ex.: TabelaIBPTaxGO26.1.A.csv.
 *
 * Separado por ponto e vírgula, em ISO-8859-1, com cabeçalho:
 * codigo;ex;tipo;descricao;nacionalfederal;importadosfederal;estadual;municipal;vigenciainicio;vigenciafim;chave;versao;fonte
 * Só as linhas de mercadoria (tipo 0, NCM) interessam à loja. A tabela nova substitui a anterior inteira.
 */
class ImportarTabelaIbpt
{
    private const COLUNAS = ['codigo', 'ex', 'tipo', 'nacionalfederal', 'importadosfederal', 'estadual', 'municipal', 'vigenciainicio', 'vigenciafim', 'chave', 'versao', 'fonte'];

    /** @return int linhas importadas */
    public function executar(Loja $loja, string $conteudo, ?string $nomeArquivo = null): int
    {
        // O nome oficial traz a UF: TabelaIBPTaxGO26.1.A.csv.
        if ($nomeArquivo && preg_match('/IBPTax([A-Z]{2})/i', $nomeArquivo, $m) && $loja->uf && strtoupper($m[1]) !== strtoupper($loja->uf)) {
            throw new TabelaIbptInvalida('Esta tabela é de '.strtoupper($m[1]).' e a loja é de '.strtoupper($loja->uf).'. Baixe a tabela do seu estado.');
        }

        if (! mb_check_encoding($conteudo, 'UTF-8')) {
            $conteudo = mb_convert_encoding($conteudo, 'UTF-8', 'ISO-8859-1');
        }
        $conteudo = preg_replace('/^\xEF\xBB\xBF/', '', $conteudo);
        $linhas = preg_split('/\r\n|\n|\r/', trim($conteudo));

        $cabecalho = array_map(fn ($c) => strtolower(trim($c)), str_getcsv(array_shift($linhas) ?? '', ';'));
        $faltam = array_diff(self::COLUNAS, $cabecalho);
        if ($faltam !== []) {
            throw new TabelaIbptInvalida('Este arquivo não parece a tabela do IBPT (faltam as colunas '.implode(', ', $faltam).'). Use o CSV baixado em deolhonoimposto.ibpt.org.br.');
        }
        $col = array_flip($cabecalho);

        $registros = [];
        $meta = null;
        foreach ($linhas as $linha) {
            if (trim($linha) === '') {
                continue;
            }
            $c = str_getcsv($linha, ';');
            if (trim($c[$col['tipo']] ?? '') !== '0') {
                continue; // NBS e LC 116 são serviços
            }
            $ncm = preg_replace('/\D/', '', $c[$col['codigo']] ?? '');
            if (strlen($ncm) !== 8) {
                continue;
            }
            $numero = fn (string $k) => round((float) str_replace(',', '.', $c[$col[$k]] ?? '0'), 2);
            $registros[] = [
                'loja_id' => $loja->id,
                'ncm' => $ncm,
                'ex' => trim($c[$col['ex']] ?? ''),
                'nacional' => $numero('nacionalfederal'),
                'importado' => $numero('importadosfederal'),
                'estadual' => $numero('estadual'),
                'municipal' => $numero('municipal'),
            ];
            $meta ??= [
                'ibpt_versao' => mb_substr(trim($c[$col['versao']] ?? ''), 0, 20),
                'ibpt_chave' => mb_substr(trim($c[$col['chave']] ?? ''), 0, 20),
                'ibpt_fonte' => mb_substr(trim($c[$col['fonte']] ?? ''), 0, 60) ?: 'IBPT',
                'ibpt_vigencia_inicio' => $this->data($c[$col['vigenciainicio']] ?? ''),
                'ibpt_vigencia_fim' => $this->data($c[$col['vigenciafim']] ?? ''),
            ];
        }

        if ($registros === []) {
            throw new TabelaIbptInvalida('A tabela não tem nenhum NCM de mercadoria.');
        }

        DB::transaction(function () use ($loja, $registros, $meta) {
            IbptAliquota::withoutGlobalScopes()->where('loja_id', $loja->id)->delete();
            foreach (array_chunk($registros, 500) as $lote) {
                IbptAliquota::withoutGlobalScopes()->insert($lote);
            }
            $loja->update($meta + ['ibpt_importada_em' => now()]);
        });

        return count($registros);
    }

    private function data(string $texto): ?string
    {
        $texto = trim($texto);
        foreach (['d/m/Y', 'Y-m-d'] as $formato) {
            $d = Carbon::createFromFormat('!'.$formato, $texto);
            if ($d !== false && $d->format($formato) === $texto) {
                return $d->toDateString();
            }
        }

        return null;
    }
}
