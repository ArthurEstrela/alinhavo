<?php

use App\Http\Controllers\Vitrine\CheckoutController;
use App\Http\Controllers\Vitrine\ContaController;
use App\Http\Controllers\Vitrine\PedidoController;
use App\Http\Controllers\Vitrine\SacolaController;
use App\Http\Controllers\Vitrine\SeoController;
use App\Http\Controllers\Vitrine\VitrineController;
use Illuminate\Support\Facades\Route;

// Site de cada loja. A loja vem do endereço (ResolverLojaDaVitrine).
Route::get('/', [VitrineController::class, 'inicio'])->name('vitrine.inicio');
Route::get('c/{slug}', [VitrineController::class, 'categoria'])->name('vitrine.categoria');
Route::get('p/{slug}', [VitrineController::class, 'produto'])->name('vitrine.produto');
Route::get('busca', [VitrineController::class, 'busca'])->name('vitrine.busca');

Route::get('sitemap.xml', [SeoController::class, 'sitemap'])->name('vitrine.sitemap');
Route::get('robots.txt', [SeoController::class, 'robots'])->name('vitrine.robots');

// Sacola, checkout e pedido (RF68–RF71).
Route::get('sacola', [SacolaController::class, 'show'])->name('vitrine.sacola');
Route::post('sacola', [SacolaController::class, 'adicionar'])->name('vitrine.sacola.adicionar');
Route::patch('sacola/{variacao}', [SacolaController::class, 'alterar'])->whereNumber('variacao')->name('vitrine.sacola.alterar');
Route::delete('sacola/{variacao}', [SacolaController::class, 'remover'])->whereNumber('variacao')->name('vitrine.sacola.remover');
Route::get('finalizar', [CheckoutController::class, 'show'])->name('vitrine.checkout');
Route::post('finalizar/frete', [CheckoutController::class, 'frete'])->middleware('throttle:30,1')->name('vitrine.checkout.frete');
Route::post('finalizar', [CheckoutController::class, 'store'])->name('vitrine.checkout.store');
Route::get('pedido/{token}', [PedidoController::class, 'show'])->name('vitrine.pedido');
Route::get('pedido/{token}/situacao', [PedidoController::class, 'situacao'])->middleware('throttle:60,1')->name('vitrine.pedido.situacao');
Route::get('conta', [ContaController::class, 'show'])->name('vitrine.conta');
Route::post('conta', [ContaController::class, 'enviarLink'])->name('vitrine.conta.link');
Route::get('conta/entrar', [ContaController::class, 'entrar'])->name('vitrine.conta.entrar');
Route::post('conta/sair', [ContaController::class, 'sair'])->name('vitrine.conta.sair');
Route::post('pedido/{token}/simular', [PedidoController::class, 'simular'])->name('vitrine.pedido.simular');

Route::get('{pagina}', [VitrineController::class, 'pagina'])->whereIn('pagina', ['sobre', 'trocas'])->name('vitrine.pagina');
