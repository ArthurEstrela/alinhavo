<?php

namespace App\Fiscal\Sefaz;

final class RespostaEvento
{
    public function __construct(
        public readonly string $status,
        public readonly string $motivo,
    ) {}

    /** 135/136 registrado; 573 já estava registrado (duplicidade) — os dois servem. */
    public function registrado(): bool
    {
        return in_array($this->status, ['135', '136', '573'], true);
    }
}
