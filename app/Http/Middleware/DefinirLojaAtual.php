<?php

namespace App\Http\Middleware;

use App\Support\LojaAtual;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Define a loja da requisição a partir do usuário logado.
 * Se o usuário ou a loja foram inativados depois do login, encerra a sessão.
 */
class DefinirLojaAtual
{
    public function __construct(private LojaAtual $lojaAtual) {}

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user('web');

        if ($usuario === null) {
            return $next($request);
        }

        $bloqueio = $usuario->motivoBloqueio();

        if ($bloqueio !== null) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => $bloqueio]);
        }

        // Para o painel da plataforma saber quais lojas estão usando o sistema.
        $ultimo = array_key_exists('ultimo_acesso_em', $usuario->getAttributes()) ? $usuario->ultimo_acesso_em : null;
        if ($ultimo === null || $ultimo->lt(now()->subMinutes(30))) {
            $usuario->forceFill(['ultimo_acesso_em' => now()])->saveQuietly();
        }

        $this->lojaAtual->definir($usuario->loja_id);

        return $next($request);
    }
}
