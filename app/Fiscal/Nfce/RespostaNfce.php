<?php

namespace App\Fiscal\Nfce;

final class RespostaNfce
{
    public function __construct(
        public readonly string $status,
        public readonly string $motivo,
        public readonly ?string $protocolo = null,
        public readonly ?string $xmlAutorizado = null, // nfeProc
        public readonly ?string $autorizadaEm = null,
    ) {}

    /** 100 autorizada; 150 autorizada fora de prazo (contingência transmitida depois). */
    public function autorizada(): bool
    {
        return in_array($this->status, ['100', '150'], true);
    }
}
