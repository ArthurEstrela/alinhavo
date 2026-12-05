<?php

namespace App\Site\Pagamento;

use App\Models\Loja;
use App\Models\Pedido;
use Illuminate\Support\Carbon;

interface GatewayPagamento
{
    /** @throws FalhaPagamento */
    public function pix(Loja $loja, Pedido $pedido, Carbon $expira): RespostaPagamento;

    /**
     * @param  array<string, mixed>  $cartao  dados do Card Payment Brick (token, payment_method_id, issuer_id, installments, payer)
     *
     * @throws FalhaPagamento
     */
    public function cartao(Loja $loja, Pedido $pedido, array $cartao): RespostaPagamento;

    /** @throws FalhaPagamento */
    public function consultar(Loja $loja, string $id): RespostaPagamento;

    /** @throws FalhaPagamento */
    public function cancelar(Loja $loja, string $id): void;

    /** Devolve o valor todo ao cliente. @throws FalhaPagamento */
    public function estornar(Loja $loja, string $id): void;
}
