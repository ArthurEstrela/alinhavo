<?php

namespace App\Cobranca;

use App\Models\Fatura;

/** Sem integração: a loja paga pela chave Pix da plataforma e o operador marca como paga. */
class GatewayManual implements GatewayCobranca
{
    public function nome(): string
    {
        return 'manual';
    }

    public function emitir(Fatura $fatura): void {}

    public function cancelar(Fatura $fatura): void {}
}
