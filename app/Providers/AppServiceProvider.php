<?php

namespace App\Providers;

use App\Cobranca\GatewayAsaas;
use App\Cobranca\GatewayCobranca;
use App\Cobranca\GatewayManual;
use App\Support\LojaAtual;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Uma instância por requisição/job.
        $this->app->scoped(LojaAtual::class);

        // Onde as mensalidades viram cobrança (config alinhavo.cobranca.gateway).
        $this->app->bind(GatewayCobranca::class, fn () => match (config('alinhavo.cobranca.gateway')) {
            'asaas' => new GatewayAsaas(config('alinhavo.cobranca.asaas.url'), config('alinhavo.cobranca.asaas.chave')),
            default => new GatewayManual,
        });
    }

    public function boot(): void
    {
        // Em desenvolvimento, acusa consultas N+1 e atributos que não existem.
        Model::shouldBeStrict(! $this->app->isProduction());
    }
}
