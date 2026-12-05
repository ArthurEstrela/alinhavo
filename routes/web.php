<?php

use App\Http\Controllers\AssinaturaController;
use App\Http\Controllers\CaixaController;
use App\Http\Controllers\CategoriaController;
use App\Http\Controllers\CertificadoController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\ConferenciaNotaController;
use App\Http\Controllers\ConfiguracaoSiteController;
use App\Http\Controllers\EntradaController;
use App\Http\Controllers\EstoqueController;
use App\Http\Controllers\EtiquetaController;
use App\Http\Controllers\ExportacaoController;
use App\Http\Controllers\FiscalController;
use App\Http\Controllers\FornecedorController;
use App\Http\Controllers\ImportacaoController;
use App\Http\Controllers\InicioController;
use App\Http\Controllers\LojaController;
use App\Http\Controllers\NfceController;
use App\Http\Controllers\NotaEntradaController;
use App\Http\Controllers\PedidoSiteController;
use App\Http\Controllers\ProdutoController;
use App\Http\Controllers\ProdutoFotoController;
use App\Http\Controllers\RelatorioController;
use App\Http\Controllers\SefazController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\TermosController;
use App\Http\Controllers\TrocaController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\VendaController;
use App\Http\Controllers\WebhookAsaasController;
use App\Http\Controllers\WebhookMercadoPagoController;
use Illuminate\Support\Facades\Route;

// Página de vendas (visitante) ou o sistema (quem já entrou).
Route::get('/', [SiteController::class, 'inicio'])->name('home');
Route::middleware('guest')->group(function () {
    Route::get('cadastro', [SiteController::class, 'cadastro'])->name('cadastro');
    Route::post('cadastro', [SiteController::class, 'cadastrar'])->middleware('throttle:10,60')->name('cadastro.store');
});

Route::get('termos', [TermosController::class, 'show'])->name('termos');
Route::get('privacidade', [TermosController::class, 'show'])->name('privacidade');

Route::post('webhooks/mercadopago/{loja}', WebhookMercadoPagoController::class)->middleware('throttle:240,1')->name('webhooks.mercadopago');
Route::post('webhooks/asaas', WebhookAsaasController::class)->middleware('throttle:120,1')->name('webhooks.asaas');

Route::middleware(['auth'])->group(function () {
    Route::get('termos/aceite', [TermosController::class, 'aceite'])->name('termos.aceite');
    Route::post('termos/aceite', [TermosController::class, 'aceitar'])->name('termos.aceitar');
});

Route::middleware(['auth', 'aceite'])->group(function () {
    Route::get('inicio', InicioController::class)->name('inicio');

    // Administrador e vendedor -------------------------------------------------

    // RF10: todos consultam produtos.
    Route::get('produtos', [ProdutoController::class, 'index'])->name('produtos.index');

    // RF24, RF27: todos consultam o estoque e o histórico.
    Route::get('estoque', [EstoqueController::class, 'index'])->name('estoque.index');
    Route::get('estoque/{produto}', [EstoqueController::class, 'show'])->name('estoque.show');

    // RF41–RF52: caixa. Vendedor e administrador vendem.
    Route::get('caixa', [VendaController::class, 'create'])->name('vendas.create');
    Route::get('caixa/buscar', [VendaController::class, 'buscar'])->name('vendas.buscar');
    Route::get('caixa/clientes', [VendaController::class, 'clientes'])->name('vendas.clientes');
    Route::get('caixa/vale', [TrocaController::class, 'vale'])->name('vendas.vale');

    // Controle de caixa (qualquer usuário abre, faz sangria/suprimento e fecha).
    Route::post('caixa/abrir', [CaixaController::class, 'abrir'])->name('caixa.abrir');
    Route::post('caixa/movimento', [CaixaController::class, 'movimento'])->name('caixa.movimento');
    Route::get('caixas/{caixa}/fechar', [CaixaController::class, 'fechamento'])->name('caixas.fechamento');
    Route::post('caixas/{caixa}/fechar', [CaixaController::class, 'fechar'])->name('caixas.fechar');
    Route::get('caixas/{caixa}', [CaixaController::class, 'show'])->whereNumber('caixa')->name('caixas.show');

    // Trocas e devoluções no balcão (vendedor também; dinheiro de volta só o administrador).
    Route::get('trocas', [TrocaController::class, 'index'])->name('trocas.index');
    Route::get('trocas/venda', [TrocaController::class, 'buscarVenda'])->name('trocas.venda');
    Route::get('trocas/{troca}', [TrocaController::class, 'show'])->name('trocas.show');
    Route::get('vendas/{venda}/troca', [TrocaController::class, 'create'])->name('trocas.create');
    Route::post('vendas/{venda}/troca', [TrocaController::class, 'store'])->name('trocas.store');
    Route::post('vendas', [VendaController::class, 'store'])->name('vendas.store');
    Route::get('vendas', [VendaController::class, 'index'])->name('vendas.index');
    Route::get('vendas/{venda}', [VendaController::class, 'show'])->name('vendas.show');
    Route::get('vendas/{venda}/comprovante', [VendaController::class, 'comprovante'])->name('vendas.comprovante');

    // RF31–RF34: vendedor também cadastra e edita clientes.
    Route::get('clientes', [ClienteController::class, 'index'])->name('clientes.index');
    Route::get('clientes/novo', [ClienteController::class, 'create'])->name('clientes.create');
    Route::post('clientes', [ClienteController::class, 'store'])->name('clientes.store');
    Route::get('clientes/{cliente}/editar', [ClienteController::class, 'edit'])->name('clientes.edit');
    Route::put('clientes/{cliente}', [ClienteController::class, 'update'])->name('clientes.update');

    // Só administrador ---------------------------------------------------------
    Route::middleware('perfil:administrador')->group(function () {
        Route::get('produtos/novo', [ProdutoController::class, 'create'])->name('produtos.create');
        // Carga inicial por planilha (implantação).
        Route::get('produtos/importar', [ImportacaoController::class, 'create'])->name('importacao.create');
        Route::get('produtos/importar/modelo', [ImportacaoController::class, 'modelo'])->name('importacao.modelo');
        Route::post('produtos/importar', [ImportacaoController::class, 'conferir'])->name('importacao.conferir');
        Route::post('produtos/importar/confirmar', [ImportacaoController::class, 'importar'])->name('importacao.importar');
        Route::post('produtos', [ProdutoController::class, 'store'])->name('produtos.store');
        Route::get('produtos/{produto}/editar', [ProdutoController::class, 'edit'])->name('produtos.edit');
        Route::put('produtos/{produto}', [ProdutoController::class, 'update'])->name('produtos.update');
        Route::post('produtos/{produto}/fotos', [ProdutoFotoController::class, 'store'])->name('produtos.fotos.store');
        Route::put('produtos/{produto}/fotos/ordem', [ProdutoFotoController::class, 'ordenar'])->name('produtos.fotos.ordenar');
        Route::put('produtos/{produto}/fotos/{foto}', [ProdutoFotoController::class, 'update'])->name('produtos.fotos.update');
        Route::delete('produtos/{produto}/fotos/{foto}', [ProdutoFotoController::class, 'destroy'])->name('produtos.fotos.destroy');

        // Fase 2: pedidos do site (RF74).
        Route::get('pedidos', [PedidoSiteController::class, 'index'])->name('pedidos.index');
        Route::get('pedidos/{pedido}', [PedidoSiteController::class, 'show'])->name('pedidos.show');
        Route::post('pedidos/{pedido}/{acao}', [PedidoSiteController::class, 'acao'])
            ->whereIn('acao', ['separar', 'etiqueta', 'enviar', 'retirada', 'entregue', 'cancelar'])->name('pedidos.acao');

        // Fase 2: site da loja.
        Route::get('site', [ConfiguracaoSiteController::class, 'edit'])->name('site.edit');
        Route::put('site', [ConfiguracaoSiteController::class, 'update'])->name('site.update');
        Route::put('site/dominio', [ConfiguracaoSiteController::class, 'dominio'])->name('site.dominio');
        Route::post('site/dominio/verificar', [ConfiguracaoSiteController::class, 'verificarDominio'])->middleware('throttle:10,1')->name('site.dominio.verificar');
        Route::get('site/pagamento', [ConfiguracaoSiteController::class, 'pagamento'])->name('site.pagamento');
        Route::put('site/pagamento', [ConfiguracaoSiteController::class, 'salvarPagamento'])->name('site.pagamento.update');
        Route::post('site/pagamento/testar', [ConfiguracaoSiteController::class, 'testarContas'])->middleware('throttle:10,1')->name('site.pagamento.testar');
        Route::get('site/aparencia', [ConfiguracaoSiteController::class, 'aparencia'])->name('site.aparencia');
        Route::put('site/aparencia', [ConfiguracaoSiteController::class, 'salvarAparencia'])->name('site.aparencia.update');
        Route::post('site/logo', [ConfiguracaoSiteController::class, 'logo'])->name('site.logo');
        Route::delete('site/logo', [ConfiguracaoSiteController::class, 'removerLogo'])->name('site.logo.destroy');
        Route::post('site/banners', [ConfiguracaoSiteController::class, 'criarBanner'])->name('site.banners.store');
        Route::put('site/banners/ordem', [ConfiguracaoSiteController::class, 'ordenarBanners'])->name('site.banners.ordenar');
        Route::post('site/banners/{banner}', [ConfiguracaoSiteController::class, 'atualizarBanner'])->name('site.banners.update');
        Route::delete('site/banners/{banner}', [ConfiguracaoSiteController::class, 'apagarBanner'])->name('site.banners.destroy');
        Route::patch('produtos/{produto}/situacao', [ProdutoController::class, 'alternarSituacao'])->name('produtos.situacao');
        Route::get('etiquetas', EtiquetaController::class)->name('etiquetas');

        // RF36–RF40, RF53
        Route::get('relatorios', RelatorioController::class)->name('relatorios');

        // RF75: NFC-e.
        Route::get('loja/fiscal', [FiscalController::class, 'edit'])->name('fiscal.edit');
        Route::put('loja/fiscal', [FiscalController::class, 'update'])->name('fiscal.update');
        Route::post('loja/fiscal/ibpt', [FiscalController::class, 'ibpt'])->name('fiscal.ibpt');
        Route::get('nfce', [NfceController::class, 'index'])->name('nfce.index');
        Route::post('vendas/{venda}/nfce', [NfceController::class, 'emitir'])->name('nfce.emitir');
        Route::post('nfce/{nota}/transmitir', [NfceController::class, 'transmitir'])->name('nfce.transmitir');

        // RF48: só o administrador cancela venda.
        Route::post('vendas/{venda}/cancelar', [VendaController::class, 'cancelar'])->name('vendas.cancelar');

        // RF28: ajuste com motivo.
        Route::post('estoque/{produto}/ajuste', [EstoqueController::class, 'ajustar'])->name('estoque.ajustar');

        // RF11, RF25: entrada manual.
        Route::get('entradas', [EntradaController::class, 'index'])->name('entradas.index');
        Route::get('entradas/nova', [EntradaController::class, 'create'])->name('entradas.create');
        Route::get('entradas/buscar', [EntradaController::class, 'buscar'])->name('entradas.buscar');
        Route::post('entradas', [EntradaController::class, 'store'])->name('entradas.store');
        Route::get('entradas/{entrada}', [EntradaController::class, 'show'])->name('entradas.show');

        // RF12, RF13, RF19: notas de fornecedor pelo XML.
        Route::get('notas', [NotaEntradaController::class, 'index'])->name('notas.index');
        Route::post('notas', [NotaEntradaController::class, 'store'])->name('notas.store');

        // RF21, RF22: nota pelo código de barras do DANFE.
        Route::post('notas/sefaz', [SefazController::class, 'buscar'])->name('sefaz.buscar');
        Route::post('notas/sefaz/{consulta}/tentar', [SefazController::class, 'tentar'])->name('sefaz.tentar');
        Route::delete('notas/sefaz/{consulta}', [SefazController::class, 'destroy'])->name('sefaz.destroy');
        Route::get('notas/{nota}', [NotaEntradaController::class, 'show'])->name('notas.show');

        // RF14–RF18: conferência da nota.
        Route::scopeBindings()->group(function () {
            Route::post('notas/{nota}/itens/{item}/destinos', [ConferenciaNotaController::class, 'destinos'])->name('notas.itens.destinos');
            Route::patch('notas/{nota}/itens/{item}/ignorar', [ConferenciaNotaController::class, 'ignorar'])->name('notas.itens.ignorar');
        });
        Route::post('notas/{nota}/produtos', [ConferenciaNotaController::class, 'produto'])->name('notas.produtos');
        Route::post('notas/{nota}/confirmar', [ConferenciaNotaController::class, 'confirmar'])->name('notas.confirmar');
        Route::post('notas/{nota}/descartar', [ConferenciaNotaController::class, 'descartar'])->name('notas.descartar');
        Route::post('notas/{nota}/reabrir', [ConferenciaNotaController::class, 'reabrir'])->name('notas.reabrir');

        Route::get('categorias', [CategoriaController::class, 'index'])->name('categorias.index');
        Route::get('categorias/nova', [CategoriaController::class, 'create'])->name('categorias.create');
        Route::post('categorias', [CategoriaController::class, 'store'])->name('categorias.store');
        Route::get('categorias/{categoria}/editar', [CategoriaController::class, 'edit'])->name('categorias.edit');
        Route::put('categorias/{categoria}', [CategoriaController::class, 'update'])->name('categorias.update');
        Route::patch('categorias/{categoria}/situacao', [CategoriaController::class, 'alternarSituacao'])->name('categorias.situacao');

        Route::get('fornecedores', [FornecedorController::class, 'index'])->name('fornecedores.index');
        Route::get('fornecedores/novo', [FornecedorController::class, 'create'])->name('fornecedores.create');
        Route::post('fornecedores', [FornecedorController::class, 'store'])->name('fornecedores.store');
        Route::get('fornecedores/{fornecedor}/editar', [FornecedorController::class, 'edit'])->name('fornecedores.edit');
        Route::put('fornecedores/{fornecedor}', [FornecedorController::class, 'update'])->name('fornecedores.update');
        Route::patch('fornecedores/{fornecedor}/situacao', [FornecedorController::class, 'alternarSituacao'])->name('fornecedores.situacao');

        // RF03
        Route::get('usuarios', [UsuarioController::class, 'index'])->name('usuarios.index');
        Route::get('usuarios/novo', [UsuarioController::class, 'create'])->name('usuarios.create');
        Route::post('usuarios', [UsuarioController::class, 'store'])->name('usuarios.store');
        Route::get('usuarios/{usuario}/editar', [UsuarioController::class, 'edit'])->name('usuarios.edit');
        Route::put('usuarios/{usuario}', [UsuarioController::class, 'update'])->name('usuarios.update');
        Route::patch('usuarios/{usuario}/situacao', [UsuarioController::class, 'alternarSituacao'])->name('usuarios.situacao');

        Route::get('loja', [LojaController::class, 'edit'])->name('loja.edit');
        Route::put('loja', [LojaController::class, 'update'])->name('loja.update');

        Route::get('caixas', [CaixaController::class, 'index'])->name('caixas.index');
        Route::post('vales/{vale}/cancelar', [TrocaController::class, 'cancelarVale'])->name('vales.cancelar');

        // LGPD: cópia e exclusão dos dados pessoais do cliente.
        Route::get('clientes/{cliente}/dados', [ClienteController::class, 'exportar'])->name('clientes.dados');
        Route::delete('clientes/{cliente}/dados', [ClienteController::class, 'anonimizar'])->name('clientes.anonimizar');

        // Portabilidade: todos os dados da loja num .zip.
        Route::get('loja/exportar', ExportacaoController::class)->name('loja.exportar');

        // RF65: mensalidade do Alinhavo.
        Route::get('loja/assinatura', AssinaturaController::class)->name('assinatura');

        // RF23: certificado A1.
        Route::get('loja/certificado', [CertificadoController::class, 'edit'])->name('certificado.edit');
        Route::post('loja/certificado', [CertificadoController::class, 'update'])->name('certificado.update');
        Route::put('loja/sefaz', [CertificadoController::class, 'configurar'])->name('sefaz.configurar');
        Route::delete('loja/certificado', [CertificadoController::class, 'destroy'])->name('certificado.destroy');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
require __DIR__.'/plataforma.php';
