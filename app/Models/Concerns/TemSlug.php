<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Endereço amigável no site (/p/camiseta-basica). Gerado do nome na primeira vez e
 * depois mantido, para não quebrar links e o Google. Único dentro da loja.
 */
trait TemSlug
{
    public static function bootTemSlug(): void
    {
        // "creating" (e não "saving"): o loja_id já foi preenchido por PertenceALoja.
        $gerar = function (Model $model) {
            if (blank($model->getAttribute('slug'))) {
                $model->setAttribute('slug', static::slugLivre($model));
            }
        };
        static::creating($gerar);
        static::updating($gerar);
    }

    private static function slugLivre(Model $model): string
    {
        $base = Str::slug(str_replace('›', ' ', (string) $model->getAttribute('nome'))) ?: 'item';
        $base = Str::limit($base, 80, '');
        $slug = $base;
        $n = 2;

        while (static::query()->withoutGlobalScopes()
            ->where('loja_id', $model->getAttribute('loja_id'))
            ->where('slug', $slug)
            ->when($model->exists, fn ($q) => $q->whereKeyNot($model->getKey()))
            ->exists()) {
            $slug = "{$base}-{$n}";
            $n++;
        }

        return $slug;
    }
}
