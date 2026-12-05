<?php

namespace App\Notifications;

use App\Models\Loja;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** RF72: link de acesso aos pedidos (sem senha), válido por 30 minutos. */
class LinkConta extends Notification
{
    public function __construct(public Loja $loja, public string $link) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->from(config('mail.from.address'), $this->loja->nome)
            ->subject("{$this->loja->nome}: seu link para ver os pedidos")
            ->line('Use o botão abaixo para ver os seus pedidos. O link vale por 30 minutos.')
            ->action('Ver meus pedidos', $this->link)
            ->line('Se não foi você que pediu, é só ignorar este e-mail.')
            ->salutation($this->loja->nome);
    }
}
