<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 4: conferência da nota (RF14–RF18, RF20).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Para onde vai cada item da nota. Um item pode ser dividido em vários
        // tamanhos/cores (ex.: "10 camisetas sortidas" → 3 P, 4 M, 3 G).
        Schema::create('nota_item_destinos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nota_entrada_item_id')->constrained('notas_entrada_itens')->cascadeOnDelete();
            $table->foreignId('variacao_id')->constrained('variacoes');
            $table->unsignedInteger('quantidade');
            $table->timestamps();

            $table->unique(['nota_entrada_item_id', 'variacao_id']);
        });

        // RF16: código do produto no fornecedor (cProd) → variação, para as próximas notas.
        Schema::create('vinculos_fornecedor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->string('fornecedor_cnpj', 14);
            $table->string('codigo_fornecedor', 60);
            $table->foreignId('variacao_id')->constrained('variacoes')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['loja_id', 'fornecedor_cnpj', 'codigo_fornecedor']);
        });

        Schema::table('notas_entrada_itens', function (Blueprint $table) {
            $table->boolean('ignorado')->default(false); // RF18: excluir item da entrada
        });

        Schema::table('notas_entrada', function (Blueprint $table) {
            $table->timestamp('conferida_em')->nullable();
            $table->foreignId('conferida_por')->nullable()->constrained('users')->nullOnDelete();
        });

        // O vínculo único da S3 vira o primeiro destino do item.
        $agora = now();
        foreach (DB::table('notas_entrada_itens')->whereNotNull('variacao_id')->get() as $item) {
            DB::table('nota_item_destinos')->insert([
                'nota_entrada_item_id' => $item->id,
                'variacao_id' => $item->variacao_id,
                'quantidade' => max(1, (int) round((float) $item->quantidade)),
                'created_at' => $agora,
                'updated_at' => $agora,
            ]);
        }

        Schema::table('notas_entrada_itens', function (Blueprint $table) {
            $table->dropConstrainedForeignId('variacao_id');
        });
    }

    public function down(): void
    {
        Schema::table('notas_entrada_itens', function (Blueprint $table) {
            $table->foreignId('variacao_id')->nullable()->constrained('variacoes')->nullOnDelete();
            $table->dropColumn('ignorado');
        });
        Schema::table('notas_entrada', function (Blueprint $table) {
            $table->dropConstrainedForeignId('conferida_por');
            $table->dropColumn('conferida_em');
        });
        Schema::dropIfExists('vinculos_fornecedor');
        Schema::dropIfExists('nota_item_destinos');
    }
};
