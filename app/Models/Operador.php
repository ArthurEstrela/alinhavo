<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Quem administra a plataforma Alinhavo (cadastra e suspende lojas).
 * Não é usuário de loja nenhuma: entra pelo guard "plataforma".
 */
class Operador extends Authenticatable
{
    protected $table = 'operadores';

    protected $fillable = ['nome', 'email', 'password', 'ativo'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'ativo' => 'boolean',
            'ultimo_acesso_em' => 'datetime',
        ];
    }
}
