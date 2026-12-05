<?php

use App\Http\Controllers\CaddyController;
use App\Http\Middleware\DefinirLojaAtual;
use App\Http\Middleware\ExigirAceiteTermos;
use App\Http\Middleware\ExigirPerfil;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolverLojaDaVitrine;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        using: function () {
            // O sistema responde só no endereço dele (APP_URL). Qualquer outro endereço é o
            // site de uma loja ({slug}.dominio ou domínio próprio), resolvido pelo host.
            Route::middleware('web')
                ->domain(parse_url((string) config('app.url'), PHP_URL_HOST) ?: null)
                ->group(base_path('routes/web.php'));

            // Pergunta do Caddy antes de emitir certificado (sem sessão, em qualquer host).
            Route::get('caddy/permitido', CaddyController::class)->middleware('throttle:120,1');

            Route::middleware('vitrine')->group(base_path('routes/vitrine.php'));
        },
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

        // Site das lojas: sessão própria (sacola), sem login do sistema e sem Inertia.
        $middleware->group('vitrine', [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            ValidateCsrfToken::class,
            ResolverLojaDaVitrine::class,
            SubstituteBindings::class,
        ]);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolverLojaDaVitrine::class);

        $middleware->alias([
            'perfil' => ExigirPerfil::class,
            'aceite' => ExigirAceiteTermos::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
