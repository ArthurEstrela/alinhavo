<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lojas', function (Blueprint $table) {
            // Abrir o caixa com o troco e fechar conferindo. Desligado, o caixa vende sem abertura.
            $table->boolean('controle_caixa')->default(true);
        });

        // Um caixa (gaveta) aberto por loja de cada vez: da abertura ao fechamento.
        Schema::create('caixas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->unsignedInteger('numero');
            $table->foreignId('aberto_por')->constrained('users');
            $table->timestamp('aberto_em');
            $table->decimal('troco_inicial', 12, 2)->default(0);
            $table->string('observacao_abertura')->nullable();
            $table->foreignId('fechado_por')->nullable()->constrained('users');
            $table->timestamp('fechado_em')->nullable();
            $table->json('esperado')->nullable(); // por forma, no fechamento (retrato daquela hora)
            $table->json('contado')->nullable();
            $table->decimal('diferenca_dinheiro', 12, 2)->nullable(); // contado − esperado: + sobra, − falta
            $table->string('observacao_fechamento')->nullable();
            $table->timestamps();

            $table->unique(['loja_id', 'numero']);
            $table->index(['loja_id', 'fechado_em']);
        });

        // Dinheiro que entra ou sai da gaveta sem ser venda.
        Schema::create('caixa_movimentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->foreignId('caixa_id')->constrained('caixas')->cascadeOnDelete();
            $table->string('tipo', 20); // sangria | suprimento | devolucao
            $table->decimal('valor', 12, 2);
            $table->string('motivo');
            $table->foreignId('user_id')->constrained('users');
            $table->nullableMorphs('origem'); // venda cancelada ou troca que devolveu dinheiro
            $table->timestamps();
        });

        Schema::table('vendas', function (Blueprint $table) {
            $table->foreignId('caixa_id')->nullable()->after('loja_id')->constrained('caixas')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('vendas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('caixa_id');
        });
        Schema::dropIfExists('caixa_movimentos');
        Schema::dropIfExists('caixas');
        Schema::table('lojas', function (Blueprint $table) {
            $table->dropColumn('controle_caixa');
        });
    }
};
