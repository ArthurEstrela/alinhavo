<?php

namespace Tests\Feature;

use App\Models\Concerns\PertenceALoja;
use App\Models\Loja;
use App\Support\LojaAtual;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

/**
 * Garante a regra que protege todos os módulos futuros:
 * uma loja nunca enxerga dados de outra.
 */
class PertenceALojaTest extends TestCase
{
    use RefreshDatabase;

    private Loja $lojaA;

    private Loja $lojaB;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('anotacoes_teste', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loja_id');
            $table->string('texto');
            $table->timestamps();
        });

        $this->lojaA = Loja::factory()->create();
        $this->lojaB = Loja::factory()->create();

        $loja = app(LojaAtual::class);
        $loja->comLoja($this->lojaA->id, fn () => AnotacaoTeste::create(['texto' => 'da loja A']));
        $loja->comLoja($this->lojaB->id, fn () => AnotacaoTeste::create(['texto' => 'da loja B']));
    }

    public function test_sem_loja_definida_nada_e_devolvido(): void
    {
        $this->assertSame(0, AnotacaoTeste::count());
    }

    public function test_cada_loja_so_enxerga_os_proprios_dados(): void
    {
        app(LojaAtual::class)->definir($this->lojaA->id);

        $this->assertSame(['da loja A'], AnotacaoTeste::pluck('texto')->all());
        $this->assertNull(AnotacaoTeste::where('texto', 'da loja B')->first());
    }

    public function test_ao_criar_o_loja_id_vem_da_loja_atual(): void
    {
        app(LojaAtual::class)->definir($this->lojaB->id);

        $nova = AnotacaoTeste::create(['texto' => 'nova']);

        $this->assertSame($this->lojaB->id, $nova->loja_id);
    }

    public function test_criar_sem_loja_definida_e_bloqueado(): void
    {
        $this->expectException(LogicException::class);

        AnotacaoTeste::create(['texto' => 'sem loja']);
    }

    public function test_sem_escopo_enxerga_todas_as_lojas(): void
    {
        $total = app(LojaAtual::class)->semEscopo(fn () => AnotacaoTeste::count());

        $this->assertSame(2, $total);
    }
}

class AnotacaoTeste extends Model
{
    use PertenceALoja;

    protected $table = 'anotacoes_teste';

    protected $fillable = ['texto', 'loja_id'];
}
