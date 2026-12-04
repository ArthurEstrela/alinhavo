<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Loja;
use App\Models\Produto;
use App\Models\User;
use App\Models\Variacao;
use App\Support\LojaAtual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ImportacaoTest extends TestCase
{
    use RefreshDatabase;

    private Loja $loja;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loja = Loja::factory()->create();
        $this->admin = User::factory()->administrador()->for($this->loja)->create();
        Categoria::factory()->create(['loja_id' => $this->loja->id, 'nome' => 'Masculino › Camisetas']);
        $this->actingAs($this->admin);
    }

    private function naLoja(\Closure $f): mixed
    {
        return app(LojaAtual::class)->comLoja($this->loja->id, $f);
    }

    /** Como o Excel salva no Brasil: ponto e vírgula, Windows-1252, vírgula decimal. */
    private function planilhaExcel(): string
    {
        $csv = "Nome;Categoria;Tamanho;Cor;Código de barras;Custo;Preço de venda;Quantidade;NCM;Fornecedor\r\n"
            ."Camiseta básica algodão;Masculino › Camisetas;M;Preta;7891000001011;24,90;49,90;5;61091000;12.345.678/0001-95\r\n"
            ."Camiseta básica algodão;Masculino › Camisetas;G;Preta;;24,90;49,90;3;61091000;12.345.678/0001-95\r\n"
            ."Brinco de pérola;Semijoias;;Dourado;;12,45;24,90;10;;\r\n"
            .";;;;;;;;;\r\n";

        return mb_convert_encoding(str_replace('›', '>', $csv), 'Windows-1252', 'UTF-8');
    }

    private function enviar(string $conteudo)
    {
        return $this->post('/produtos/importar', ['planilha' => UploadedFile::fake()->createWithContent('produtos.csv', $conteudo)]);
    }

    public function test_confere_sem_gravar_e_depois_importa(): void
    {
        $resposta = $this->enviar($this->planilhaExcel())->assertSessionHasNoErrors();
        $token = str($resposta->headers->get('Location'))->after('arquivo=')->toString();

        $this->get("/produtos/importar?arquivo={$token}")->assertInertia(fn ($p) => $p
            ->where('conferencia.erros', [])
            ->where('conferencia.resumo.produtos', 2)
            ->where('conferencia.resumo.variacoes', 3)
            ->where('conferencia.resumo.pecas', 18)
            ->where('conferencia.categoriasNovas', ['Masculino > Camisetas', 'Semijoias'])
            ->where('conferencia.amostra.0.nome', 'Camiseta básica algodão'));
        $this->assertSame(0, $this->naLoja(fn () => Produto::count()), 'Conferir não grava nada');

        $this->post('/produtos/importar/confirmar', ['arquivo' => $token])->assertSessionHasNoErrors()->assertRedirect('/produtos');

        $this->naLoja(function () {
            $camiseta = Produto::with('variacoes', 'fornecedor')->where('nome', 'Camiseta básica algodão')->firstOrFail();
            $this->assertCount(2, $camiseta->variacoes);
            $this->assertSame('49.90', $camiseta->preco_venda);
            $this->assertSame('12345678000195', $camiseta->fornecedor->cnpj);
            $this->assertSame(5, $camiseta->variacoes->firstWhere('valor1', 'M')->quantidade);
            $this->assertSame('7891000001011', $camiseta->variacoes->firstWhere('valor1', 'M')->ean);
            $this->assertSame(18, (int) Variacao::sum('quantidade'));
        });

        $this->post('/produtos/importar/confirmar', ['arquivo' => $token])->assertSessionHasErrors('planilha'); // não importa duas vezes
    }

    public function test_aponta_os_erros_por_linha(): void
    {
        $csv = "nome,categoria,tamanho,cor,codigo_barras,custo,preco_venda,quantidade\n"
            ."Saia,Feminino,P,Preta,,10,50,2\n"
            ."Saia,Feminino,P,Preta,,10,50,1\n"             // repetida
            .",Feminino,M,,,,50,abc\n"                      // sem nome e quantidade inválida
            ."Blusa,Feminino,M,,7891000001012,10,,1\n";     // sem preço e EAN com dígito errado

        $token = str($this->enviar($csv)->headers->get('Location'))->after('arquivo=')->toString();

        $this->get("/produtos/importar?arquivo={$token}")->assertInertia(fn ($p) => $p
            ->has('conferencia.erros', 3)
            ->where('conferencia.erros.0', 'Linha 3: mesmo produto, tamanho e cor da linha 2.')
            ->where('conferencia.erros.1', 'Linha 4: falta o nome; quantidade precisa ser um número inteiro.')
            ->where('conferencia.erros.2', 'Linha 5: preço de venda inválido; código de barras 7891000001012 inválido.'));

        $this->post('/produtos/importar/confirmar', ['arquivo' => $token])->assertSessionHasErrors('planilha');
        $this->assertSame(0, $this->naLoja(fn () => Produto::count()));
    }

    public function test_arquivo_do_excel_pede_para_salvar_como_csv(): void
    {
        $this->post('/produtos/importar', ['planilha' => UploadedFile::fake()->createWithContent('produtos.xlsx', "PK\x03\x04conteudo")])
            ->assertSessionHasErrors(['planilha' => 'Esse é o arquivo do Excel. Salve como CSV (Arquivo › Salvar como › CSV separado por ponto e vírgula) e envie de novo.']);
    }

    public function test_modelo_e_permissao(): void
    {
        $this->get('/produtos/importar/modelo')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->actingAs(User::factory()->for($this->loja)->create())->get('/produtos/importar')->assertForbidden();
    }
}
