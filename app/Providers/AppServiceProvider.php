<?php

namespace App\Providers;

use App\Support\LojaAtual;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Uma instância por requisição/job.
        $this->app->scoped(LojaAtual::class);
    }

    public function boot(): void
    {
        // Em desenvolvimento, acusa consultas N+1 e atributos que não existem.
        Model::shouldBeStrict(! $this->app->isProduction());
    }
}
