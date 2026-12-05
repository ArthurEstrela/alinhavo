<?php

namespace App\Console\Commands;

use App\Cobranca\Cobranca;
use Illuminate\Console\Command;

/** Rotina diária da mensalidade: gera faturas, avisa e suspende quem passou da carência. */
class ProcessarCobrancas extends Command
{
    protected $signature = 'alinhavo:cobrancas';

    protected $description = 'Gera as faturas das lojas, manda os avisos e suspende as inadimplentes';

    public function handle(Cobranca $cobranca): int
    {
        $r = $cobranca->processar();
        $this->info("Faturas geradas: {$r['geradas']} · avisos: {$r['avisos']} · lojas suspensas: {$r['suspensas']} · falhas: {$r['falhas']}");

        return $r['falhas'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
