<?php

use Illuminate\Support\Facades\Schedule;

// Notas lidas pelo DANFE que a SEFAZ ainda não liberou (RF21, RF22).
// Em produção: um cron com "php artisan schedule:run" a cada minuto.
Schedule::command('alinhavo:consultar-sefaz')->everyTenMinutes()->withoutOverlapping();

// NFC-e emitidas em contingência (SEFAZ fora do ar): transmitir assim que voltar (RF75).
Schedule::command('alinhavo:transmitir-nfce')->everyFiveMinutes()->withoutOverlapping();

// Mensalidade das lojas (RF65): faturas, avisos e suspensão por atraso. Uma vez por dia, de manhã.
Schedule::command('alinhavo:cobrancas')->dailyAt('07:10')->timezone('America/Sao_Paulo')->withoutOverlapping();

// Pedidos do site com Pix vencido: as peças voltam ao estoque (RF59).
Schedule::command('alinhavo:expirar-pedidos')->everyMinute()->withoutOverlapping();
