<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 6: venda no balcão (RF41–RF52) e baixa no estoque (RF26, RF27).
 */
return new class extends Migration
{
    public function up(): void
    {
        // RF46: limite de desconto do vendedor, em % do total (administrador não tem limite).
        Schema::table('lojas', function (Blueprint $table) {
            $table->decimal('desconto_maximo_vendedor', 5, 2)->default(10);
            $table->unsignedTinyInteger('parcelas_maximas')->default(4);
        });

        Schema::create('vendas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->unsignedInteger('numero');
            $table->string('canal')->default('loja'); // loja | site (fase 2)
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('vendedor_id')->constrained('users');
            $table->foreignId('registrada_por')->constrained('users');
            $table->string('situacao')->default('concluida'); // concluida | cancelada
            $table->decimal('subtotal', 12, 2);
            $table->decimal('desconto', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->decimal('troco', 12, 2)->default(0);
            $table->text('observacao')->nullable();
            $table->timestamp('cancelada_em')->nullable();
            $table->foreignId('cancelada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_cancelamento')->nullable();
            $table->timestamps();

            $table->unique(['loja_id', 'numero']);
            $table->index(['loja_id', 'created_at']);
        });

        Schema::create('venda_itens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venda_id')->constrained('vendas')->cascadeOnDelete();
            $table->foreignId('variacao_id')->constrained('variacoes');
            $table->unsignedInteger('quantidade');
            $table->decimal('preco_unitario', 10, 2);
            $table->decimal('custo_unitario', 10, 2)->nullable(); // para margem nos relatórios
            $table->decimal('total', 12, 2);
            $table->timestamps();
        });

        Schema::create('venda_pagamentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venda_id')->constrained('vendas')->cascadeOnDelete();
            $table->string('forma'); // dinheiro | debito | credito | pix
            $table->decimal('valor', 12, 2); // quanto foi para a venda (sem o troco)
            $table->decimal('recebido', 12, 2)->nullable(); // dinheiro entregue pelo cliente
            $table->unsignedTinyInteger('parcelas')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('venda_pagamentos');
        Schema::dropIfExists('venda_itens');
        Schema::dropIfExists('vendas');
        Schema::table('lojas', fn (Blueprint $t) => $t->dropColumn(['desconto_maximo_vendedor', 'parcelas_maximas']));
    }
};
