<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lojas', function (Blueprint $table) {
            $table->unsignedSmallInteger('prazo_troca_dias')->default(30); // vendedor troca dentro do prazo; depois, só administrador
            $table->unsignedSmallInteger('validade_vale_dias')->default(90);
        });

        // Troca ou devolução no balcão: peças de uma venda voltam ao estoque.
        Schema::create('trocas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->unsignedInteger('numero');
            $table->foreignId('venda_id')->constrained('vendas');
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users');
            $table->string('destino', 20); // vale | dinheiro
            $table->string('motivo', 40);
            $table->string('observacao')->nullable();
            $table->decimal('valor', 12, 2);
            $table->timestamps();

            $table->unique(['loja_id', 'numero']);
        });

        Schema::create('troca_itens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('troca_id')->constrained('trocas')->cascadeOnDelete();
            $table->foreignId('venda_item_id')->constrained('venda_itens');
            $table->foreignId('variacao_id')->constrained('variacoes');
            $table->unsignedInteger('quantidade');
            $table->decimal('valor_unitario', 10, 2); // o que o cliente pagou pela peça, já com o desconto da venda
            $table->decimal('total', 12, 2);
            $table->timestamps();
        });

        // Vale-troca: crédito do cliente, usado como forma de pagamento no caixa.
        Schema::create('vales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->string('codigo', 12);
            $table->foreignId('troca_id')->nullable()->constrained('trocas')->nullOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->decimal('valor', 12, 2);
            $table->decimal('saldo', 12, 2);
            $table->date('validade');
            $table->timestamp('cancelado_em')->nullable();
            $table->timestamps();

            $table->unique(['loja_id', 'codigo']);
        });

        Schema::table('venda_pagamentos', function (Blueprint $table) {
            $table->foreignId('vale_id')->nullable()->constrained('vales')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('venda_pagamentos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vale_id');
        });
        Schema::dropIfExists('vales');
        Schema::dropIfExists('troca_itens');
        Schema::dropIfExists('trocas');
        Schema::table('lojas', fn (Blueprint $table) => $table->dropColumn(['prazo_troca_dias', 'validade_vale_dias']));
    }
};
