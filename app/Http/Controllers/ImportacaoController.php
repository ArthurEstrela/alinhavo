<?php

namespace App\Http\Controllers;

use App\Importacao\PlanilhaProdutos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Carga inicial de produtos e estoque por planilha (implantação).
 * Primeiro confere e mostra; só grava quando a pessoa confirma.
 */
class ImportacaoController extends Controller
{
    public function create(Request $request, PlanilhaProdutos $planilha): Response
    {
        $arquivo = $request->query('arquivo');
        $guardado = is_string($arquivo) ? Cache::get($this->chave($request, $arquivo)) : null;

        $conferido = $guardado ? $planilha->conferir($guardado['conteudo']) : null;

        return Inertia::render('produtos/importar', [
            'arquivo' => $guardado ? $arquivo : null,
            'nomeArquivo' => $guardado['nome'] ?? null,
            'conferencia' => $conferido ? [
                'erros' => $conferido['erros'],
                'resumo' => $conferido['resumo'],
                'categoriasNovas' => $conferido['categoriasNovas'] ?? [],
                'amostra' => array_slice($conferido['linhas'], 0, 12),
            ] : null,
            'colunas' => PlanilhaProdutos::COLUNAS,
        ]);
    }

    public function conferir(Request $request): RedirectResponse
    {
        $request->validate([
            'planilha' => ['required', 'file', 'max:5120'],
        ], [
            'planilha.required' => 'Escolha a planilha.',
            'planilha.max' => 'A planilha passa de 5 MB.',
        ]);

        $conteudo = (string) file_get_contents($request->file('planilha')->getRealPath());

        // .xlsx é um zip ("PK"); .xls antigo começa com D0 CF. Os dois precisam virar CSV antes.
        if (str_starts_with($conteudo, 'PK') || str_starts_with($conteudo, "\xD0\xCF\x11\xE0")) {
            return back()->withErrors(['planilha' => 'Esse é o arquivo do Excel. Salve como CSV (Arquivo › Salvar como › CSV separado por ponto e vírgula) e envie de novo.']);
        }

        $token = Str::random(24);
        Cache::put($this->chave($request, $token), [
            'conteudo' => $conteudo,
            'nome' => $request->file('planilha')->getClientOriginalName(),
        ], now()->addMinutes(30));

        return to_route('importacao.create', ['arquivo' => $token]);
    }

    public function importar(Request $request, PlanilhaProdutos $planilha): RedirectResponse
    {
        $token = (string) $request->input('arquivo');
        $guardado = Cache::pull($this->chave($request, $token));

        if (! $guardado) {
            return to_route('importacao.create')->withErrors(['planilha' => 'A conferência expirou. Envie a planilha de novo.']);
        }

        try {
            $r = $planilha->importar($guardado['conteudo'], $request->user()->id);
        } catch (\RuntimeException $e) {
            return to_route('importacao.create')->withErrors(['planilha' => $e->getMessage()]);
        }

        return to_route('produtos.index')->with('sucesso', "Planilha importada: {$r['produtos']} produtos novos, {$r['variacoes']} tamanhos/cores e {$r['pecas']} peças no estoque.");
    }

    public function modelo(): StreamedResponse
    {
        return response()->streamDownload(function () {
            // Separado por ponto e vírgula e com BOM: abre direto no Excel em português.
            echo "\xEF\xBB\xBF".implode(';', PlanilhaProdutos::COLUNAS)."\r\n";
            echo "Camiseta básica algodão;Masculino › Camisetas;M;Preta;7891000001011;24,90;49,90;5;61091000;12.345.678/0001-95\r\n";
            echo "Camiseta básica algodão;Masculino › Camisetas;G;Preta;;24,90;49,90;3;61091000;12.345.678/0001-95\r\n";
            echo "Brinco de pérola;Semijoias;;Dourado;;12,45;24,90;10;;\r\n";
        }, 'modelo-produtos-alinhavo.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function chave(Request $request, string $token): string
    {
        return "importacao:{$request->user()->loja_id}:{$request->user()->id}:{$token}";
    }
}
