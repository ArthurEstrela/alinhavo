<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 2: cadastros (RF04–RF10, RF31–RF34).
 */
return new class extends Migration
{
    public function up(): void
    {
        // RF08: margem usada para sugerir o preço de venda.
        Schema::table('lojas', function (Blueprint $table) {
            $table->decimal('margem_padrao', 6, 2)->default(100);
        });

        // A categoria define como os produtos dela variam.
        // Moda: "Tamanho" com a grade P/M/G/GG e "Cor" livre.
        // No futuro (beleza): "Volume", "Tom", com validade e lote.
        Schema::create('categorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->string('nome');
            $table->string('atributo1')->nullable()->default('Tamanho');
            $table->string('atributo2')->nullable()->default('Cor');
            $table->json('grade')->nullable();
            $table->boolean('usa_validade')->default(false);
            $table->boolean('ativa')->default(true);
            $table->timestamps();

            $table->unique(['loja_id', 'nome']);
        });

        // RF04, RF05
        Schema::create('fornecedores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            // Sem pontuação, em maiúsculas: aceita CNPJ numérico e alfanumérico.
            $table->string('cnpj', 14);
            $table->string('razao_social');
            $table->string('nome_fantasia')->nullable();
            $table->string('telefone', 20)->nullable();
            $table->string('email')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->unique(['loja_id', 'cnpj']);
        });

        // RF31–RF34
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->string('nome');
            $table->string('cpf', 11); // só dígitos
            $table->string('telefone', 20);
            $table->string('email')->nullable();
            $table->timestamps();

            $table->unique(['loja_id', 'cpf']); // RF32
            $table->index(['loja_id', 'nome']);
        });

        // RF06, RF07, RF09
        Schema::create('produtos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->unsignedInteger('codigo'); // código interno, sequencial por loja
            $table->foreignId('categoria_id')->constrained('categorias');
            $table->foreignId('fornecedor_id')->nullable()->constrained('fornecedores')->nullOnDelete();
            $table->string('nome');
            $table->text('descricao')->nullable();
            $table->string('ncm', 8)->nullable();
            $table->decimal('preco_custo', 10, 2)->default(0);
            $table->decimal('preco_venda', 10, 2);
            $table->boolean('exibir_no_site')->default(true);
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->unique(['loja_id', 'codigo']);
            $table->index(['loja_id', 'nome']);
        });

        // Cada combinação de tamanho e cor é uma variação, com o próprio código de barras.
        Schema::create('variacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->foreignId('produto_id')->constrained('produtos')->cascadeOnDelete();
            $table->string('valor1')->nullable(); // ex.: M
            $table->string('valor2')->nullable(); // ex.: Preta
            $table->string('ean', 14)->nullable(); // código de barras do fabricante
            $table->string('codigo_barras', 13)->nullable()->unique(); // EAN-13 interno (prefixo 2)
            $table->boolean('ativa')->default(true);
            $table->timestamps();

            $table->unique(['produto_id', 'valor1', 'valor2']);
            $table->index(['loja_id', 'ean']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('variacoes');
        Schema::dropIfExists('produtos');
        Schema::dropIfExists('clientes');
        Schema::dropIfExists('fornecedores');
        Schema::dropIfExists('categorias');

        Schema::table('lojas', function (Blueprint $table) {
            $table->dropColumn('margem_padrao');
        });
    }
};
