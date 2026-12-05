<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Quem administra a plataforma (o desenvolvedor e a equipe dele). Fica separado dos
        // usuários das lojas: não pertence a loja nenhuma e entra por /plataforma.
        Schema::create('operadores', function (Blueprint $table) {
            $table->id();
            $table->string('nome');
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->boolean('ativo')->default(true);
            $table->timestamp('ultimo_acesso_em')->nullable();
            $table->timestamps();
        });

        Schema::table('lojas', function (Blueprint $table) {
            $table->timestamp('suspensa_em')->nullable();
            $table->string('motivo_suspensao')->nullable();
        });

        // O que a plataforma fez em cada loja (criou, suspendeu, reativou...).
        Schema::create('eventos_plataforma', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->foreignId('operador_id')->nullable()->constrained('operadores')->nullOnDelete();
            $table->string('acao');
            $table->string('detalhe')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['loja_id', 'created_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('ultimo_acesso_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('ultimo_acesso_em'));
        Schema::dropIfExists('eventos_plataforma');
        Schema::table('lojas', fn (Blueprint $table) => $table->dropColumn(['suspensa_em', 'motivo_suspensao']));
        Schema::dropIfExists('operadores');
    }
};
