<?php

namespace App\Enums;

/**
 * RF28: todo ajuste manual de estoque precisa de um motivo.
 */
enum MotivoAjuste: string
{
    case Contagem = 'contagem';
    case Perda = 'perda';
    case Avaria = 'avaria';
    case DevolucaoFornecedor = 'devolucao_fornecedor';
    case Brinde = 'brinde';
    case Outro = 'outro';

    public function rotulo(): string
    {
        return match ($this) {
            self::Contagem => 'Contagem de estoque',
            self::Perda => 'Perda ou furto',
            self::Avaria => 'Avaria (peça com defeito)',
            self::DevolucaoFornecedor => 'Devolução ao fornecedor',
            self::Brinde => 'Brinde ou uso interno',
            self::Outro => 'Outro',
        };
    }

    /**
     * @return array<int, array{valor: string, rotulo: string}>
     */
    public static function opcoes(): array
    {
        return array_map(fn (self $m) => ['valor' => $m->value, 'rotulo' => $m->rotulo()], self::cases());
    }
}
