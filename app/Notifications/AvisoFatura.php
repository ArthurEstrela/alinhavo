<?php

namespace App\Notifications;

use App\Models\Fatura;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Number;

/** E-mail para os administradores da loja sobre a mensalidade. */
class AvisoFatura extends Notification
{
    use Queueable;

    public const CRIADA = 'criada';

    public const VENCE_HOJE = 'vence_hoje';

    public const VENCIDA = 'vencida';

    public const SUSPENSAO = 'suspensao';

    public const SUSPENSA = 'suspensa';

    public const PAGA = 'paga';

    public function __construct(public Fatura $fatura, public string $tipo, public ?string $dataSuspensao = null) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $f = $this->fatura;
        $valor = Number::currency((float) $f->valor, 'BRL', 'pt_BR');
        $ref = $f->rotuloReferencia();
        $vence = $f->vencimento->format('d/m/Y');

        $msg = (new MailMessage)->greeting("Olá, {$notifiable->name}!")->salutation('Equipe Alinhavo');

        $msg = match ($this->tipo) {
            self::CRIADA => $msg->subject("Alinhavo: mensalidade de {$ref} ({$valor})")
                ->line("A mensalidade de {$ref} do sistema da {$f->loja->nome} já está disponível: {$valor}, vencimento em {$vence}."),
            self::VENCE_HOJE => $msg->subject("Alinhavo: a mensalidade vence hoje ({$valor})")
                ->line("A mensalidade de {$ref} ({$valor}) vence hoje. Se já pagou, desconsidere."),
            self::VENCIDA => $msg->subject('Alinhavo: mensalidade em atraso')
                ->line("A mensalidade de {$ref} ({$valor}) venceu em {$vence} e ainda não identificamos o pagamento.")
                ->line("Para o sistema não ser suspenso, pague até {$this->dataSuspensao}."),
            self::SUSPENSAO => $msg->subject("Alinhavo: o acesso será suspenso em {$this->dataSuspensao}")
                ->line("A mensalidade de {$ref} ({$valor}) continua em aberto. Se o pagamento não for identificado, o acesso da loja será suspenso em {$this->dataSuspensao}.")
                ->line('Os dados não são apagados: tudo volta assim que o pagamento for confirmado.'),
            self::SUSPENSA => $msg->subject('Alinhavo: acesso suspenso por falta de pagamento')
                ->line("O acesso da {$f->loja->nome} foi suspenso porque a mensalidade de {$ref} ({$valor}) está em aberto.")
                ->line('Nenhum dado foi apagado. Assim que o pagamento for confirmado, o acesso volta sozinho.'),
            self::PAGA => $msg->subject("Alinhavo: pagamento de {$ref} confirmado")
                ->line("Recebemos o pagamento da mensalidade de {$ref} ({$valor}). Obrigado!"),
        };

        if ($f->aberta() && $f->link_pagamento) {
            $msg->action('Pagar agora', $f->link_pagamento);
        } elseif ($f->aberta() && config('alinhavo.cobranca.pix_chave')) {
            $msg->line('Pix: '.config('alinhavo.cobranca.pix_chave').' ('.config('alinhavo.cobranca.pix_favorecido').'). Depois de pagar, mande o comprovante para '.config('alinhavo.cobranca.contato').'.');
        }

        if ($this->tipo !== self::SUSPENSA && $this->tipo !== self::PAGA) {
            $msg->line('Todas as faturas ficam em Configurações › Assinatura, no sistema.');
        }

        return $msg;
    }
}
