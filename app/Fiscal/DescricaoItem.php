<?php

namespace App\Fiscal;

/**
 * Tenta separar nome, tamanho e cor da descrição que o fornecedor põe na nota.
 *
 * "CAMISETA BASICA ALGODAO PRETA M"  → Camiseta Básica Algodão · M · Preta
 * "CALCA JEANS FEM SKINNY AZUL 38"   → Calça Jeans Feminina Skinny · 38 · Azul
 *
 * É só uma sugestão: na conferência a pessoa corrige o que vier errado.
 */
class DescricaoItem
{
    private const TAMANHOS = ['RN', 'PP', 'P', 'M', 'G', 'GG', 'XG', 'XGG', 'EG', 'EGG', 'G1', 'G2', 'G3', 'G4', 'U', 'UN', 'UNICO', 'ÚNICO'];

    private const CORES = [
        'PRETO', 'PRETA', 'BRANCO', 'BRANCA', 'AZUL', 'VERMELHO', 'VERMELHA', 'ROSA', 'PINK', 'VERDE', 'AMARELO', 'AMARELA',
        'CINZA', 'BEGE', 'MARROM', 'CARAMELO', 'NUDE', 'VINHO', 'BORDO', 'LILAS', 'ROXO', 'ROXA', 'LARANJA', 'OFF', 'DOURADO',
        'DOURADA', 'PRATA', 'PRATEADO', 'PRATEADA', 'ESTAMPADO', 'ESTAMPADA', 'CORAL', 'MOSTARDA', 'TERRACOTA', 'CREME',
        'GRAFITE', 'CHUMBO', 'FUCSIA', 'SALMAO', 'MARINHO', 'CAQUI', 'KAKI', 'TIFFANY', 'MULTICOLOR', 'COLORIDO', 'COLORIDA',
    ];

    private const MODIFICADORES_COR = ['CLARO', 'CLARA', 'ESCURO', 'ESCURA', 'MARINHO', 'BEBE', 'MESCLA', 'MILITAR', 'AGUA', 'ROYAL', 'WHITE', 'CLARINHO', 'NEON'];

    /** Abreviações comuns e palavras que perdem o acento no XML. */
    private const PALAVRAS = [
        'FEM' => 'Feminina', 'FEMININA' => 'Feminina', 'FEMININO' => 'Feminino', 'MASC' => 'Masculina', 'MASCULINA' => 'Masculina',
        'MASCULINO' => 'Masculino', 'INF' => 'Infantil', 'CALCA' => 'Calça', 'BASICA' => 'Básica', 'BASICO' => 'Básico',
        'ALGODAO' => 'Algodão', 'CORACAO' => 'Coração', 'MACACAO' => 'Macacão', 'CAMISAO' => 'Camisão', 'SANDALIA' => 'Sandália',
        'TENIS' => 'Tênis', 'CALCADO' => 'Calçado', 'MANGA' => 'Manga', 'BIQUINI' => 'Biquíni', 'SUTIA' => 'Sutiã', 'CALCINHA' => 'Calcinha',
        'CETIM' => 'Cetim', 'LINHO' => 'Linho', 'VISCOSE' => 'Viscose', 'MOLETOM' => 'Moletom', 'BLUSAO' => 'Blusão', 'CROPPED' => 'Cropped',
    ];

    private const MINUSCULAS = ['DE', 'DA', 'DO', 'DAS', 'DOS', 'E', 'COM', 'SEM', 'EM', 'P/', 'C/'];

    /**
     * @return array{nome: string, tamanho: ?string, cor: ?string}
     */
    public static function sugerir(string $descricao): array
    {
        $texto = mb_strtoupper(trim(preg_replace('/\s+/', ' ', $descricao)));
        // "TAM 38", "TAM.M", "T: G" viram só o tamanho no fim.
        $texto = preg_replace('/\b(?:TAMANHO|TAM|TM|T)(?:\s*[.:\-]\s*|\s+)(\S+)/u', ' $1', $texto);
        $palavras = array_values(array_filter(explode(' ', $texto), fn ($p) => $p !== '' && $p !== '-'));

        $tamanho = null;
        if ($palavras !== [] && self::eTamanho(end($palavras))) {
            $tamanho = array_pop($palavras);
            $tamanho = $tamanho === 'UNICO' || $tamanho === 'ÚNICO' || $tamanho === 'UN' ? 'Único' : $tamanho;
        }

        $cor = null;
        foreach ($palavras as $i => $p) {
            if (in_array($p, self::CORES, true) && $i > 0) {
                $fim = $i;
                while (isset($palavras[$fim + 1]) && in_array($palavras[$fim + 1], self::MODIFICADORES_COR, true)) {
                    $fim++;
                }
                $cor = self::capitalizar(array_slice($palavras, $i, $fim - $i + 1));
                array_splice($palavras, $i, $fim - $i + 1);
                break;
            }
        }

        return [
            'nome' => self::capitalizar($palavras) ?: self::capitalizar(explode(' ', $texto)),
            'tamanho' => $tamanho,
            'cor' => $cor,
        ];
    }

    private static function eTamanho(string $p): bool
    {
        if (in_array($p, self::TAMANHOS, true)) {
            return true;
        }

        // Numeração de calçado e calça (1 a 60), inclusive "33/34".
        return (bool) preg_match('/^(\d{1,2})(\/\d{1,2})?$/', $p, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 60;
    }

    /**
     * @param  array<int, string>  $palavras
     */
    private static function capitalizar(array $palavras): string
    {
        $saida = [];
        foreach (array_values($palavras) as $i => $p) {
            $saida[] = self::PALAVRAS[$p]
                ?? ($i > 0 && in_array($p, self::MINUSCULAS, true) ? mb_strtolower($p) : mb_convert_case(mb_strtolower($p), MB_CASE_TITLE));
        }

        return trim(implode(' ', $saida));
    }
}
