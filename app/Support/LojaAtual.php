<?php

namespace App\Support;

use Closure;

/**
 * Guarda qual loja está sendo atendida na requisição (ou no job/comando).
 *
 * Regra de segurança: enquanto nenhuma loja estiver definida, os modelos que
 * usam PertenceALoja não devolvem nada ("falha fechada"). Comandos e seeders
 * que precisam ver todas as lojas usam LojaAtual::semEscopo().
 */
class LojaAtual
{
    private ?int $lojaId = null;

    private bool $semEscopo = false;

    public function definir(?int $lojaId): void
    {
        $this->lojaId = $lojaId;
    }

    public function id(): ?int
    {
        return $this->lojaId;
    }

    public function definida(): bool
    {
        return $this->lojaId !== null;
    }

    public function ignorandoEscopo(): bool
    {
        return $this->semEscopo;
    }

    /**
     * Executa um trecho com uma loja específica e depois restaura a anterior.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function comLoja(int $lojaId, Closure $callback): mixed
    {
        $anterior = $this->lojaId;
        $this->lojaId = $lojaId;

        try {
            return $callback();
        } finally {
            $this->lojaId = $anterior;
        }
    }

    /**
     * Executa um trecho enxergando os dados de todas as lojas.
     * Use só em comandos, seeders e rotinas da plataforma.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function semEscopo(Closure $callback): mixed
    {
        $anterior = $this->semEscopo;
        $this->semEscopo = true;

        try {
            return $callback();
        } finally {
            $this->semEscopo = $anterior;
        }
    }
}
