<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 5: certificado A1 da loja (RF23, RF64) e busca de notas na SEFAZ (RF21, RF22).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lojas', function (Blueprint $table) {
            $table->string('uf', 2)->default('GO');
            $table->unsignedTinyInteger('ambiente_sefaz')->default(1); // 1 produção, 2 homologação
        });

        // Um certificado por loja; renovar substitui. Arquivo e senha criptografados com a APP_KEY.
        Schema::create('certificados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->unique()->constrained('lojas')->cascadeOnDelete();
            $table->text('pfx');
            $table->text('senha');
            $table->string('cnpj', 14);
            $table->string('titular');
            $table->timestamp('valido_de');
            $table->timestamp('valido_ate');
            $table->foreignId('enviado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Cada chave lida no DANFE vira uma consulta. Quando a SEFAZ ainda não libera o XML,
        // o sistema tenta de novo sozinho (comando alinhavo:consultar-sefaz).
        Schema::create('consultas_sefaz', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->string('chave', 44);
            $table->string('situacao')->default('aguardando'); // aguardando | concluida | erro
            $table->unsignedSmallInteger('tentativas')->default(0);
            $table->string('ultimo_status', 4)->nullable(); // cStat da SEFAZ
            $table->string('mensagem')->nullable();
            $table->timestamp('ciencia_em')->nullable();
            $table->timestamp('proxima_tentativa_em')->nullable();
            $table->foreignId('nota_entrada_id')->nullable()->constrained('notas_entrada')->nullOnDelete();
            $table->foreignId('usuario_id')->constrained('users');
            $table->timestamps();

            $table->unique(['loja_id', 'chave']);
            $table->index(['situacao', 'proxima_tentativa_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultas_sefaz');
        Schema::dropIfExists('certificados');
        Schema::table('lojas', fn (Blueprint $t) => $t->dropColumn(['uf', 'ambiente_sefaz']));
    }
};
