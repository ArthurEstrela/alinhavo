<?php

namespace App\Http\Middleware;

use App\Models\Loja;
use App\Site\Previa;
use App\Site\Sacola;
use App\Site\Tema;
use App\Support\LojaAtual;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Descobre de qual loja é o site pelo endereço: {slug}.{dominio dos sites} ou o domínio
 * próprio da loja. Site desligado só abre com o link de pré-visualização.
 */
class ResolverLojaDaVitrine
{
    public function __construct(private LojaAtual $lojaAtual) {}

    public function handle(Request $request, Closure $next): Response
    {
        $loja = $this->lojaDoHost(Str::lower($request->getHost()));
        abort_if($loja === null || ! $loja->ativa, 404);

        if (! $loja->site_ativo) {
            if (Previa::valida($loja, $request->query('previa'))) {
                $request->session()->put('previa_loja', $loja->id);
            }
            abort_unless($request->session()->get('previa_loja') === $loja->id, 404);
        }

        $this->lojaAtual->definir($loja->id);
        $request->attributes->set('loja', $loja);

        $config = Tema::config($loja);
        View::share([
            'loja' => $loja,
            'site' => $config,
            'tema' => Tema::variaveis($config),
            'urlFontes' => Tema::urlFontes($config),
            'previa' => ! $loja->site_ativo,
            'qtdSacola' => (new Sacola($request->session(), $loja))->quantidadeTotal(),
        ]);

        return $next($request);
    }

    private function lojaDoHost(string $host): ?Loja
    {
        $dominio = Str::lower((string) config('alinhavo.site.dominio'));

        if (str_ends_with($host, '.'.$dominio)) {
            $slug = substr($host, 0, -strlen('.'.$dominio));

            return str_contains($slug, '.') ? null : Loja::where('slug', $slug)->first();
        }

        return Loja::where('dominio_proprio', preg_replace('/^www\./', '', $host))->first();
    }
}
