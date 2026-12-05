<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Contas da própria loja: o dinheiro e as etiquetas são dela, não do Alinhavo.
        Schema::table('lojas', function (Blueprint $table) {
            $table->text('mp_access_token')->nullable(); // criptografado
            $table->string('mp_public_key')->nullable();
            $table->text('me_token')->nullable(); // Melhor Envio, criptografado
            $table->boolean('me_sandbox')->default(false);
            $table->json('frete_config')->nullable(); // CEP de origem, embalagem, retirada, frete grátis
        });

        Schema::table('produtos', function (Blueprint $table) {
            $table->unsignedInteger('peso_gramas')->nullable(); // vazio: usa o peso padrão da loja
        });

        // Venda que veio do site não tem vendedor no balcão.
        Schema::table('vendas', function (Blueprint $table) {
            $table->foreignId('vendedor_id')->nullable()->change();
            $table->foreignId('registrada_por')->nullable()->change();
        });

        // RF68–RF71: pedido do site.
        Schema::create('pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->unsignedInteger('numero');
            $table->string('token', 40)->unique(); // endereço público do pedido para o cliente
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('venda_id')->nullable()->constrained('vendas')->nullOnDelete();
            $table->string('situacao', 30); // aguardando_pagamento, pago, em_separacao, enviado, pronto_retirada, entregue, cancelado, expirado
            // Quem comprou (cópia, como estava no pedido)
            $table->string('nome');
            $table->string('cpf', 11);
            $table->string('email');
            $table->string('telefone', 20)->nullable();
            // Entrega
            $table->string('entrega', 20); // envio | retirada
            $table->string('cep', 8)->nullable();
            $table->string('logradouro')->nullable();
            $table->string('numero_endereco', 20)->nullable();
            $table->string('complemento')->nullable();
            $table->string('bairro')->nullable();
            $table->string('cidade')->nullable();
            $table->string('uf', 2)->nullable();
            $table->unsignedInteger('frete_servico')->nullable();
            $table->string('frete_nome')->nullable();
            $table->unsignedSmallInteger('frete_prazo')->nullable(); // dias úteis
            // Valores
            $table->decimal('subtotal', 12, 2);
            $table->decimal('frete', 10, 2)->default(0);
            $table->decimal('total', 12, 2);
            // Pagamento (Mercado Pago)
            $table->string('forma_pagamento', 20); // pix | cartao
            $table->unsignedTinyInteger('parcelas')->default(1);
            $table->string('mp_pagamento_id')->nullable()->index();
            $table->string('mp_status', 30)->nullable();
            $table->string('mp_detalhe')->nullable();
            $table->text('pix_copia_cola')->nullable();
            $table->longText('pix_qr_base64')->nullable();
            $table->timestamp('reserva_ate')->nullable(); // peças guardadas até
            $table->timestamp('pago_em')->nullable();
            $table->timestamp('cancelado_em')->nullable();
            $table->string('motivo_cancelamento')->nullable();
            $table->timestamps();

            $table->unique(['loja_id', 'numero']);
            $table->index(['situacao', 'reserva_ate']);
        });

        Schema::create('pedido_itens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('variacao_id')->constrained('variacoes');
            $table->string('descricao');
            $table->unsignedInteger('quantidade');
            $table->decimal('preco_unitario', 10, 2);
            $table->decimal('custo_unitario', 10, 2)->nullable();
            $table->decimal('total', 12, 2);
            $table->timestamps();
        });

        Schema::create('pedido_eventos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            $table->string('situacao', 30);
            $table->string('detalhe')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pedido_eventos');
        Schema::dropIfExists('pedido_itens');
        Schema::dropIfExists('pedidos');
        Schema::table('produtos', fn (Blueprint $table) => $table->dropColumn('peso_gramas'));
        Schema::table('lojas', fn (Blueprint $table) => $table->dropColumn(['mp_access_token', 'mp_public_key', 'me_token', 'me_sandbox', 'frete_config']));
    }
};
