<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Uma página do Inertia que importa código (não só tipos) de outra página some
 * do manifest do Vite no build de produção e dá erro 500. Aconteceu na lista de
 * notas; este teste impede que volte.
 */
class PaginasTest extends TestCase
{
    public function test_pagina_nao_importa_codigo_de_outra_pagina(): void
    {
        $raiz = dirname(__DIR__, 2).'/resources/js/pages';
        $problemas = [];

        $arquivos = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($raiz));
        foreach ($arquivos as $arquivo) {
            if ($arquivo->getExtension() !== 'tsx') {
                continue;
            }

            preg_match_all("/^import\s+(?!type\b)(.+?)\s+from\s+'(\.{1,2}\/[^']+|@\/pages\/[^']+)';/m", file_get_contents($arquivo->getPathname()), $m, PREG_SET_ORDER);
            foreach ($m as [$linha, $nomes]) {
                // import { type X } só com tipos é apagado no build: pode.
                $soTipos = false;
                if (preg_match('/^\{(.+)\}$/s', trim($nomes), $chaves)) {
                    $itens = array_filter(array_map('trim', explode(',', $chaves[1])));
                    $soTipos = $itens !== [] && count(array_filter($itens, fn ($n) => ! str_starts_with($n, 'type '))) === 0;
                }
                if (! $soTipos) {
                    $problemas[] = str_replace($raiz.'/', '', $arquivo->getPathname()).': '.$linha;
                }
            }
        }

        $this->assertSame([], $problemas, "Mova o código compartilhado para resources/js/lib ou components:\n".implode("\n", $problemas));
    }
}
