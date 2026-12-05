<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Quem suspendeu: "plataforma" (operador) ou "cobranca" (mensalidade vencida).
        // Só a suspensão por cobrança é desfeita sozinha quando a loja paga.
        Schema::table('lojas', function (Blueprint $table) {
            $table->string('suspensa_por', 20)->nullable();
        });

        // A mensalidade de cada loja (RF65).
        Schema::create('assinaturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->unique()->constrained('lojas')->cascadeOnDelete();
            $table->decimal('valor_mensal', 10, 2);
            $table->unsignedTinyInteger('dia_vencimento'); // 1 a 28
            $table->date('inicio_cobranca'); // vencimento da primeira fatura; antes disso é grátis
            $table->string('situacao', 20)->default('ativa'); // ativa | cancelada
            $table->string('gateway_cliente_id')->nullable();
            $table->timestamp('cancelada_em')->nullable();
            $table->timestamps();
        });

        Schema::create('faturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->foreignId('assinatura_id')->constrained('assinaturas')->cascadeOnDelete();
            $table->string('referencia', 7); // 2027-04
            $table->decimal('valor', 10, 2);
            $table->date('vencimento');
            $table->string('situacao', 20)->default('aberta'); // aberta | paga | cancelada
            $table->timestamp('paga_em')->nullable();
            $table->string('forma_pagamento', 30)->nullable();
            $table->string('gateway', 20);
            $table->string('gateway_id')->nullable()->unique();
            $table->string('link_pagamento')->nullable();
            $table->string('observacao')->nullable();
            $table->json('avisos')->nullable(); // avisos já mandados: criada, vence_hoje, vencida, suspensao
            $table->timestamps();

            $table->unique(['assinatura_id', 'referencia']);
            $table->index(['situacao', 'vencimento']);
        });

        // Notificações recebidas do gateway (o Asaas pode mandar o mesmo evento mais de uma vez).
        Schema::create('eventos_gateway', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 20);
            $table->string('evento_id');
            $table->string('tipo');
            $table->json('dados');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['gateway', 'evento_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eventos_gateway');
        Schema::dropIfExists('faturas');
        Schema::dropIfExists('assinaturas');
        Schema::table('lojas', fn (Blueprint $table) => $table->dropColumn('suspensa_por'));
    }
};
