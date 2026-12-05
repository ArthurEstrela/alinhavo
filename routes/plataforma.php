<?php

use App\Http\Controllers\Plataforma\CobrancaController;
use App\Http\Controllers\Plataforma\EntradaController;
use App\Http\Controllers\Plataforma\LojaController;
use Illuminate\Support\Facades\Route;

// Painel da plataforma Alinhavo: só operadores (alinhavo:criar-operador).
Route::prefix('plataforma')->name('plataforma.')->group(function () {
    Route::middleware('guest:plataforma')->group(function () {
        Route::get('entrar', [EntradaController::class, 'create'])->name('entrar');
        Route::post('entrar', [EntradaController::class, 'store'])->middleware('throttle:20,1');
    });

    Route::middleware('auth:plataforma')->group(function () {
        Route::get('/', fn () => to_route('plataforma.lojas.index'))->name('inicio');
        Route::post('sair', [EntradaController::class, 'destroy'])->name('sair');

        Route::get('lojas', [LojaController::class, 'index'])->name('lojas.index');
        Route::get('lojas/nova', [LojaController::class, 'create'])->name('lojas.create');
        Route::post('lojas', [LojaController::class, 'store'])->name('lojas.store');
        Route::get('lojas/{loja}', [LojaController::class, 'show'])->name('lojas.show');
        Route::post('lojas/{loja}/suspender', [LojaController::class, 'suspender'])->name('lojas.suspender');
        Route::post('lojas/{loja}/reativar', [LojaController::class, 'reativar'])->name('lojas.reativar');
        Route::put('lojas/{loja}/usuarios/{usuario}/senha', [LojaController::class, 'senhaUsuario'])->name('lojas.usuarios.senha');

        Route::put('lojas/{loja}/assinatura', [CobrancaController::class, 'assinatura'])->name('lojas.assinatura');
        Route::post('lojas/{loja}/faturas', [CobrancaController::class, 'gerar'])->name('lojas.faturas.gerar');
        Route::post('faturas/{fatura}/pagar', [CobrancaController::class, 'pagar'])->name('faturas.pagar');
        Route::post('faturas/{fatura}/cancelar', [CobrancaController::class, 'cancelar'])->name('faturas.cancelar');
        Route::post('faturas/{fatura}/reemitir', [CobrancaController::class, 'reemitir'])->name('faturas.reemitir');
    });
});
