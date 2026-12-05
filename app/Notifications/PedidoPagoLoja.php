<?php

namespace App\Notifications;

use App\Models\Pedido;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso para os administradores: pedido do site pago, pronto para separar. */
class PedidoPagoLoja extends Notification
{
    public function __construct(public Pedido $pedido) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->pedido;

        return (new MailMessage)
            ->subject("Pedido do site {$p->numeroFormatado()} pago – R$ ".number_format((float) $p->total, 2, ',', '.'))
            ->line("{$p->nome} pagou o pedido {$p->numeroFormatado()} ({$p->itens->sum('quantidade')} peças, ".($p->entrega === 'retirada' ? 'retira na loja' : "envio por {$p->frete_nome}").').')
            ->action('Abrir o pedido', rtrim((string) config('app.url'), '/')."/pedidos/{$p->id}")
            ->salutation('Alinhavo');
    }
}
