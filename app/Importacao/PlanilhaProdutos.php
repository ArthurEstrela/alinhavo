<?php

namespace App\Importacao;

use App\Estoque\RegistrarEntrada;
use App\Models\Categoria;
use App\Models\Fornecedor;
use App\Models\Produto;
use App\Models\Variacao;
use App\Support\CodigoBarras;
use App\Support\Dinheiro;
use App\Support\Documento;
use Illuminate\Support\Facades\DB;

/**
 * Carga inicial da loja por planilha (implantação): cada linha é um tamanho/cor
 * de um produto, com preço e quantidade contada.
 *
 * Aceita o CSV que o Excel salva no Brasil (separado por ponto e vírgula,
 * em Windows-1252) e também o separado por vírgula em UTF-8.
 */
class PlanilhaProdutos
{
    public const COLUNAS = ['nome', 'categoria', 'tamanho', 'cor', 'codigo_barras', 'custo', 'preco_venda', 'quantidade', 'ncm', 'fornecedor_cnpj'];

    private const APELIDOS = [
        'produto' => 'nome', 'descricao' => 'nome', 'ean' => 'codigo_barras', 'gtin' => 'codigo_barras', 'codigo de barras' => 'codigo_barras',
        'preco' => 'preco_venda', 'preco de venda' => 'preco_venda', 'venda' => 'preco_venda', 'preco de custo' => 'custo', 'qtd' => 'quantidade',
        'estoque' => 'quantidade', 'fornecedor' => 'fornecedor_cnpj', 'cnpj do fornecedor' => 'fornecedor_cnpj',
    ];

    public function __construct(private RegistrarEntrada $registrarEntrada) {}

    /**
     * Lê e confere sem gravar nada.
     *
     * @return array{linhas: array<int, array<string, mixed>>, erros: array<int, string>, resumo: array<string, int>}
     */
    public function conferir(string $conteudo): array
    {
        $tabela = $this->lerCsv($conteudo);
        $erros = [];
        $linhas = [];
        $eans = [];
        $combinacoes = [];

        if ($tabela === []) {
            return ['linhas' => [], 'erros' => ['A planilha está vazia ou não tem a linha de títulos.'], 'resumo' => []];
        }

        foreach ($tabela as $n => $l) {
            $linha = $n + 2; // +1 do título, +1 porque o Excel começa em 1
            $nome = trim((string) ($l['nome'] ?? ''));
            $categoria = trim((string) ($l['categoria'] ?? ''));
            $preco = Dinheiro::normalizar($l['preco_venda'] ?? '');
            $custo = filled($l['custo'] ?? null) ? Dinheiro::normalizar($l['custo']) : null;
            $quantidade = trim((string) ($l['quantidade'] ?? '')) === '' ? 0 : $l['quantidade'];
            $ean = CodigoBarras::limpar($l['codigo_barras'] ?? '');
            $tamanho = trim((string) ($l['tamanho'] ?? '')) ?: null;
            $cor = trim((string) ($l['cor'] ?? '')) ?: null;
            $ncm = preg_replace('/\D/', '', (string) ($l['ncm'] ?? ''));
            $cnpj = filled($l['fornecedor_cnpj'] ?? null) ? Documento::limparCnpj($l['fornecedor_cnpj']) : null;

            $problemas = [];
            if ($nome === '') {
                $problemas[] = 'falta o nome';
            }
            if ($categoria === '') {
                $problemas[] = 'falta a categoria';
            }
            if (! is_numeric($preco) || (float) $preco <= 0) {
                $problemas[] = 'preço de venda inválido';
            }
            if ($custo !== null && ! is_numeric($custo)) {
                $problemas[] = 'custo inválido';
            }
            if (! is_numeric($quantidade) || (int) $quantidade != $quantidade || (int) $quantidade < 0) {
                $problemas[] = 'quantidade precisa ser um número inteiro';
            }
            if ($ean !== '' && ! CodigoBarras::gtinValido($ean)) {
                $problemas[] = "código de barras {$ean} inválido";
            }
            if ($ean !== '' && isset($eans[$ean])) {
                $problemas[] = "código de barras repetido (linha {$eans[$ean]})";
            }
            if ($ncm !== '' && strlen($ncm) !== 8) {
                $problemas[] = 'NCM precisa ter 8 dígitos';
            }
            if ($cnpj && ! Documento::cnpjValido($cnpj)) {
                $problemas[] = 'CNPJ do fornecedor inválido';
            }
            $combo = mb_strtolower("$categoria|$nome|$tamanho|$cor");
            if (isset($combinacoes[$combo])) {
                $problemas[] = "mesmo produto, tamanho e cor da linha {$combinacoes[$combo]}";
            }

            if ($problemas) {
                $erros[] = "Linha {$linha}: ".implode('; ', $problemas).'.';

                continue;
            }

            if ($ean !== '') {
                $eans[$ean] = $linha;
            }
            $combinacoes[$combo] = $linha;
            $linhas[] = compact('linha', 'nome', 'categoria', 'tamanho', 'cor', 'ean', 'custo', 'preco', 'ncm', 'cnpj') + ['quantidade' => (int) $quantidade];
        }

        // Código de barras que já está em outra peça da loja.
        if ($eans) {
            $usados = Variacao::query()->where('ativa', true)->whereIn('ean', array_keys($eans))->with('produto:id,nome')->get();
            foreach ($usados as $v) {
                $existe = collect($linhas)->first(fn ($l) => $l['ean'] === $v->ean);
                if ($existe && mb_strtolower($existe['nome']) !== mb_strtolower($v->produto->nome)) {
                    $erros[] = "Linha {$existe['linha']}: o código de barras {$v->ean} já é de {$v->produto->nome}.";
                }
            }
        }

        $produtos = collect($linhas)->map(fn ($l) => mb_strtolower($l['categoria'].'|'.$l['nome']))->unique()->count();
        $categoriasNovas = collect($linhas)->pluck('categoria')->unique(fn ($c) => mb_strtolower($c))
            ->reject(fn ($c) => Categoria::query()->whereRaw('LOWER(nome) = ?', [mb_strtolower($c)])->exists())->values();

        return [
            'linhas' => $linhas,
            'erros' => $erros,
            'resumo' => [
                'linhas' => count($tabela),
                'produtos' => $produtos,
                'variacoes' => count($linhas),
                'pecas' => array_sum(array_column($linhas, 'quantidade')),
                'categoriasNovas' => $categoriasNovas->count(),
            ],
            'categoriasNovas' => $categoriasNovas->all(),
        ];
    }

    /**
     * Grava tudo numa transação: categorias, fornecedores, produtos, variações
     * e uma entrada de estoque "Carga inicial".
     *
     * @return array{produtos: int, variacoes: int, pecas: int}
     */
    public function importar(string $conteudo, int $usuarioId): array
    {
        $conferido = $this->conferir($conteudo);
        if ($conferido['erros'] !== []) {
            throw new \RuntimeException('A planilha tem erros. Corrija e envie de novo.');
        }

        return DB::transaction(function () use ($conferido, $usuarioId) {
            $categorias = [];
            $fornecedores = [];
            $produtos = [];
            $entrada = [];
            $novos = 0;

            foreach ($conferido['linhas'] as $l) {
                $chaveCat = mb_strtolower($l['categoria']);
                $categoria = $categorias[$chaveCat] ??= Categoria::query()->whereRaw('LOWER(nome) = ?', [$chaveCat])->first()
                    ?? Categoria::create(['nome' => $l['categoria'], 'atributo1' => 'Tamanho', 'atributo2' => 'Cor']);

                $fornecedorId = null;
                if ($l['cnpj']) {
                    $fornecedorId = ($fornecedores[$l['cnpj']] ??= Fornecedor::query()->firstOrCreate(
                        ['cnpj' => $l['cnpj']],
                        ['razao_social' => 'Fornecedor '.Documento::formatarCnpj($l['cnpj'])],
                    ))->id;
                }

                $chaveProduto = $categoria->id.'|'.mb_strtolower($l['nome']);
                if (! isset($produtos[$chaveProduto])) {
                    $produto = Produto::query()->where('categoria_id', $categoria->id)->whereRaw('LOWER(nome) = ?', [mb_strtolower($l['nome'])])->first();
                    if (! $produto) {
                        $produto = Produto::create([
                            'nome' => $l['nome'],
                            'categoria_id' => $categoria->id,
                            'fornecedor_id' => $fornecedorId,
                            'ncm' => $l['ncm'] ?: null,
                            'preco_custo' => $l['custo'] ?? 0,
                            'preco_venda' => $l['preco'],
                        ]);
                        $novos++;
                    }
                    $produtos[$chaveProduto] = $produto;
                }
                $produto = $produtos[$chaveProduto];
                $produto->fill(['preco_venda' => $l['preco']] + ($l['custo'] !== null ? ['preco_custo' => $l['custo']] : []))->save();

                $variacao = $produto->variacoes()->get()->first(fn (Variacao $v) => mb_strtolower((string) $v->valor1) === mb_strtolower((string) $l['tamanho'])
                    && mb_strtolower((string) $v->valor2) === mb_strtolower((string) $l['cor']))
                    ?? $produto->variacoes()->create(['valor1' => $l['tamanho'], 'valor2' => $l['cor']]);
                $variacao->fill(['ativa' => true] + ($l['ean'] !== '' ? ['ean' => $l['ean']] : []))->save();

                if ($l['quantidade'] > 0) {
                    $entrada[] = ['variacao_id' => $variacao->id, 'quantidade' => $l['quantidade'], 'custo_unitario' => $l['custo'] !== null ? (float) $l['custo'] : null];
                }
            }

            if ($entrada) {
                $this->registrarEntrada->executar($entrada, observacao: 'Carga inicial (planilha)', usuarioId: $usuarioId);
            }

            return ['produtos' => $novos, 'variacoes' => count($conferido['linhas']), 'pecas' => $conferido['resumo']['pecas']];
        });
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function lerCsv(string $conteudo): array
    {
        $conteudo = preg_replace('/^\xEF\xBB\xBF/', '', $conteudo); // BOM
        if (! mb_check_encoding($conteudo, 'UTF-8')) {
            $conteudo = mb_convert_encoding($conteudo, 'UTF-8', 'Windows-1252');
        }

        $linhas = preg_split('/\r\n|\n|\r/', trim($conteudo));
        if (count($linhas) < 2) {
            return [];
        }

        $separador = substr_count($linhas[0], ';') >= substr_count($linhas[0], ',') ? ';' : ',';
        $titulos = array_map(fn ($t) => $this->coluna($t), str_getcsv($linhas[0], $separador, '"', ''));

        $tabela = [];
        foreach (array_slice($linhas, 1) as $bruta) {
            if (trim(str_replace($separador, '', $bruta)) === '') {
                continue; // linha em branco
            }
            $valores = str_getcsv($bruta, $separador, '"', '');
            $registro = [];
            foreach ($titulos as $i => $t) {
                if ($t !== null) {
                    $registro[$t] = trim($valores[$i] ?? '');
                }
            }
            $tabela[] = $registro;
        }

        return $tabela;
    }

    private function coluna(string $titulo): ?string
    {
        $t = mb_strtolower(trim($titulo));
        $t = strtr($t, ['á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c']);
        $t = preg_replace('/\s+/', ' ', $t);

        if (in_array(str_replace(' ', '_', $t), self::COLUNAS, true)) {
            return str_replace(' ', '_', $t);
        }

        return self::APELIDOS[$t] ?? null;
    }
}
