<?php

namespace App\Notifications;

use App\Models\Loja;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso para o dono do Alinhavo: uma loja se cadastrou sozinha pela página de vendas. */
class LojaCadastrada extends Notification
{
    public function __construct(public Loja $loja, public User $admin, public ?string $telefone) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Alinhavo: nova loja – {$this->loja->nome}")
            ->line("{$this->admin->name} ({$this->admin->email}) cadastrou a loja {$this->loja->nome} ({$this->loja->plano->rotulo()}).")
            ->line($this->telefone ? "Telefone: {$this->telefone}" : 'Sem telefone.')
            ->action('Abrir no painel', route('plataforma.lojas.show', $this->loja));
    }
}
