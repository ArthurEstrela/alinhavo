<?php

namespace App\Http\Controllers\Vitrine;

use App\Http\Controllers\Controller;
use App\Models\Loja;
use App\Site\Catalogo;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Para o Google: sitemap.xml e robots.txt de cada loja. */
class SeoController extends Controller
{
    public function sitemap(Request $request): Response
    {
        /** @var Loja $loja */
        $loja = $request->attributes->get('loja');
        $catalogo = new Catalogo($loja);
        $base = $loja->urlSite();

        $urls = [['loc' => $base.'/', 'lastmod' => null]];
        foreach ($catalogo->menu() as $grupo) {
            $urls[] = ['loc' => $base.'/c/'.$grupo['slug'], 'lastmod' => null];
            foreach ($grupo['filhas'] as $filha) {
                $urls[] = ['loc' => $base.'/c/'.$filha['slug'], 'lastmod' => null];
            }
        }
        $catalogo->produtos()->reorder()->select(['produtos.id', 'slug', 'produtos.updated_at'])->without(['fotos', 'variacoes', 'categoria'])
            ->orderBy('produtos.id')->limit(5000)->get()
            ->each(function ($p) use (&$urls, $base) {
                $urls[] = ['loc' => $base.'/p/'.$p->slug, 'lastmod' => $p->updated_at?->toDateString()];
            });

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $u) {
            $xml .= '  <url><loc>'.e($u['loc']).'</loc>'.($u['lastmod'] ? '<lastmod>'.$u['lastmod'].'</lastmod>' : '')."</url>\n";
        }

        return response($xml.'</urlset>', 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(Request $request): Response
    {
        /** @var Loja $loja */
        $loja = $request->attributes->get('loja');

        $texto = $loja->site_ativo
            ? "User-agent: *\nDisallow: /sacola\nDisallow: /finalizar\nDisallow: /pedido/\nDisallow: /conta\nDisallow: /busca\n\nSitemap: {$loja->urlSite()}/sitemap.xml\n"
            : "User-agent: *\nDisallow: /\n";

        return response($texto, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
