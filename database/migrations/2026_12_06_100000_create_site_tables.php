<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Site da loja (fase 2): ligado ou não, aparência, textos e regras de estoque.
        Schema::table('lojas', function (Blueprint $table) {
            $table->boolean('site_ativo')->default(false);
            $table->json('site_config')->nullable(); // cores, fontes, faixa, textos, redes
            $table->string('site_logo')->nullable();
            $table->string('dominio_proprio')->nullable()->unique();
            $table->unsignedSmallInteger('estoque_seguranca')->default(1); // a última peça só vende no balcão
            $table->unsignedSmallInteger('reserva_pix_minutos')->default(30);
        });

        Schema::table('produtos', function (Blueprint $table) {
            $table->string('slug')->nullable();
            $table->boolean('destaque')->default(false);
            $table->unique(['loja_id', 'slug']);
        });

        Schema::table('categorias', function (Blueprint $table) {
            $table->string('slug')->nullable();
            $table->unique(['loja_id', 'slug']);
        });

        // RF55: fotos do produto. A cor liga a foto a uma cor (valor2) da grade.
        Schema::create('produto_fotos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->foreignId('produto_id')->constrained('produtos')->cascadeOnDelete();
            $table->string('caminho'); // base, sem tamanho: fotos/1/abc → fotos/1/abc-400.webp
            $table->string('cor')->nullable();
            $table->unsignedSmallInteger('ordem')->default(0);
            $table->unsignedSmallInteger('largura');
            $table->unsignedSmallInteger('altura');
            $table->timestamps();

            $table->index(['produto_id', 'ordem']);
        });

        // RF67: banners da página inicial do site.
        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id')->constrained('lojas')->cascadeOnDelete();
            $table->string('caminho');
            $table->string('titulo')->nullable();
            $table->string('subtitulo')->nullable();
            $table->string('link')->nullable();
            $table->unsignedSmallInteger('ordem')->default(0);
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        // Slugs para quem já tem produtos e categorias.
        foreach (['produtos', 'categorias'] as $tabela) {
            $usados = [];
            DB::table($tabela)->orderBy('id')->get(['id', 'loja_id', 'nome'])->each(function ($r) use ($tabela, &$usados) {
                $base = Str::slug(str_replace('›', ' ', $r->nome)) ?: 'item';
                $slug = $base;
                $n = 2;
                while (isset($usados[$r->loja_id][$slug])) {
                    $slug = $base.'-'.$n++;
                }
                $usados[$r->loja_id][$slug] = true;
                DB::table($tabela)->where('id', $r->id)->update(['slug' => $slug]);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('banners');
        Schema::dropIfExists('produto_fotos');
        Schema::table('categorias', function (Blueprint $table) {
            $table->dropUnique(['loja_id', 'slug']);
            $table->dropColumn('slug');
        });
        Schema::table('produtos', function (Blueprint $table) {
            $table->dropUnique(['loja_id', 'slug']);
            $table->dropColumn(['slug', 'destaque']);
        });
        Schema::table('lojas', fn (Blueprint $table) => $table->dropColumn(['site_ativo', 'site_config', 'site_logo', 'dominio_proprio', 'estoque_seguranca', 'reserva_pix_minutos']));
    }
};
