<?php

namespace App\Http\Middleware;

use App\Plataforma\Termos;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * O administrador precisa aceitar a versão atual dos Termos e da Política antes de usar
 * o sistema. Vendedores seguem trabalhando (o caixa não para por isso).
 */
class ExigirAceiteTermos
{
    public function __construct(private Termos $termos) {}

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user('web');

        if ($usuario?->eAdministrador()
            && ! $this->termos->lojaAceitou($usuario->loja)
            && ! $request->routeIs('termos.*', 'logout')) {
            if ($request->isMethod('GET')) {
                redirect()->setIntendedUrl($request->fullUrl());
            }

            return redirect()->route('termos.aceite');
        }

        return $next($request);
    }
}
