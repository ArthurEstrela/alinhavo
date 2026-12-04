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
        $this->loadMissing('loja');

        return $this->ativo && (bool) $this->loja?->ativa;
    }
}
