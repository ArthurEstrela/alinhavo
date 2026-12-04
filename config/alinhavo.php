<?php

return [
    /*
    | Como falar com a SEFAZ:
    |  - "real": webservices de verdade, com o certificado A1 de cada loja (produção).
    |  - "simulada": respostas de mentira, para desenvolvimento e demonstração.
    |    Conhece só as notas de database/seeders/dados/sefaz/.
    */
    'sefaz' => env('ALINHAVO_SEFAZ', 'real'),
];
