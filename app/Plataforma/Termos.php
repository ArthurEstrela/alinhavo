<?php

namespace App\Plataforma;

use App\Models\Loja;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Termos de Uso e Política de Privacidade: texto, versão e aceite. */
class Termos
{
    public const DOCUMENTOS = [
        'termos' => ['arquivo' => 'termos-de-uso.md', 'titulo' => 'Termos de Uso'],
        'privacidade' => ['arquivo' => 'politica-de-privacidade.md', 'titulo' => 'Política de Privacidade'],
    ];

    public function versao(): string
    {
        return (string) config('alinhavo.termos.versao');
    }

    /** Falta preencher os dados da empresa no .env (o texto sai com "a definir"). */
    public function rascunho(): bool
    {
        return collect(['empresa', 'cnpj', 'email', 'foro'])->contains(fn ($c) => blank(config("alinhavo.termos.{$c}")));
    }

    public function html(string $documento): string
    {
        $texto = file_get_contents(resource_path('legal/'.self::DOCUMENTOS[$documento]['arquivo']));
        $valor = fn (string $c) => e(config("alinhavo.termos.{$c}") ?: '[a definir]');

        $texto = strtr($texto, [
            '{{versao}}' => e($this->versao()),
            '{{empresa}}' => $valor('empresa'),
            '{{cnpj}}' => $valor('cnpj'),
            '{{email}}' => $valor('email'),
            '{{foro}}' => $valor('foro'),
            '{{carencia}}' => (string) config('alinhavo.cobranca.carencia'),
        ]);

        return Str::markdown($texto, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    public function lojaAceitou(Loja $loja): bool
    {
        return $loja->termos_versao === $this->versao();
    }

    public function registrarAceite(Loja $loja, ?User $usuario, ?string $ip, ?string $navegador): void
    {
        DB::transaction(function () use ($loja, $usuario, $ip, $navegador) {
            DB::table('aceites_termos')->insert([
                'loja_id' => $loja->id,
                'user_id' => $usuario?->id,
                'versao' => $this->versao(),
                'ip' => $ip,
                'navegador' => $navegador ? mb_substr($navegador, 0, 255) : null,
                'created_at' => now(),
            ]);
            $loja->forceFill(['termos_versao' => $this->versao()])->save();
        });
    }
}
