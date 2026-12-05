<?php

namespace App\Fiscal\Sefaz;

use App\Fiscal\Nfce\AutorizadorNfce;
use App\Fiscal\Nfce\AutorizadorSimulado;
use App\Fiscal\Nfce\AutorizadorSpedNfe;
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

    /**
     * Quem fala com a SEFAZ para a NFC-e da loja.
     */
    public function nfce(Loja $loja): AutorizadorNfce
    {
        if ($this->simulada()) {
            return new AutorizadorSimulado;
        }

        $certificado = $loja->certificado;
        if (! $certificado) {
            throw new \LogicException('Loja sem certificado.');
        }

        return AutorizadorSpedNfe::criar($loja, $certificado);
    }
}
