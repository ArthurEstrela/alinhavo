<?php

namespace App\Notifications;

use App\Models\Loja;
use App\Models\Pedido;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** RF73: e-mails do pedido para quem comprou no site. */
class AvisoPedido extends Notification
{
    public const TIPOS = ['recebido', 'pago', 'enviado', 'pronto_retirada', 'cancelado', 'expirado'];

    public function __construct(public Pedido $pedido, public Loja $loja, public string $tipo) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->pedido;
        $n = $p->numeroFormatado();
        $total = 'R$ '.number_format((float) $p->total, 2, ',', '.');
        $primeiroNome = explode(' ', trim($p->nome))[0];

        $msg = (new MailMessage)
            ->from(config('mail.from.address'), $this->loja->nome)
            ->greeting("Olá, {$primeiroNome}!")
            ->salutation($this->loja->nome);

        if ($responder = $this->loja->administradoresAtivos()->value('email')) {
            $msg->replyTo($responder, $this->loja->nome);
        }

        $msg = match ($this->tipo) {
            'recebido' => $msg->subject("{$this->loja->nome}: recebemos o pedido {$n}")
                ->line("Recebemos o seu pedido {$n}, de {$total}.")
                ->line($p->forma_pagamento === 'pix'
                    ? 'Falta pagar o Pix: as peças ficam guardadas até '.$p->reserva_ate?->format('H:i').' de '.$p->reserva_ate?->format('d/m').'.'
                    : 'O pagamento com cartão está em análise no Mercado Pago. Avisamos assim que for aprovado.'),
            'pago' => $msg->subject("{$this->loja->nome}: pagamento do pedido {$n} confirmado")
                ->line("O pagamento do pedido {$n} ({$total}) foi confirmado.")
                ->line($p->entrega === 'retirada' ? 'Avisamos quando estiver separado para retirar na loja.' : 'Agora vamos separar e enviar. Mandamos o código de rastreio por aqui.'),
            'enviado' => $msg->subject("{$this->loja->nome}: o pedido {$n} foi enviado")
                ->line("O pedido {$n} foi enviado por {$p->frete_nome}.")
                ->line($p->rastreio ? "Código de rastreio: {$p->rastreio}" : 'O código de rastreio aparece na página do pedido assim que a transportadora registrar.'),
            'pronto_retirada' => $msg->subject("{$this->loja->nome}: o pedido {$n} está pronto para retirar")
                ->line("O pedido {$n} está separado e pronto para retirar na loja.")
                ->line(data_get($this->loja->frete_config, 'retirada_texto') ?: 'Traga um documento com foto.'),
            'cancelado' => $msg->subject("{$this->loja->nome}: o pedido {$n} foi cancelado")
                ->line("O pedido {$n} foi cancelado: {$p->motivo_cancelamento}.")
                ->line($p->estornado ? 'O valor foi devolvido para a mesma forma de pagamento. No cartão, o estorno aparece em até duas faturas.' : 'Se você já tinha pago, fale com a loja.'),
            'expirado' => $msg->subject("{$this->loja->nome}: o prazo do Pix do pedido {$n} acabou")
                ->line("O Pix do pedido {$n} não foi pago no prazo e as peças voltaram para a loja.")
                ->line('Se ainda quiser, é só fazer o pedido de novo.'),
        };

        if ($this->tipo === 'enviado' && $p->linkRastreio()) {
            return $msg->action('Rastrear o pedido', $p->linkRastreio());
        }

        return $msg->action('Ver o pedido', $p->linkPublico($this->loja));
    }
}
