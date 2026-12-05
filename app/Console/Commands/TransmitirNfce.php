<?php

namespace App\Console\Commands;

use App\Fiscal\Nfce\EmitirNfce;
use App\Models\NotaConsumidor;
use App\Support\LojaAtual;
use Illuminate\Console\Command;

/**
 * Transmite as NFC-e emitidas em contingência (agendado a cada 5 minutos).
 */
class TransmitirNfce extends Command
{
    protected $signature = 'alinhavo:transmitir-nfce';

    protected $description = 'Transmite para a SEFAZ as NFC-e emitidas em contingência';

    public function handle(LojaAtual $lojaAtual, EmitirNfce $emitir): int
    {
        $pendentes = $lojaAtual->semEscopo(fn () => NotaConsumidor::query()
            ->where('situacao', 'contingencia')
            ->orderBy('id')
            ->limit(200)
            ->get(['id', 'loja_id']));

        foreach ($pendentes->groupBy('loja_id') as $lojaId => $notas) {
            $lojaAtual->comLoja((int) $lojaId, function () use ($notas, $emitir) {
                foreach ($notas as $n) {
                    $nota = NotaConsumidor::query()->find($n->id);
                    if ($nota && $emitir->transmitir($nota)) {
                        $this->line("NFC-e {$nota->numero}: {$nota->fresh()->situacao}");
                    }
                }
            });
        }

        return self::SUCCESS;
    }
}
