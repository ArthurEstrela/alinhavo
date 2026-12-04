<?php

namespace App\Fiscal\Sefaz;

use App\Models\CertificadoDigital;
use App\Models\Loja;

class FabricaSefaz
{
    public function simulada(): bool
    {
        return config('alinhavo.sefaz') === 'simulada';
    }

    public function para(Loja $loja, ?CertificadoDigital $certificado): Sefaz
    {
        if ($this->simulada()) {
            return new SefazSimulada;
        }

        if (! $certificado) {
            throw new \LogicException('Loja sem certificado.');
        }

        return SefazSpedNfe::criar($loja, $certificado);
    }
}
