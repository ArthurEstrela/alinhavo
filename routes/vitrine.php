<?php

use App\Http\Controllers\Vitrine\VitrineController;
use Illuminate\Support\Facades\Route;

// Site de cada loja. A loja vem do endereço (ResolverLojaDaVitrine).
Route::get('/', [VitrineController::class, 'inicio'])->name('vitrine.inicio');
Route::get('c/{slug}', [VitrineController::class, 'categoria'])->name('vitrine.categoria');
Route::get('p/{slug}', [VitrineController::class, 'produto'])->name('vitrine.produto');
Route::get('busca', [VitrineController::class, 'busca'])->name('vitrine.busca');
Route::get('{pagina}', [VitrineController::class, 'pagina'])->whereIn('pagina', ['sobre', 'trocas'])->name('vitrine.pagina');
