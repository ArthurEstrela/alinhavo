<?php

namespace App\Site;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;

/**
 * Guarda as imagens do site em WebP, em vários tamanhos: base-400.webp, base-800.webp...
 * O celular baixa a pequena; a página do produto, a grande.
 */
class Imagens
{
    public const TAMANHOS = [400, 800, 1600];

    public static function disco(): string
    {
        return (string) config('alinhavo.site.disco_imagens', 'public');
    }

    /**
     * @param  array<int, int>  $tamanhos
     * @return array{caminho: string, largura: int, altura: int}
     */
    public static function guardar(UploadedFile $arquivo, string $pasta, array $tamanhos = self::TAMANHOS): array
    {
        $gerente = ImageManager::gd();
        $base = trim($pasta, '/').'/'.Str::lower(Str::random(20));
        $original = $gerente->read($arquivo->getRealPath());
        $largura = $original->width();
        $altura = $original->height();

        foreach ($tamanhos as $tamanho) {
            $copia = clone $original;
            $copia->scaleDown(width: $tamanho);
            Storage::disk(self::disco())->put("{$base}-{$tamanho}.webp", (string) $copia->toWebp(82), 'public');
        }

        return ['caminho' => $base, 'largura' => $largura, 'altura' => $altura];
    }

    public static function apagar(string $base): void
    {
        Storage::disk(self::disco())->delete(array_map(fn ($t) => "{$base}-{$t}.webp", [...self::TAMANHOS, 600]));
    }

    public static function url(string $base, int $tamanho): string
    {
        $arquivo = "{$base}-{$tamanho}.webp";

        // No disco local, endereço relativo: funciona igual no sistema e no domínio de cada loja.
        return self::disco() === 'public' ? '/storage/'.$arquivo : Storage::disk(self::disco())->url($arquivo);
    }
}
