<?php

return [
    /*
    | Como falar com a SEFAZ:
    |  - "real": webservices de verdade, com o certificado A1 de cada loja (produção).
    |  - "simulada": respostas de mentira, para desenvolvimento e demonstração.
    |    Conhece só as notas de database/seeders/dados/sefaz/.
    */
    'sefaz' => env('ALINHAVO_SEFAZ', 'real'),

    /*
    | Responsável técnico pelo sistema (grupo infRespTec da NF-e/NFC-e).
    | Algumas SEFAZ exigem; preencha com o CNPJ de quem desenvolve o Alinhavo.
    */
    'responsavel_tecnico' => [
        'cnpj' => env('ALINHAVO_RESP_TEC_CNPJ'),
        'contato' => env('ALINHAVO_RESP_TEC_CONTATO'),
        'email' => env('ALINHAVO_RESP_TEC_EMAIL'),
        'fone' => env('ALINHAVO_RESP_TEC_FONE'),
    ],
];
