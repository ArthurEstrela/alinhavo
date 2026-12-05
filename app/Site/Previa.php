<?php

namespace App\Site;

use App\Models\Loja;

/** Link de pré-visualização do site ainda desligado (vale 2 horas). */
class Previa
{
    public static function url(Loja $loja): string
    {
        $expira = now()->addHours(2)->timestamp;

        return $loja->urlSite().'/?previa='.$expira.'.'.self::assinatura($loja->id, $expira);
    }

    public static function valida(Loja $loja, ?string $token): bool
    {
        if (! is_string($token) || ! str_contains($token, '.')) {
            return false;
        }
        [$expira, $assinatura] = explode('.', $token, 2);

        return ctype_digit($expira) && (int) $expira > now()->timestamp
            && hash_equals(self::assinatura($loja->id, (int) $expira), $assinatura);
    }

    private static function assinatura(int $loja, int $expira): string
    {
        return hash_hmac('sha256', "previa|{$loja}|{$expira}", (string) config('app.key'));
    }
}
