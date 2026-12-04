<?php

namespace App\Console\Commands;

use App\Fiscal\Sefaz\BuscarNotaNaSefaz;
use App\Models\ConsultaSefaz;
use App\Models\Loja;
use App\Support\LojaAtual;
use Illuminate\Console\Command;

/**
 * Tenta de novo as notas que a SEFAZ ainda não liberou (agendado a cada 10 minutos).
 */
class ConsultarSefaz extends Command
{
    protected $signature = 'alinhavo:consultar-sefaz';

    protected $description = 'Busca na SEFAZ as notas lidas pelo DANFE que ainda estão aguardando';

    public function handle(LojaAtual $lojaAtual, BuscarNotaNaSefaz $buscar): int
    {
        $pendentes = $lojaAtual->semEscopo(fn () => ConsultaSefaz::query()
            ->where('situacao', 'aguardando')
            ->where(fn ($q) => $q->whereNull('proxima_tentativa_em')->orWhere('proxima_tentativa_em', '<=', now()))
            ->orderBy('id')
            ->limit(100)
            ->get(['id', 'loja_id']));

        foreach ($pendentes->groupBy('loja_id') as $lojaId => $consultas) {
            $loja = Loja::query()->find($lojaId);
            if (! $loja?->ativa) {
                continue;
            }

            $lojaAtual->comLoja($loja->id, function () use ($consultas, $buscar, $loja) {
                foreach ($consultas as $c) {
                    if ($consulta = ConsultaSefaz::query()->find($c->id)) {
                        $buscar->tentar($consulta, $loja);
                        $this->line("{$loja->nome} · {$consulta->chave}: {$consulta->situacao}".($consulta->mensagem ? " — {$consulta->mensagem}" : ''));
                    }
                }
            });
        }

        return self::SUCCESS;
    }
}
