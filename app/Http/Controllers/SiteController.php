<?php

namespace App\Http\Controllers;

use App\Enums\Plano;
use App\Models\EventoPlataforma;
use App\Notifications\LojaCadastrada;
use App\Plataforma\NovaLoja;
use App\Plataforma\Termos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Página de vendas do Alinhavo e cadastro de loja com teste grátis (RF62). */
class SiteController extends Controller
{
    public function inicio(Request $request): Response|RedirectResponse
    {
        if ($request->user('web')) {
            return to_route('inicio');
        }

        return Inertia::render('site/inicio', $this->comum());
    }

    public function cadastro(): Response|RedirectResponse
    {
        abort_unless(config('alinhavo.vendas.cadastro_aberto'), 404);

        return Inertia::render('site/cadastro', $this->comum());
    }

    public function cadastrar(Request $request, NovaLoja $novaLoja, Termos $termos): RedirectResponse
    {
        abort_unless(config('alinhavo.vendas.cadastro_aberto'), 404);

        // Robôs preenchem o campo escondido.
        if (filled($request->input('site'))) {
            throw ValidationException::withMessages(['nome' => 'Não foi possível cadastrar. Tente de novo.']);
        }

        $request->validate([
            'senha_confirmacao' => ['required', 'same:admin_senha'],
            'telefone' => ['nullable', 'string', 'max:20'],
            'aceito' => ['accepted'],
        ], ['senha_confirmacao.same' => 'As senhas não conferem.', 'aceito.accepted' => 'Para criar a conta, aceite os Termos de Uso e a Política de Privacidade.']);

        [$loja, $admin] = $novaLoja->criar([
            ...$request->only('nome', 'cnpj', 'plano', 'admin_nome', 'admin_email', 'admin_senha'),
            'categorias_moda' => true,
        ], origem: 'cadastro do site');

        if ($request->filled('telefone')) {
            $loja->forceFill(['telefone' => preg_replace('/\D/', '', $request->input('telefone'))])->save();
        }
        $termos->registrarAceite($loja, $admin, $request->ip(), $request->userAgent());

        // Recarrega do banco: os padrões (ativo, ativa) vêm de lá.
        $admin = $admin->fresh();
        Auth::guard('web')->login($admin);
        $request->session()->regenerate();

        if ($email = config('alinhavo.vendas.avisar_email')) {
            try {
                Notification::route('mail', $email)->notify(new LojaCadastrada($loja, $admin, $request->input('telefone')));
            } catch (Throwable $e) {
                Log::warning("Aviso de loja nova não enviado: {$e->getMessage()}");
            }
        }

        $gratis = $loja->assinatura()->value('inicio_cobranca');
        EventoPlataforma::registrar($loja, 'teste grátis', 'Até '.Carbon::parse($gratis)->format('d/m/Y'));

        return to_route('inicio')->with('sucesso', 'Bem-vindo(a) ao Alinhavo! Seu teste grátis vai até '.Carbon::parse($gratis)->format('d/m/Y').'.');
    }

    /**
     * @return array<string, mixed>
     */
    private function comum(): array
    {
        return [
            'planos' => array_map(fn (Plano $p) => [
                'valor' => $p->value,
                'rotulo' => $p->rotulo(),
                'preco' => (float) config("alinhavo.cobranca.precos.{$p->value}"),
            ], Plano::cases()),
            'testeDias' => (int) config('alinhavo.cobranca.teste_dias'),
            'cadastroAberto' => (bool) config('alinhavo.vendas.cadastro_aberto'),
            'whatsapp' => config('alinhavo.vendas.whatsapp'),
            'email' => config('alinhavo.termos.email'),
        ];
    }
}
