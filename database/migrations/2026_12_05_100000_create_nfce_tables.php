<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 1.5: NFC-e (modelo 65) emitida no caixa (RF75).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Dados fiscais do emitente e configuração da NFC-e, por loja.
        Schema::table('lojas', function (Blueprint $table) {
            $table->string('inscricao_estadual', 14)->nullable();
            $table->unsignedTinyInteger('regime_tributario')->default(1); // CRT: 1 Simples, 3 Normal, 4 MEI
            $table->string('logradouro')->nullable();
            $table->string('numero', 20)->nullable();
            $table->string('complemento')->nullable();
            $table->string('bairro')->nullable();
            $table->string('municipio')->nullable();
            $table->string('codigo_municipio', 7)->nullable(); // IBGE
            $table->string('cep', 8)->nullable();
            $table->string('telefone', 20)->nullable();

            $table->boolean('nfce_ativa')->default(false);
            $table->unsignedSmallInteger('nfce_serie')->default(1);
            $table->unsignedInteger('nfce_proximo_numero')->default(1);
            $table->string('nfce_csc_id', 6)->nullable();
            $table->text('nfce_csc')->nullable(); // criptografado
            $table->string('nfce_csosn', 3)->default('102');
            $table->string('nfce_cst_pis_cofins', 2)->default('49');
            $table->string('nfce_tipo_pix', 2)->default('20'); // 20 Pix estático (chave/QR fixo), 17 Pix dinâmico (maquininha)
            $table->unsignedSmallInteger('nfce_prazo_cancelamento')->default(30); // minutos
        });

        Schema::create('notas_consumidor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->foreignId('venda_id')->unique()->constrained('vendas')->cascadeOnDelete();
            $table->unsignedSmallInteger('serie');
            $table->unsignedInteger('numero');
            $table->string('chave', 44)->nullable();
            // autorizada | contingencia (emitida offline, falta transmitir) | rejeitada | cancelada
            $table->string('situacao');
            $table->unsignedTinyInteger('tipo_emissao')->default(1); // 1 normal, 9 contingência offline
            $table->string('status_sefaz', 4)->nullable();
            $table->string('mensagem', 500)->nullable();
            $table->string('protocolo', 20)->nullable();
            $table->timestamp('emitida_em');
            $table->timestamp('autorizada_em')->nullable();
            $table->text('url_qrcode')->nullable();
            $table->string('url_consulta')->nullable();
            $table->longText('xml')->nullable();
            $table->unsignedSmallInteger('tentativas')->default(0);
            $table->timestamp('cancelada_em')->nullable();
            $table->string('protocolo_cancelamento', 20)->nullable();
            $table->timestamps();

            $table->unique(['loja_id', 'serie', 'numero']);
            $table->index(['loja_id', 'situacao']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notas_consumidor');
        Schema::table('lojas', function (Blueprint $table) {
            $table->dropColumn([
                'inscricao_estadual', 'regime_tributario', 'logradouro', 'numero', 'complemento', 'bairro', 'municipio',
                'codigo_municipio', 'cep', 'telefone', 'nfce_ativa', 'nfce_serie', 'nfce_proximo_numero', 'nfce_csc_id',
                'nfce_csc', 'nfce_csosn', 'nfce_cst_pis_cofins', 'nfce_tipo_pix', 'nfce_prazo_cancelamento',
            ]);
        });
    }
};
