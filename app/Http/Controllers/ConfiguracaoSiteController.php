<?php

namespace App\Http\Controllers;

use App\Models\Banner;
use App\Models\Loja;
use App\Models\Produto;
use App\Site\Frete\ConfigFrete;
use App\Site\Frete\MelhorEnvio;
use App\Site\Imagens;
use App\Site\Previa;
use App\Site\Tema;
use App\Support\LojaAtual;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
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
                'dominioProprio' => $loja->dominio_proprio,
                'enderecoPadrao' => $loja->slug.'.'.config('alinhavo.site.dominio'),
                'ipServidor' => config('alinhavo.site.ip_servidor'),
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

    public function pagamento(LojaAtual $lojaAtual): Response
    {
        $loja = $this->loja($lojaAtual);

        return Inertia::render('site/pagamento', [
            'config' => [
                'mpPublicKey' => $loja->mp_public_key,
                'temMpToken' => filled($loja->mp_access_token),
                'temMeToken' => filled($loja->me_token),
                'meSandbox' => $loja->me_sandbox,
                ...collect(ConfigFrete::de($loja))->mapWithKeys(fn ($v, $k) => [Str::camel($k) => $v])->all(),
                'parcelasMaximas' => $loja->parcelas_maximas,
                'webhook' => route('webhooks.mercadopago', $loja),
            ],
            'simulada' => config('alinhavo.site.integracoes') === 'simulada',
        ]);
    }

    public function salvarPagamento(Request $request, LojaAtual $lojaAtual): RedirectResponse
    {
        $loja = $this->loja($lojaAtual);
        $request->merge(['cep_origem' => preg_replace('/\D/', '', (string) $request->input('cep_origem')) ?: null]);
        $dados = $request->validate([
            'mp_access_token' => ['nullable', 'string', 'max:255', 'regex:/^(APP_USR|TEST)-[\w-]+$/'],
            'mp_public_key' => ['nullable', 'string', 'max:255', 'regex:/^(APP_USR|TEST)-[\w-]+$/'],
            'me_token' => ['nullable', 'string', 'max:2000'],
            'me_sandbox' => ['boolean'],
            'cep_origem' => ['nullable', 'digits:8'],
            'peso_gramas' => ['required', 'integer', 'min:10', 'max:30000'],
            'altura' => ['required', 'integer', 'min:1', 'max:100'],
            'largura' => ['required', 'integer', 'min:8', 'max:100'],
            'comprimento' => ['required', 'integer', 'min:13', 'max:100'],
            'prazo_manuseio' => ['required', 'integer', 'min:0', 'max:15'],
            'retirada' => ['boolean'],
            'retirada_texto' => ['nullable', 'string', 'max:200'],
            'gratis_acima' => ['nullable', 'numeric', 'min:0', 'max:99999'],
        ], [
            'mp_access_token.regex' => 'O Access Token começa com APP_USR-.',
            'mp_public_key.regex' => 'A Public Key começa com APP_USR-.',
            'largura.min' => 'Os Correios pedem pelo menos 8 cm de largura.',
            'comprimento.min' => 'Os Correios pedem pelo menos 13 cm de comprimento.',
        ]);

        $loja->fill([
            'mp_public_key' => $dados['mp_public_key'] ?? null,
            'me_sandbox' => (bool) ($dados['me_sandbox'] ?? false),
            'frete_config' => collect($dados)->only(array_keys(ConfigFrete::PADRAO))->all(),
        ]);
        // Tokens: em branco mantém o que está guardado.
        if (filled($dados['mp_access_token'] ?? null)) {
            $loja->mp_access_token = $dados['mp_access_token'];
        }
        if (filled($dados['me_token'] ?? null)) {
            $loja->me_token = trim($dados['me_token']);
        }
        $loja->save();

        return back()->with('sucesso', 'Pagamento e entrega salvos.');
    }

    /** Confere se as contas do Mercado Pago e do Melhor Envio respondem. */
    public function testarContas(LojaAtual $lojaAtual): RedirectResponse
    {
        $loja = $this->loja($lojaAtual);
        $resultado = [];

        if ($loja->mp_access_token) {
            $r = Http::withToken($loja->mp_access_token)->acceptJson()->timeout(10)->get('https://api.mercadopago.com/users/me');
            $resultado[] = $r->successful() ? 'Mercado Pago: conectado ('.($r->json('nickname') ?? $r->json('email') ?? 'conta '.$r->json('id')).').' : 'Mercado Pago: o Access Token não funcionou.';
        } else {
            $resultado[] = 'Mercado Pago: falta o Access Token.';
        }

        if ($loja->me_token) {
            try {
                $r = MelhorEnvio::http($loja)->get('/me');
                $resultado[] = $r->successful() ? 'Melhor Envio: conectado ('.trim(($r->json('firstname') ?? '').' '.($r->json('lastname') ?? '')).').' : 'Melhor Envio: o token não funcionou'.($r->status() === 401 ? ' (venceu ou está errado).' : '.');
            } catch (\Throwable) {
                $resultado[] = 'Melhor Envio: não respondeu.';
            }
        } else {
            $resultado[] = 'Melhor Envio: falta o token.';
        }

        return back()->with('sucesso', implode(' ', $resultado));
    }

    /** Domínio próprio da loja (www.minhaloja.com.br). */
    public function dominio(Request $request, LojaAtual $lojaAtual): RedirectResponse
    {
        $loja = $this->loja($lojaAtual);
        $bruto = Str::lower(trim((string) $request->input('dominio')));
        $dominio = preg_replace(['#^https?://#', '#/.*$#', '/^www\./'], '', $bruto) ?: null;
        $request->merge(['dominio' => $dominio]);

        $request->validate([
            'dominio' => [
                'nullable', 'max:120',
                'regex:/^(?=.{4,120}$)([a-z0-9](-?[a-z0-9])*\.)+[a-z]{2,}$/',
                Rule::unique('lojas', 'dominio_proprio')->ignore($loja->id),
                function ($atributo, $valor, $falhar) {
                    $sites = Str::lower((string) config('alinhavo.site.dominio'));
                    $sistema = parse_url((string) config('app.url'), PHP_URL_HOST);
                    if ($valor && ($valor === $sistema || $valor === $sites || str_ends_with($valor, '.'.$sites))) {
                        $falhar('Use um domínio da própria loja, como minhaloja.com.br.');
                    }
                },
            ],
        ], ['dominio.regex' => 'Digite só o domínio, como minhaloja.com.br.', 'dominio.unique' => 'Esse domínio já está em outra loja.']);

        $loja->update(['dominio_proprio' => $dominio]);

        return back()->with('sucesso', $dominio
            ? "Domínio {$dominio} salvo. Agora configure o DNS como mostrado abaixo; o HTTPS é emitido no primeiro acesso."
            : 'Domínio próprio removido: o site volta para o endereço padrão.');
    }

    /** Confere no DNS se o domínio já aponta para o servidor. */
    public function verificarDominio(LojaAtual $lojaAtual): RedirectResponse
    {
        $loja = $this->loja($lojaAtual);
        abort_if(blank($loja->dominio_proprio), 404);

        $alvo = $loja->slug.'.'.config('alinhavo.site.dominio');
        $ip = config('alinhavo.site.ip_servidor') ?: gethostbyname($alvo);
        $resultado = [];

        foreach ([$loja->dominio_proprio, 'www.'.$loja->dominio_proprio] as $nome) {
            $registros = @dns_get_record($nome, DNS_A | DNS_CNAME) ?: [];
            $aponta = collect($registros)->contains(fn ($r) => ($r['type'] === 'A' && $r['ip'] === $ip)
                || ($r['type'] === 'CNAME' && rtrim(Str::lower($r['target']), '.') === $alvo));
            $resultado[] = $nome.($aponta ? ': ok' : ': ainda não aponta para o servidor');
        }

        return back()->with('sucesso', 'DNS – '.implode(' · ', $resultado).'. Mudanças de DNS podem levar algumas horas.');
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
            'imagem' => [$novo ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:min_width=1200'],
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
