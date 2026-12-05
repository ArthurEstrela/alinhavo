<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // RF74: separação, etiqueta, rastreio, retirada e entrega.
        Schema::table('pedidos', function (Blueprint $table) {
            $table->string('etiqueta_id')->nullable(); // pedido no Melhor Envio
            $table->string('etiqueta_url')->nullable();
            $table->string('rastreio', 60)->nullable();
            $table->timestamp('enviado_em')->nullable();
            $table->timestamp('entregue_em')->nullable();
            $table->boolean('estornado')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', fn (Blueprint $table) => $table->dropColumn(['etiqueta_id', 'etiqueta_url', 'rastreio', 'enviado_em', 'entregue_em', 'estornado']));
    }
};
