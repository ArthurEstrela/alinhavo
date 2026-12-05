<?php

namespace App\Site;

use App\Models\Loja;
use App\Models\Pedido;
use App\Notifications\AvisoPedido;
use App\Notifications\PedidoPagoLoja;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Manda os e-mails do pedido sem deixar uma falha de e-mail travar a venda. */
class AvisosDoPedido
{
    public static function cliente(Pedido $pedido, string $tipo): void
    {
        try {
            $loja = Loja::findOrFail($pedido->loja_id);
            Notification::route('mail', [$pedido->email => $pedido->nome])->notify(new AvisoPedido($pedido, $loja, $tipo));
        } catch (Throwable $e) {
            Log::warning("E-mail '{$tipo}' do pedido {$pedido->id} não saiu: {$e->getMessage()}");
        }
    }

    public static function lojaPedidoPago(Pedido $pedido): void
    {
        try {
            $admins = Loja::findOrFail($pedido->loja_id)->administradoresAtivos()->get();
            Notification::send($admins, new PedidoPagoLoja($pedido->loadMissing('itens')));
        } catch (Throwable $e) {
            Log::warning("Aviso de pedido pago {$pedido->id} não saiu: {$e->getMessage()}");
        }
    }
}
