<?php

namespace App\Http\Controllers;

use App\Models\Banner;
use App\Models\Loja;
use App\Models\Produto;
use App\Site\Imagens;
use App\Site\Previa;
use App\Site\Tema;
use App\Support\LojaAtual;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Configuração do site da loja (RF66, RF67): ligar, textos, aparência e banners. */
class ConfiguracaoSiteController extends Controller
{
    private function loja(LojaAtual $lojaAtual): Loja
    {
        return Loja::findOrFail($lojaAtual->id());
    }

    public function edit(LojaAtual $lojaAtual): Response
    {
        $loja = $this->loja($lojaAtual);
        $config = Tema::config($loja);

        return Inertia::render('site/geral', [
            'site' => [
                'ativo' => $loja->site_ativo,
                'url' => $loja->urlSite(),
                'previa' => Previa::url($loja),
                'faixa' => $config['faixa'],
                'sobre' => $config['sobre'],
                'trocas' => $config['trocas'],
                'whatsapp' => $config['whatsapp'],
                'instagram' => $config['instagram'],
                'mostrarEsgotados' => (bool) $config['mostrar_esgotados'],
                'estoqueSeguranca' => $loja->estoque_seguranca,
                'reservaPixMinutos' => $loja->reserva_pix_minutos,
                'plano' => $loja->plano->value,
            ],
            'semFotos' => Produto::where('ativo', true)->where('exibir_no_site', true)->doesntHave('fotos')->count(),
        ]);
    }

    public function update(Request $request, LojaAtual $lojaAtual): RedirectResponse
    {
        $loja = $this->loja($lojaAtual);
        $dados = $request->validate([
            'ativo' => ['boolean'],
            'faixa' => ['nullable', 'string', 'max:120'],
            'sobre' => ['nullable', 'string', 'max:3000'],
            'trocas' => ['nullable', 'string', 'max:5000'],
            'whatsapp' => ['nullable', 'string', 'regex:/^[\d\s()+-]{10,20}$/'],
            'instagram' => ['nullable', 'string', 'max:40', 'regex:/^@?[A-Za-z0-9._]+$/'],
            'mostrar_esgotados' => ['boolean'],
            'estoque_seguranca' => ['required', 'integer', 'min:0', 'max:50'],
            'reserva_pix_minutos' => ['required', 'integer', 'min:10', 'max:1440'],
        ], ['whatsapp.regex' => 'Informe o WhatsApp com DDD.', 'instagram.regex' => 'Só o nome de usuário, como @minhaloja.']);

        abort_if(($dados['ativo'] ?? false) && $loja->plano->value !== 'loja_fisica_site', 403, 'O site faz parte do plano Loja física + site.');

        $loja->update([
            'site_ativo' => $dados['ativo'] ?? false,
            'estoque_seguranca' => $dados['estoque_seguranca'],
            'reserva_pix_minutos' => $dados['reserva_pix_minutos'],
            'site_config' => [
                ...($loja->site_config ?? []),
                'faixa' => $dados['faixa'] ?? null,
                'sobre' => $dados['sobre'] ?? null,
                'trocas' => $dados['trocas'] ?? null,
                'whatsapp' => isset($dados['whatsapp']) ? preg_replace('/\D/', '', $dados['whatsapp']) : null,
                'instagram' => isset($dados['instagram']) ? ltrim($dados['instagram'], '@') : null,
                'mostrar_esgotados' => (bool) ($dados['mostrar_esgotados'] ?? false),
            ],
        ]);

        return back()->with('sucesso', $loja->site_ativo ? 'Site salvo e no ar.' : 'Configuração salva. O site está desligado.');
    }

    public function aparencia(LojaAtual $lojaAtual): Response
    {
        $loja = $this->loja($lojaAtual);
        $config = Tema::config($loja);

        return Inertia::render('site/aparencia', [
            'aparencia' => [
                'corPrimaria' => $config['cor_primaria'],
                'corDestaque' => $config['cor_destaque'],
                'corFundo' => $config['cor_fundo'],
                'fontes' => $config['fontes'],
                'logo' => $loja->site_logo ? Imagens::url($loja->site_logo, 600) : null,
            ],
            'fontes' => collect(Tema::FONTES)->map(fn ($f, $chave) => [
                'valor' => $chave, 'rotulo' => $f['rotulo'], 'titulo' => $f['titulo'], 'texto' => $f['texto'], 'url' => 'https://fonts.bunny.net/css?family='.$f['pesos'],
            ])->values(),
            'banners' => Banner::orderBy('ordem')->orderBy('id')->get()->map(fn (Banner $b) => [
                'id' => $b->id, 'url' => $b->url(800), 'titulo' => $b->titulo, 'subtitulo' => $b->subtitulo, 'link' => $b->link, 'ativo' => $b->ativo,
            ]),
            'loja' => ['nome' => $loja->nome, 'url' => $loja->site_ativo ? $loja->urlSite() : Previa::url($loja)],
        ]);
    }

    public function salvarAparencia(Request $request, LojaAtual $lojaAtual): RedirectResponse
    {
        $loja = $this->loja($lojaAtual);
        $cor = ['required', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $dados = $request->validate([
            'cor_primaria' => $cor,
            'cor_destaque' => $cor,
            'cor_fundo' => $cor,
            'fontes' => ['required', Rule::in(array_keys(Tema::FONTES))],
        ]);

        $loja->update(['site_config' => [...($loja->site_config ?? []), ...array_map(fn ($v) => is_string($v) ? strtolower($v) : $v, $dados)]]);

        return back()->with('sucesso', 'Aparência salva.');
    }

    public function logo(Request $request, LojaAtual $lojaAtual): RedirectResponse
    {
        $loja = $this->loja($lojaAtual);
        $request->validate(['logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120', 'dimensions:min_width=120']], [
            'logo.mimes' => 'Use PNG (de preferência com fundo transparente), JPG ou WebP.',
        ]);

        if ($loja->site_logo) {
            Imagens::apagar($loja->site_logo);
        }
        $loja->update(['site_logo' => Imagens::guardar($request->file('logo'), 'logos/'.$loja->id, [600])['caminho']]);

        return back()->with('sucesso', 'Logo atualizada.');
    }

    public function removerLogo(LojaAtual $lojaAtual): RedirectResponse
    {
        $loja = $this->loja($lojaAtual);
        if ($loja->site_logo) {
            Imagens::apagar($loja->site_logo);
            $loja->update(['site_logo' => null]);
        }

        return back()->with('sucesso', 'Logo removida: o site mostra o nome da loja.');
    }

    public function criarBanner(Request $request): RedirectResponse
    {
        $dados = $this->validarBanner($request, true);
        abort_if(Banner::count() >= 8, 422, 'No máximo 8 banners.');

        Banner::create([
            ...collect($dados)->except('imagem')->all(),
            'caminho' => Imagens::guardar($request->file('imagem'), 'banners/'.app(LojaAtual::class)->id(), [800, 1600])['caminho'],
            'ordem' => (int) Banner::max('ordem') + 1,
        ]);

        return back()->with('sucesso', 'Banner adicionado.');
    }

    public function atualizarBanner(Request $request, Banner $banner): RedirectResponse
    {
        $banner->update(collect($this->validarBanner($request, false))->except('imagem')->all());

        return back()->with('sucesso', 'Banner salvo.');
    }

    public function ordenarBanners(Request $request): RedirectResponse
    {
        foreach (array_values($request->validate(['ordem' => ['required', 'array'], 'ordem.*' => ['integer']])['ordem']) as $i => $id) {
            Banner::whereKey($id)->update(['ordem' => $i]);
        }

        return back();
    }

    public function apagarBanner(Banner $banner): RedirectResponse
    {
        Imagens::apagar($banner->caminho);
        $banner->delete();

        return back()->with('sucesso', 'Banner removido.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validarBanner(Request $request, bool $novo): array
    {
        return $request->validate([
            'imagem' => [$novo ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:12288', 'dimensions:min_width=1200'],
            'titulo' => ['nullable', 'string', 'max:80'],
            'subtitulo' => ['nullable', 'string', 'max:160'],
            // Só endereço do próprio site (/c/vestidos) ou http(s): nada de javascript:.
            'link' => ['nullable', 'string', 'max:255', 'regex:#^(/[^/]|/$|https?://)#i'],
            'ativo' => ['boolean'],
        ], [
            'imagem.dimensions' => 'O banner precisa ter pelo menos 1200 pixels de largura (o ideal é 2100 × 800).',
            'link.regex' => 'Use um endereço do site (como /c/vestidos) ou um link começando com https://.',
        ]);
    }
}
