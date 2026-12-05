<?php

use App\Http\Middleware\DefinirLojaAtual;
use App\Http\Middleware\ExigirAceiteTermos;
use App\Http\Middleware\ExigirPerfil;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Em produção o HTTPS termina no Caddy: confia no cabeçalho X-Forwarded-*.
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            DefinirLojaAtual::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // A loja precisa estar definida antes de o Laravel buscar os modelos da rota
        // (/produtos/{produto}), senão o escopo por loja não acharia nada.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: DefinirLojaAtual::class,
        );

        // Quem não entrou vai para a tela de entrada certa (loja ou plataforma).
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('plataforma*') ? route('plataforma.entrar') : route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('plataforma*') ? route('plataforma.lojas.index') : route('inicio'));

        // Webhooks vêm de fora (Asaas): sem token CSRF, autenticados pelo próprio controller.
        $middleware->validateCsrfTokens(except: ['webhooks/*']);

        $middleware->alias([
            'perfil' => ExigirPerfil::class,
            'aceite' => ExigirAceiteTermos::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
