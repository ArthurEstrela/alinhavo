<?php

namespace App\Fiscal;

use App\Models\NotaEntrada;

class NotaJaImportada extends NfeInvalida
{
    public function __construct(public readonly NotaEntrada $nota)
    {
        parent::__construct("Esta nota (nº {$nota->numero}) já foi importada em {$nota->created_at->format('d/m/Y')}.");
    }
}
