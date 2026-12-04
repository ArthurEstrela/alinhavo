<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 3: estoque (RF24–RF30), entrada manual (RF11) e notas importadas (RF12, RF13).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Saldo atual de cada variação. O histórico fica em movimentacoes_estoque.
        Schema::table('variacoes', function (Blueprint $table) {
            $table->integer('quantidade')->default(0);
        });

        if (DB::getDriverName() === 'pgsql') {
            // Última barreira: o banco recusa estoque negativo (RF30).
            DB::statement('ALTER TABLE variacoes ADD CONSTRAINT variacoes_quantidade_nao_negativa CHECK (quantidade >= 0)');
        }

        // RF29: estoque mínimo por produto (vale para cada variação); sem valor, usa o da loja.
        Schema::table('produtos', function (Blueprint $table) {
            $table->unsignedInteger('estoque_minimo')->nullable();
        });

        Schema::table('lojas', function (Blueprint $table) {
            $table->unsignedInteger('estoque_minimo_padrao')->default(2);
        });

        // Cabeçalho de cada entrada de mercadoria (manual ou por nota).
        Schema::create('entradas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->string('origem'); // manual | nota
            $table->foreignId('fornecedor_id')->nullable()->constrained('fornecedores')->nullOnDelete();
            $table->foreignId('usuario_id')->constrained('users');
            $table->text('observacao')->nullable();
            $table->timestamps();

            $table->index(['loja_id', 'created_at']);
        });

        Schema::create('entrada_itens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entrada_id')->constrained('entradas')->cascadeOnDelete();
            $table->foreignId('variacao_id')->constrained('variacoes');
            $table->unsignedInteger('quantidade');
            $table->decimal('custo_unitario', 10, 2)->nullable();
            $table->timestamps();
        });

        // Livro-razão do estoque: toda mudança de saldo deixa uma linha aqui.
        Schema::create('movimentacoes_estoque', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->foreignId('variacao_id')->constrained('variacoes');
            $table->string('tipo');
            $table->integer('quantidade'); // positiva entra, negativa sai
            $table->integer('saldo'); // saldo da variação logo depois
            $table->string('motivo')->nullable();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->nullableMorphs('origem'); // entrada, venda, pedido…
            $table->string('lote', 20)->nullable();
            $table->date('validade')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['loja_id', 'variacao_id', 'id']);
        });

        // Notas fiscais de fornecedor lidas pelo sistema (XML ou SEFAZ).
        Schema::create('notas_entrada', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->string('chave', 44);
            $table->string('numero', 9);
            $table->string('serie', 3)->nullable();
            $table->timestamp('emitida_em')->nullable();
            $table->string('emitente_cnpj', 14);
            $table->string('emitente_nome');
            $table->string('destinatario_cnpj', 14)->nullable();
            $table->foreignId('fornecedor_id')->nullable()->constrained('fornecedores')->nullOnDelete();
            $table->decimal('valor_total', 12, 2);
            $table->string('situacao')->default('pendente'); // pendente | confirmada | descartada
            $table->string('origem')->default('xml'); // xml | sefaz
            $table->foreignId('entrada_id')->nullable()->constrained('entradas')->nullOnDelete();
            $table->foreignId('usuario_id')->constrained('users');
            $table->longText('xml');
            $table->timestamps();

            $table->unique(['loja_id', 'chave']); // RF19: a mesma nota não entra duas vezes
        });

        Schema::create('notas_entrada_itens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nota_entrada_id')->constrained('notas_entrada')->cascadeOnDelete();
            $table->unsignedSmallInteger('numero_item');
            $table->string('codigo_fornecedor', 60); // cProd
            $table->string('ean', 14)->nullable(); // cEAN (nulo quando "SEM GTIN")
            $table->string('descricao');
            $table->string('ncm', 8)->nullable();
            $table->string('cfop', 4)->nullable();
            $table->string('unidade', 6)->nullable();
            $table->decimal('quantidade', 12, 4);
            $table->decimal('valor_unitario', 16, 6);
            $table->decimal('valor_total', 12, 2);
            $table->string('lote', 20)->nullable();
            $table->date('validade')->nullable();
            $table->foreignId('variacao_id')->nullable()->constrained('variacoes')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notas_entrada_itens');
        Schema::dropIfExists('notas_entrada');
        Schema::dropIfExists('movimentacoes_estoque');
        Schema::dropIfExists('entrada_itens');
        Schema::dropIfExists('entradas');

        Schema::table('lojas', fn (Blueprint $t) => $t->dropColumn('estoque_minimo_padrao'));
        Schema::table('produtos', fn (Blueprint $t) => $t->dropColumn('estoque_minimo'));

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE variacoes DROP CONSTRAINT IF EXISTS variacoes_quantidade_nao_negativa');
        }

        Schema::table('variacoes', fn (Blueprint $t) => $t->dropColumn('quantidade'));
    }
};
