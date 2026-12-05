<?php

namespace App\Http\Controllers;

use App\Models\Loja;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * O Caddy pergunta aqui antes de pedir um certificado HTTPS (on_demand_tls).
 * Só responde 200 para o endereço do sistema e para sites de lojas que existem.
 */
class CaddyController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $dominio = Str::lower(trim((string) $request->query('domain')));
        $sistema = parse_url((string) config('app.url'), PHP_URL_HOST);
        $sites = Str::lower((string) config('alinhavo.site.dominio'));

        $permitido = match (true) {
            $dominio === '' => false,
            $dominio === $sistema => true,
            str_ends_with($dominio, '.'.$sites) => ! str_contains($slug = substr($dominio, 0, -strlen('.'.$sites)), '.')
                && Loja::where('slug', $slug)->where('ativa', true)->exists(),
            default => Loja::where('dominio_proprio', preg_replace('/^www\./', '', $dominio))->where('ativa', true)->exists(),
        };

        return response($permitido ? 'ok' : 'não', $permitido ? 200 : 404);
    }
}
