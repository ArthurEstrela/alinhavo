<?php

namespace App\Site\Pagamento;

final class RespostaPagamento
{
    public function __construct(
        public readonly string $id,
        public readonly string $status, // approved, pending, in_process, rejected, cancelled, refunded, charged_back
        public readonly ?string $detalhe = null,
        public readonly ?string $externalReference = null,
        public readonly ?string $pixCopiaCola = null,
        public readonly ?string $pixQrBase64 = null,
        public readonly ?int $parcelas = null,
    ) {}

    public function aprovado(): bool
    {
        return $this->status === 'approved';
    }

    public function recusado(): bool
    {
        return in_array($this->status, ['rejected', 'cancelled'], true);
    }
}
