<?php

namespace App\Http\Controllers;

use App\Plataforma\Termos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TermosController extends Controller
{
    public function __construct(private Termos $termos) {}

    /** Páginas públicas: /termos e /privacidade. */
    public function show(Request $request): Response
    {
        $documento = $request->routeIs('privacidade') ? 'privacidade' : 'termos';

        return Inertia::render('legal/documento', [
            'titulo' => Termos::DOCUMENTOS[$documento]['titulo'],
            'html' => $this->termos->html($documento),
            'rascunho' => $this->termos->rascunho(),
        ]);
    }

    /** O administrador aceita a versão atual em nome da loja. */
    public function aceite(Request $request): Response|RedirectResponse
    {
        $loja = $request->user('web')->loja;
        if ($this->termos->lojaAceitou($loja)) {
            return to_route('inicio');
        }

        return Inertia::render('legal/aceite', [
            'versao' => $this->termos->versao(),
            'atualizacao' => $loja->termos_versao !== null,
            'termos' => $this->termos->html('termos'),
            'privacidade' => $this->termos->html('privacidade'),
        ]);
    }

    public function aceitar(Request $request): RedirectResponse
    {
        $request->validate(['aceito' => ['accepted']], ['aceito.accepted' => 'Marque que leu e aceita para continuar.']);

        $usuario = $request->user('web');
        abort_unless($usuario->eAdministrador(), 403);
        $this->termos->registrarAceite($usuario->loja, $usuario, $request->ip(), $request->userAgent());

        return redirect()->intended(route('inicio'));
    }
}
