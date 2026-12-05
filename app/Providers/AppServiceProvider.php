<?php

namespace App\Providers;

use App\Cobranca\GatewayAsaas;
use App\Cobranca\GatewayCobranca;
use App\Cobranca\GatewayManual;
use App\Site\Frete\CotadorFrete;
use App\Site\Frete\EmissorEtiqueta;
use App\Site\Frete\EtiquetaMelhorEnvio;
use App\Site\Frete\EtiquetaSimulada;
use App\Site\Frete\FreteSimulado;
use App\Site\Frete\MelhorEnvio;
use App\Site\Pagamento\GatewayPagamento;
use App\Site\Pagamento\MercadoPago;
use App\Site\Pagamento\PagamentoSimulado;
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

        // Pagamento e frete do site da loja (fase 2).
        $simulada = fn () => config('alinhavo.site.integracoes') === 'simulada';
        $this->app->bind(GatewayPagamento::class, fn () => $simulada() ? new PagamentoSimulado : new MercadoPago);
        $this->app->bind(CotadorFrete::class, fn () => $simulada() ? new FreteSimulado : new MelhorEnvio);
        $this->app->bind(EmissorEtiqueta::class, fn () => $simulada() ? new EtiquetaSimulada : new EtiquetaMelhorEnvio);
    }

    public function boot(): void
    {
        // Em desenvolvimento, acusa consultas N+1 e atributos que não existem.
        Model::shouldBeStrict(! $this->app->isProduction());
    }
}
