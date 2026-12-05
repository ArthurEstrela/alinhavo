<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lei 12.741/2012: tabela do IBPT (De Olho no Imposto) baixada pela loja, por UF.
        Schema::create('ibpt_aliquotas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->string('ncm', 8);
            $table->string('ex', 3)->default('');
            $table->decimal('nacional', 6, 2); // federal, produto nacional
            $table->decimal('importado', 6, 2); // federal, produto importado
            $table->decimal('estadual', 6, 2);
            $table->decimal('municipal', 6, 2);

            $table->index(['loja_id', 'ncm']);
        });

        Schema::table('lojas', function (Blueprint $table) {
            $table->string('ibpt_versao', 20)->nullable();
            $table->string('ibpt_chave', 20)->nullable();
            $table->string('ibpt_fonte', 60)->nullable();
            $table->date('ibpt_vigencia_inicio')->nullable();
            $table->date('ibpt_vigencia_fim')->nullable();
            $table->timestamp('ibpt_importada_em')->nullable();
        });

        Schema::table('notas_consumidor', function (Blueprint $table) {
            $table->json('tributos')->nullable(); // federal, estadual, municipal e o texto que foi na nota
        });
    }

    public function down(): void
    {
        Schema::table('notas_consumidor', fn (Blueprint $table) => $table->dropColumn('tributos'));
        Schema::table('lojas', fn (Blueprint $table) => $table->dropColumn([
            'ibpt_versao', 'ibpt_chave', 'ibpt_fonte', 'ibpt_vigencia_inicio', 'ibpt_vigencia_fim', 'ibpt_importada_em',
        ]));
        Schema::dropIfExists('ibpt_aliquotas');
    }
};
