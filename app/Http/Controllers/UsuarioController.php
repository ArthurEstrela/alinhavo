<?php

namespace App\Http\Controllers;

use App\Enums\Perfil;
use App\Http\Requests\UsuarioRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cadastro de usuários da loja (RF01–RF03).
 *
 * Toda busca parte da loja de quem está logado, então um administrador
 * nunca enxerga nem altera usuários de outra loja.
 */
class UsuarioController extends Controller
{
    public function index(Request $request): Response
    {
        $usuarios = $request->user()->loja->usuarios()
            ->orderByDesc('ativo')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'perfil', 'ativo', 'created_at']);

        return Inertia::render('usuarios/index', [
            'usuarios' => $usuarios->map(fn (User $u) => $this->paraTela($u)),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('usuarios/form', [
            'usuario' => null,
            'perfis' => Perfil::opcoes(),
        ]);
    }

    public function store(UsuarioRequest $request): RedirectResponse
    {
        $request->user()->loja->usuarios()->create($request->validated());

        return to_route('usuarios.index')->with('sucesso', 'Usuário cadastrado.');
    }

    public function edit(Request $request, int $usuario): Response
    {
        $usuario = $this->buscarNaLoja($request, $usuario);

        return Inertia::render('usuarios/form', [
            'usuario' => $this->paraTela($usuario),
            'perfis' => Perfil::opcoes(),
        ]);
    }

    public function update(UsuarioRequest $request, int $usuario): RedirectResponse
    {
        $usuario = $this->buscarNaLoja($request, $usuario);
        $dados = $request->validated();

        if (blank($dados['password'] ?? null)) {
            unset($dados['password']);
        }

        $deixaDeSerAdmin = $usuario->eAdministrador() && $dados['perfil'] !== Perfil::Administrador->value;

        if ($deixaDeSerAdmin) {
            $this->garantirOutroAdministrador($usuario);
        }

        $usuario->update($dados);

        return to_route('usuarios.index')->with('sucesso', 'Usuário atualizado.');
    }

    public function alternarSituacao(Request $request, int $usuario): RedirectResponse
    {
        $usuario = $this->buscarNaLoja($request, $usuario);

        if ($usuario->is($request->user())) {
            throw ValidationException::withMessages([
                'situacao' => 'Você não pode inativar o próprio acesso.',
            ]);
        }

        if ($usuario->ativo && $usuario->eAdministrador()) {
            $this->garantirOutroAdministrador($usuario);
        }

        $usuario->update(['ativo' => ! $usuario->ativo]);

        return back()->with('sucesso', $usuario->ativo ? 'Usuário reativado.' : 'Usuário inativado.');
    }

    private function buscarNaLoja(Request $request, int $id): User
    {
        return $request->user()->loja->usuarios()->findOrFail($id);
    }

    /**
     * A loja nunca pode ficar sem um administrador ativo.
     */
    private function garantirOutroAdministrador(User $usuario): void
    {
        $outros = User::query()
            ->where('loja_id', $usuario->loja_id)
            ->where('perfil', Perfil::Administrador->value)
            ->where('ativo', true)
            ->whereKeyNot($usuario->id)
            ->count();

        if ($outros === 0) {
            throw ValidationException::withMessages([
                'perfil' => 'A loja precisa de pelo menos um administrador ativo.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function paraTela(User $usuario): array
    {
        return [
            'id' => $usuario->id,
            'nome' => $usuario->name,
            'email' => $usuario->email,
            'perfil' => $usuario->perfil->value,
            'perfilRotulo' => $usuario->perfil->rotulo(),
            'ativo' => $usuario->ativo,
            'criadoEm' => $usuario->created_at?->format('d/m/Y'),
        ];
    }
}
