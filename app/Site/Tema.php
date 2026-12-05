<?php

namespace App\Site;

use App\Models\Loja;

/**
 * Identidade visual do site (RF67): cores escolhidas pela loja com contraste garantido
 * (WCAG AA, 4,5:1 para texto) e um par de fontes pronto.
 */
class Tema
{
    public const PADRAO = [
        'cor_primaria' => '#1c1b19',
        'cor_destaque' => '#c6a15b',
        'cor_fundo' => '#faf8f4',
        'fontes' => 'classica',
        'faixa' => null,
        'sobre' => null,
        'trocas' => null,
        'whatsapp' => null,
        'instagram' => null,
        'mostrar_esgotados' => false,
    ];

    /** Pares de fontes (Bunny Fonts, sem rastreamento). */
    public const FONTES = [
        'classica' => ['rotulo' => 'Clássica', 'titulo' => 'Cormorant Garamond', 'texto' => 'Inter', 'pesos' => 'cormorant-garamond:500,600|inter:400,500,600'],
        'elegante' => ['rotulo' => 'Elegante', 'titulo' => 'Playfair Display', 'texto' => 'Lato', 'pesos' => 'playfair-display:500,600|lato:400,700'],
        'moderna' => ['rotulo' => 'Moderna', 'titulo' => 'Manrope', 'texto' => 'Manrope', 'pesos' => 'manrope:400,500,600,700,800'],
        'urbana' => ['rotulo' => 'Urbana', 'titulo' => 'Space Grotesk', 'texto' => 'Inter', 'pesos' => 'space-grotesk:500,600,700|inter:400,500,600'],
        'delicada' => ['rotulo' => 'Delicada', 'titulo' => 'Marcellus', 'texto' => 'Nunito Sans', 'pesos' => 'marcellus:400|nunito-sans:400,600,700'],
    ];

    /**
     * @return array<string, mixed>
     */
    public static function config(Loja $loja): array
    {
        return array_merge(self::PADRAO, array_intersect_key($loja->site_config ?? [], self::PADRAO));
    }

    /**
     * Variáveis CSS do site, já com as cores de texto calculadas.
     *
     * @return array<string, string>
     */
    public static function variaveis(array $config): array
    {
        $primaria = self::hex($config['cor_primaria'], self::PADRAO['cor_primaria']);
        $destaque = self::hex($config['cor_destaque'], self::PADRAO['cor_destaque']);
        $fundo = self::hex($config['cor_fundo'], self::PADRAO['cor_fundo']);
        $fontes = self::FONTES[$config['fontes']] ?? self::FONTES['classica'];

        $texto = self::textoSobre($fundo);

        return [
            '--cor-fundo' => $fundo,
            '--cor-texto' => $texto,
            '--cor-texto-suave' => self::misturar($texto, $fundo, 0.62),
            '--cor-borda' => self::misturar($texto, $fundo, 0.14),
            '--cor-superficie' => self::luminancia($fundo) > 0.5 ? self::misturar('#ffffff', $fundo, 0.7) : self::misturar('#ffffff', $fundo, 0.06),
            '--cor-primaria' => $primaria,
            '--cor-sobre-primaria' => self::textoSobre($primaria),
            '--cor-destaque' => $destaque,
            '--cor-sobre-destaque' => self::textoSobre($destaque),
            // Primária usada como texto/link sobre o fundo: escurece ou clareia até ter contraste.
            '--cor-link' => self::comContraste($primaria, $fundo),
            '--fonte-titulo' => "'{$fontes['titulo']}', Georgia, serif",
            '--fonte-texto' => "'{$fontes['texto']}', system-ui, sans-serif",
        ];
    }

    public static function urlFontes(array $config): string
    {
        $fontes = self::FONTES[$config['fontes']] ?? self::FONTES['classica'];

        return 'https://fonts.bunny.net/css?family='.$fontes['pesos'].'&display=swap';
    }

    /** Preto ou branco, o que tiver mais contraste com a cor. */
    public static function textoSobre(string $cor): string
    {
        return self::contraste($cor, '#ffffff') >= self::contraste($cor, '#1a1a1a') ? '#ffffff' : '#1a1a1a';
    }

    public static function contraste(string $a, string $b): float
    {
        $la = self::luminancia($a);
        $lb = self::luminancia($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    public static function comContraste(string $cor, string $fundo, float $minimo = 4.5): string
    {
        $alvo = self::luminancia($fundo) > 0.5 ? '#000000' : '#ffffff';
        for ($i = 0; $i <= 20 && self::contraste($cor, $fundo) < $minimo; $i++) {
            $cor = self::misturar($alvo, $cor, 0.12);
        }

        return $cor;
    }

    public static function luminancia(string $cor): float
    {
        [$r, $g, $b] = self::rgb($cor);
        $canal = function (int $c): float {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $canal($r) + 0.7152 * $canal($g) + 0.0722 * $canal($b);
    }

    /** Mistura $peso de $a em $b. */
    public static function misturar(string $a, string $b, float $peso): string
    {
        $ca = self::rgb($a);
        $cb = self::rgb($b);

        return sprintf('#%02x%02x%02x', ...array_map(fn ($i) => (int) round($ca[$i] * $peso + $cb[$i] * (1 - $peso)), [0, 1, 2]));
    }

    public static function hex(?string $cor, string $padrao): string
    {
        return is_string($cor) && preg_match('/^#[0-9a-fA-F]{6}$/', $cor) ? strtolower($cor) : $padrao;
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rgb(string $cor): array
    {
        $cor = ltrim($cor, '#');

        return [hexdec(substr($cor, 0, 2)), hexdec(substr($cor, 2, 2)), hexdec(substr($cor, 4, 2))];
    }
}
