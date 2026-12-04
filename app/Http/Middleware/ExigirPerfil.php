<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uso nas rotas: ->middleware('perfil:administrador')
 */
class ExigirPerfil
{
    public function handle(Request $request, Closure $next, string ...$perfis): Response
    {
        $usuario = $request->user();

        abort_if($usuario === null || ! in_array($usuario->perfil->value, $perfis, true), 403, 'Seu perfil não tem acesso a esta tela.');

        return $next($request);
    }
}
