<?php

namespace App\Http\Controllers\Vitrine;

use App\Http\Controllers\Controller;
use App\Models\Loja;
use App\Models\Pedido;
use App\Notifications\LinkConta;
use App\Site\Catalogo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * RF72: "Meus pedidos" sem senha. A pessoa informa o e-mail e recebe um link que vale
 * 30 minutos. A resposta é sempre a mesma, para ninguém descobrir quem comprou na loja.
 */
class ContaController extends Controller
{
    private function loja(Request $request): Loja
    {
        return $request->attributes->get('loja');
    }

    private function chaveSessao(Loja $loja): string
    {
        return 'conta.'.$loja->id;
    }

    public function show(Request $request): View
    {
        $loja = $this->loja($request);
        $email = $request->session()->get($this->chaveSessao($loja));

        return view('vitrine.conta', [
            'menu' => (new Catalogo($loja))->menu(),
            'email' => $email,
            'pedidos' => $email ? Pedido::where('email', $email)->withSum('itens as pecas', 'quantidade')->latest('id')->limit(50)->get() : collect(),
        ]);
    }

    public function enviarLink(Request $request): RedirectResponse
    {
        $loja = $this->loja($request);
        $email = Str::lower(trim((string) $request->validate(['email' => ['required', 'email', 'max:255']])['email']));

        $chave = 'conta-link:'.$loja->id.':'.$request->ip();
        if (! RateLimiter::tooManyAttempts($chave, 5)) {
            RateLimiter::hit($chave, 900);

            if (Pedido::where('email', $email)->exists()) {
                $expira = now()->addMinutes(30)->timestamp;
                $link = $loja->urlSite().'/conta/entrar?'.http_build_query(['email' => $email, 'expira' => $expira, 'assinatura' => $this->assinatura($loja, $email, $expira)]);
                try {
                    Notification::route('mail', $email)->notify(new LinkConta($loja, $link));
                } catch (Throwable $e) {
                    Log::warning("Link de conta não enviado: {$e->getMessage()}");
                }
            }
        }

        return back()->with('linkEnviado', true);
    }

    public function entrar(Request $request): RedirectResponse
    {
        $loja = $this->loja($request);
        $email = Str::lower((string) $request->query('email'));
        $expira = (int) $request->query('expira');

        if (! ($expira > now()->timestamp && hash_equals($this->assinatura($loja, $email, $expira), (string) $request->query('assinatura')))) {
            return to_route('vitrine.conta')->with('linkVencido', true);
        }

        $request->session()->regenerate();
        $request->session()->put($this->chaveSessao($loja), $email);

        return to_route('vitrine.conta');
    }

    public function sair(Request $request): RedirectResponse
    {
        $request->session()->forget($this->chaveSessao($this->loja($request)));

        return to_route('vitrine.inicio');
    }

    private function assinatura(Loja $loja, string $email, int $expira): string
    {
        return hash_hmac('sha256', "conta|{$loja->id}|{$email}|{$expira}", (string) config('app.key'));
    }
}
