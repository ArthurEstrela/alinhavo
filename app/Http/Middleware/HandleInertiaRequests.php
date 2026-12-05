<?php

namespace App\Http\Middleware;

use App\Cobranca\Cobranca;
use App\Models\Pedido;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Dados que toda tela recebe.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $usuario = $request->user('web');
        $usuario?->loadMissing('loja');

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $usuario ? [
                    'id' => $usuario->id,
                    'name' => $usuario->name,
                    'email' => $usuario->email,
                    'email_verified_at' => $usuario->email_verified_at,
                    'perfil' => $usuario->perfil->value,
                    'eAdministrador' => $usuario->eAdministrador(),
                    'created_at' => $usuario->created_at,
                    'updated_at' => $usuario->updated_at,
                ] : null,
                'loja' => $usuario ? [
                    'id' => $usuario->loja->id,
                    'nome' => $usuario->loja->nome,
                ] : null,
            ],
            // Faixa da mensalidade (vencendo ou vencida), só para administradores da loja.
            'avisoCobranca' => fn () => $usuario?->eAdministrador() && ! $request->is('plataforma*')
                ? app(Cobranca::class)->avisoParaLoja($usuario->loja)
                : null,
            // Pedidos do site pagos esperando separação (número no menu).
            'pedidosParaSeparar' => fn () => $usuario?->eAdministrador() && ! $request->is('plataforma*')
                ? Pedido::where('loja_id', $usuario->loja_id)->withoutGlobalScope('loja')->where('situacao', 'pago')->count()
                : 0,
            'operador' => fn () => $request->is('plataforma*') && ($o = $request->user('plataforma'))
                ? ['nome' => $o->nome, 'email' => $o->email]
                : null,
            'flash' => [
                'sucesso' => fn () => $request->session()->get('sucesso'),
                'clienteCriado' => fn () => $request->session()->get('clienteCriado'),
            ],
        ];
    }
}
