<?php

namespace App\Cobranca;

use App\Models\Fatura;

/** Onde a fatura vira cobrança de verdade (link de pagamento). */
interface GatewayCobranca
{
    public function nome(): string;

    /**
     * Cria a cobrança e preenche gateway_id e link_pagamento na fatura.
     *
     * @throws FalhaGateway
     */
    public function emitir(Fatura $fatura): void;

    /** @throws FalhaGateway */
    public function cancelar(Fatura $fatura): void;
}
