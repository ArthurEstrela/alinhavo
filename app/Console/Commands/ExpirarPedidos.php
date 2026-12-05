<?php

namespace App\Console\Commands;

use App\Site\SituacaoPedido;
use Illuminate\Console\Command;

/** Pix não pago no prazo: devolve as peças ao estoque (RF59). */
class ExpirarPedidos extends Command
{
    protected $signature = 'alinhavo:expirar-pedidos';

    protected $description = 'Cancela os pedidos do site que não foram pagos no prazo da reserva';

    public function handle(SituacaoPedido $situacao): int
    {
        $n = $situacao->expirarVencidos();
        if ($n > 0) {
            $this->info("Pedidos expirados: {$n}");
        }

        return self::SUCCESS;
    }
}
