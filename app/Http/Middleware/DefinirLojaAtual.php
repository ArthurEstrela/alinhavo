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
        $usuario = $request->user();

        if ($usuario === null) {
            return $next($request);
        }

        if (! $usuario->podeEntrar()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Seu acesso está inativo. Fale com o administrador da loja.',
            ]);
        }

        $this->lojaAtual->definir($usuario->loja_id);

        return $next($request);
    }
}
