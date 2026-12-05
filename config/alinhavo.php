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

    /*
    | Mensalidade das lojas (RF65).
    |  - gateway "manual": a fatura mostra a chave Pix abaixo e o operador marca como paga no painel.
    |  - gateway "asaas": cada fatura vira uma cobrança no Asaas (Pix, boleto ou cartão) e o pagamento
    |    chega sozinho pelo webhook /webhooks/asaas.
    */
    'cobranca' => [
        'gateway' => env('ALINHAVO_COBRANCA', 'manual'),
        'dias_antes' => (int) env('ALINHAVO_COBRANCA_DIAS_ANTES', 10), // a fatura aparece X dias antes do vencimento
        'carencia' => (int) env('ALINHAVO_COBRANCA_CARENCIA', 10), // dias depois do vencimento até suspender
        'teste_dias' => (int) env('ALINHAVO_TESTE_DIAS', 14),
        'precos' => [
            'loja_fisica' => (float) env('ALINHAVO_PRECO_LOJA_FISICA', 199),
            'loja_fisica_site' => (float) env('ALINHAVO_PRECO_LOJA_FISICA_SITE', 349),
        ],
        'pix_chave' => env('ALINHAVO_PIX_CHAVE'),
        'pix_favorecido' => env('ALINHAVO_PIX_FAVORECIDO'),
        'contato' => env('ALINHAVO_CONTATO_FINANCEIRO'),
        'asaas' => [
            'url' => env('ASAAS_URL', 'https://api-sandbox.asaas.com/v3'),
            'chave' => env('ASAAS_API_KEY'),
            'token_webhook' => env('ASAAS_WEBHOOK_TOKEN'),
        ],
    ],

    /*
    | Termos de Uso e Política de Privacidade (resources/legal). Ao mudar o texto,
    | mude a versão: os administradores aceitam de novo no próximo acesso.
    */
    'termos' => [
        'versao' => env('ALINHAVO_TERMOS_VERSAO', '2026-12-05'),
        'empresa' => env('ALINHAVO_EMPRESA_NOME'),
        'cnpj' => env('ALINHAVO_EMPRESA_CNPJ'),
        'email' => env('ALINHAVO_EMPRESA_EMAIL'),
        'foro' => env('ALINHAVO_FORO'),
    ],

    /*
    | Página de vendas (/) e cadastro de loja com teste grátis (/cadastro).
    | Desligue o cadastro para só você criar lojas pelo painel.
    */
    'vendas' => [
        'cadastro_aberto' => (bool) env('ALINHAVO_CADASTRO_ABERTO', true),
        'whatsapp' => env('ALINHAVO_WHATSAPP'), // só números, com DDI e DDD: 5564999999999
        'avisar_email' => env('ALINHAVO_AVISAR_CADASTRO'), // e-mail que recebe aviso de loja nova
    ],

    /*
    | Site de cada loja (fase 2). Cada loja fica em {slug}.{dominio} ou no domínio próprio.
    | No teste local, *.localhost já aponta para o seu computador: m-diniz-multimarcas.localhost:8000
    */
    'site' => [
        'dominio' => env('ALINHAVO_DOMINIO_SITES', 'localhost'),
        'disco_imagens' => env('ALINHAVO_DISCO_IMAGENS', 'public'),
        // "real": Mercado Pago e Melhor Envio de verdade, com as contas de cada loja.
        // "simulada": Pix, cartão e frete de mentira, para testar sem contas.
        'integracoes' => env('ALINHAVO_SITE_INTEGRACOES', 'real'),
        // IP do servidor: aparece nas instruções de domínio próprio (registro A).
        'ip_servidor' => env('ALINHAVO_IP_SERVIDOR'),
    ],
];
