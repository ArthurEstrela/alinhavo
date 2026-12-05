<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Models\Operador;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Entrada no painel da plataforma. */
class EntradaController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('plataforma/entrar');
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $chave = 'plataforma|'.Str::lower($dados['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($chave, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Muitas tentativas. Tente de novo em '.RateLimiter::availableIn($chave).' segundos.',
            ]);
        }

        $entrou = Auth::guard('plataforma')->attemptWhen(
            ['email' => Str::lower($dados['email']), 'password' => $dados['password']],
            fn (Operador $operador) => $operador->ativo,
        );

        if (! $entrou) {
            RateLimiter::hit($chave, 300);
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($chave);
        $request->session()->regenerate();
        Auth::guard('plataforma')->user()->forceFill(['ultimo_acesso_em' => now()])->save();

        return redirect()->intended(route('plataforma.lojas.index'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('plataforma')->logout();
        $request->session()->regenerateToken();

        return redirect()->route('plataforma.entrar');
    }
}
