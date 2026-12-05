<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Versão dos Termos de Uso e da Política de Privacidade que a loja aceitou.
        Schema::table('lojas', function (Blueprint $table) {
            $table->string('termos_versao', 20)->nullable();
        });

        // Prova do aceite: quem, quando, de onde.
        Schema::create('aceites_termos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('versao', 20);
            $table->string('ip', 45)->nullable();
            $table->string('navegador')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        // LGPD: o cliente pode pedir para apagar os dados pessoais. As compras ficam
        // (são registro fiscal da loja), mas sem nome, CPF, telefone ou e-mail.
        Schema::table('clientes', function (Blueprint $table) {
            $table->string('cpf', 11)->nullable()->change();
            $table->string('telefone', 20)->nullable()->change();
            $table->timestamp('anonimizado_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clientes', fn (Blueprint $table) => $table->dropColumn('anonimizado_em'));
        Schema::dropIfExists('aceites_termos');
        Schema::table('lojas', fn (Blueprint $table) => $table->dropColumn('termos_versao'));
    }
};
