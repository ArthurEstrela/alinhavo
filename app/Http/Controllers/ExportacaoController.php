<?php

namespace App\Http\Controllers;

use App\Support\LojaAtual;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Portabilidade (Termos, item 6): todos os dados da loja num .zip com planilhas CSV
 * (abrem no Excel) e os XML das notas fiscais.
 */
class ExportacaoController extends Controller
{
    public function __invoke(LojaAtual $lojaAtual): BinaryFileResponse
    {
        $loja = $lojaAtual->id();
        $caminho = tempnam(sys_get_temp_dir(), 'alinhavo-exportacao-');
        $zip = new ZipArchive;
        $zip->open($caminho, ZipArchive::OVERWRITE);

        $zip->addFromString('produtos.csv', $this->csv(
            ['Código', 'Produto', 'Categoria', 'Fornecedor', 'NCM', 'Custo', 'Venda', 'Variação 1', 'Variação 2', 'EAN', 'Código de barras interno', 'Estoque', 'Ativo'],
            DB::table('variacoes as v')->join('produtos as p', 'p.id', '=', 'v.produto_id')
                ->join('categorias as c', 'c.id', '=', 'p.categoria_id')
                ->leftJoin('fornecedores as f', 'f.id', '=', 'p.fornecedor_id')
                ->where('p.loja_id', $loja)->orderBy('p.codigo')->orderBy('v.id')
                ->get(['p.codigo', 'p.nome', 'c.nome as categoria', 'f.razao_social', 'p.ncm', 'p.preco_custo', 'p.preco_venda', 'v.valor1', 'v.valor2', 'v.ean', 'v.codigo_barras', 'v.quantidade', 'p.ativo'])
                ->map(fn ($r) => [$r->codigo, $r->nome, $r->categoria, $r->razao_social, $r->ncm, $this->num($r->preco_custo), $this->num($r->preco_venda), $r->valor1, $r->valor2, $r->ean, $r->codigo_barras, $r->quantidade, $r->ativo ? 'sim' : 'não']),
        ));

        $zip->addFromString('clientes.csv', $this->csv(
            ['Nome', 'CPF', 'Telefone', 'E-mail', 'Cadastrado em'],
            DB::table('clientes')->where('loja_id', $loja)->whereNull('anonimizado_em')->orderBy('nome')
                ->get(['nome', 'cpf', 'telefone', 'email', 'created_at'])
                ->map(fn ($r) => [$r->nome, $r->cpf, $r->telefone, $r->email, $r->created_at]),
        ));

        $zip->addFromString('fornecedores.csv', $this->csv(
            ['CNPJ', 'Razão social', 'Nome fantasia', 'Telefone', 'E-mail'],
            DB::table('fornecedores')->where('loja_id', $loja)->orderBy('razao_social')
                ->get(['cnpj', 'razao_social', 'nome_fantasia', 'telefone', 'email'])
                ->map(fn ($r) => [$r->cnpj, $r->razao_social, $r->nome_fantasia, $r->telefone, $r->email]),
        ));

        $zip->addFromString('vendas.csv', $this->csv(
            ['Número', 'Data', 'Canal', 'Situação', 'Cliente', 'Vendedor', 'Subtotal', 'Desconto', 'Total'],
            DB::table('vendas as v')->leftJoin('clientes as c', 'c.id', '=', 'v.cliente_id')->leftJoin('users as u', 'u.id', '=', 'v.vendedor_id') // venda do site não tem vendedor
                ->where('v.loja_id', $loja)->orderBy('v.numero')
                ->get(['v.numero', 'v.created_at', 'v.canal', 'v.situacao', 'c.nome as cliente', 'u.name as vendedor', 'v.subtotal', 'v.desconto', 'v.total'])
                ->map(fn ($r) => [$r->numero, $r->created_at, $r->canal, $r->situacao, $r->cliente, $r->vendedor, $this->num($r->subtotal), $this->num($r->desconto), $this->num($r->total)]),
        ));

        $zip->addFromString('vendas_itens.csv', $this->csv(
            ['Venda', 'Código', 'Produto', 'Variação 1', 'Variação 2', 'Quantidade', 'Preço', 'Total'],
            DB::table('venda_itens as i')->join('vendas as v', 'v.id', '=', 'i.venda_id')
                ->join('variacoes as va', 'va.id', '=', 'i.variacao_id')->join('produtos as p', 'p.id', '=', 'va.produto_id')
                ->where('v.loja_id', $loja)->orderBy('v.numero')->orderBy('i.id')
                ->get(['v.numero', 'p.codigo', 'p.nome', 'va.valor1', 'va.valor2', 'i.quantidade', 'i.preco_unitario', 'i.total'])
                ->map(fn ($r) => [$r->numero, $r->codigo, $r->nome, $r->valor1, $r->valor2, $r->quantidade, $this->num($r->preco_unitario), $this->num($r->total)]),
        ));

        $zip->addFromString('caixas.csv', $this->csv(
            ['Caixa', 'Abertura', 'Aberto por', 'Troco inicial', 'Fechamento', 'Fechado por', 'Dinheiro esperado', 'Dinheiro contado', 'Diferença'],
            DB::table('caixas as c')->join('users as a', 'a.id', '=', 'c.aberto_por')->leftJoin('users as f', 'f.id', '=', 'c.fechado_por')
                ->where('c.loja_id', $loja)->orderBy('c.numero')
                ->get(['c.numero', 'c.aberto_em', 'a.name as abriu', 'c.troco_inicial', 'c.fechado_em', 'f.name as fechou', 'c.esperado', 'c.contado', 'c.diferenca_dinheiro'])
                ->map(fn ($r) => [$r->numero, $r->aberto_em, $r->abriu, $this->num($r->troco_inicial), $r->fechado_em, $r->fechou,
                    $this->num(json_decode((string) $r->esperado, true)['dinheiro'] ?? null), $this->num(json_decode((string) $r->contado, true)['dinheiro'] ?? null),
                    $this->num($r->diferenca_dinheiro)]),
        ));

        $zip->addFromString('caixas_movimentos.csv', $this->csv(
            ['Caixa', 'Data', 'Tipo', 'Valor', 'Motivo', 'Usuário'],
            DB::table('caixa_movimentos as m')->join('caixas as c', 'c.id', '=', 'm.caixa_id')->join('users as u', 'u.id', '=', 'm.user_id')
                ->where('m.loja_id', $loja)->orderBy('m.id')
                ->get(['c.numero', 'm.created_at', 'm.tipo', 'm.valor', 'm.motivo', 'u.name'])
                ->map(fn ($r) => [$r->numero, $r->created_at, $r->tipo, $this->num($r->valor), $r->motivo, $r->name]),
        ));

        $zip->addFromString('trocas.csv', $this->csv(
            ['Troca', 'Data', 'Venda', 'Cliente', 'Motivo', 'Destino', 'Valor', 'Vale', 'Saldo do vale', 'Validade do vale'],
            DB::table('trocas as t')->join('vendas as v', 'v.id', '=', 't.venda_id')->leftJoin('clientes as c', 'c.id', '=', 't.cliente_id')
                ->leftJoin('vales as va', 'va.troca_id', '=', 't.id')
                ->where('t.loja_id', $loja)->orderBy('t.numero')
                ->get(['t.numero', 't.created_at', 'v.numero as venda', 'c.nome', 't.motivo', 't.destino', 't.valor', 'va.codigo', 'va.saldo', 'va.validade'])
                ->map(fn ($r) => [$r->numero, $r->created_at, $r->venda, $r->nome, $r->motivo, $r->destino, $this->num($r->valor), $r->codigo, $this->num($r->saldo), $r->validade]),
        ));

        DB::table('notas_consumidor')->where('loja_id', $loja)->whereNotNull('xml')->whereNotNull('chave')
            ->orderBy('id')->select(['id', 'chave', 'xml'])
            ->chunkById(200, fn ($notas) => $notas->each(fn ($n) => $zip->addFromString("nfce/{$n->chave}.xml", $n->xml)));

        DB::table('notas_entrada')->where('loja_id', $loja)->orderBy('id')->select(['id', 'chave', 'xml'])
            ->chunkById(200, fn ($notas) => $notas->each(fn ($n) => $zip->addFromString("notas-de-entrada/{$n->chave}.xml", $n->xml)));

        $zip->close();

        return response()->download($caminho, 'alinhavo-dados-'.now()->format('Y-m-d').'.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    /**
     * Planilha no formato do Excel brasileiro: UTF-8 com BOM e ponto e vírgula.
     *
     * @param  array<int, string>  $cabecalho
     * @param  iterable<int, array<int, mixed>>  $linhas
     */
    private function csv(array $cabecalho, iterable $linhas): string
    {
        $f = fopen('php://temp', 'r+');
        fwrite($f, "\u{FEFF}");
        fputcsv($f, $cabecalho, ';', '"', '');
        foreach ($linhas as $linha) {
            fputcsv($f, array_map(fn ($v) => $v === null ? '' : (string) $v, $linha), ';', '"', '');
        }
        rewind($f);
        $conteudo = stream_get_contents($f);
        fclose($f);

        return $conteudo;
    }

    private function num(mixed $valor): string
    {
        return $valor === null ? '' : number_format((float) $valor, 2, ',', '');
    }
}
