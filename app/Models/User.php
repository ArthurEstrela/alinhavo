<?php

namespace App\Models;

use App\Enums\Perfil;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Usuário de uma loja.
 *
 * Não usa o escopo automático PertenceALoja porque o login precisa achar o
 * usuário antes de saber a loja. Telas que listam usuários devem sempre partir
 * da loja de quem está logado ($request->user()->loja->usuarios()).
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'loja_id',
        'name',
        'email',
        'password',
        'perfil',
        'ativo',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'perfil' => Perfil::class,
            'ultimo_acesso_em' => 'datetime',
            'ativo' => 'boolean',
        ];
    }

    public function loja(): BelongsTo
    {
        return $this->belongsTo(Loja::class);
    }

    public function eAdministrador(): bool
    {
        return $this->perfil === Perfil::Administrador;
    }

    public function podeEntrar(): bool
    {
        return $this->motivoBloqueio() === null;
    }

    /** Por que a pessoa não pode entrar agora (ou null se pode). */
    public function motivoBloqueio(): ?string
    {
        $this->loadMissing('loja');

        if (! $this->ativo) {
            return 'Seu acesso está inativo. Fale com o administrador da loja.';
        }

        if (! $this->loja?->ativa) {
            return 'O acesso desta loja está suspenso. Fale com o suporte do Alinhavo.';
        }

        return null;
    }
}
