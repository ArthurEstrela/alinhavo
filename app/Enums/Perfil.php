<?php

namespace App\Enums;

/**
 * Perfis de acesso (RF02).
 */
enum Perfil: string
{
    case Administrador = 'administrador';
    case Vendedor = 'vendedor';

    public function rotulo(): string
    {
        return match ($this) {
            self::Administrador => 'Administrador',
            self::Vendedor => 'Vendedor',
        };
    }

    /**
     * @return array<int, array{valor: string, rotulo: string}>
     */
    public static function opcoes(): array
    {
        return array_map(
            fn (self $perfil) => ['valor' => $perfil->value, 'rotulo' => $perfil->rotulo()],
            self::cases(),
        );
    }
}
