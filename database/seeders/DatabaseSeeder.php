<?php

namespace Database\Seeders;

use App\Caixa\ControleCaixa;
use App\Cobranca\Cobranca;
use App\Enums\Perfil;
use App\Enums\Plano;
use App\Estoque\RegistrarEntrada;
use App\Fiscal\ImportarNota;
use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Fornecedor;
use App\Models\Loja;
use App\Models\Operador;
use App\Models\Produto;
use App\Models\User;
use App\Models\Variacao;
use App\Site\Imagens;
use App\Site\Tema;
use App\Support\LojaAtual;
use App\Vendas\CancelarVenda;
use App\Vendas\RegistrarVenda;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Intervention\Image\ImageManager;

/**
 * Dados de desenvolvimento. Senha de todos: "senha123".
 *
 * Duas lojas para conferir que uma não enxerga os dados da outra.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Acesso ao painel da plataforma (/plataforma). Só para desenvolvimento.
        Operador::create(['nome' => 'Operador de teste', 'email' => 'plataforma@alinhavo.test', 'password' => 'senha123']);

        $mdiniz = Loja::create([
            'nome' => 'M Diniz Multimarcas',
            'slug' => 'm-diniz-multimarcas',
            'plano' => Plano::LojaFisicaESite,
            'termos_versao' => config('alinhavo.termos.versao'),
            // Dados fiscais FICTÍCIOS (CNPJ e IE de exemplo) para demonstrar a NFC-e na SEFAZ simulada.
            'razao_social' => 'M DINIZ MULTIMARCAS LTDA',
            'cnpj' => '98765432000198',
            'inscricao_estadual' => '109876543',
            'regime_tributario' => 1,
            'logradouro' => 'Rua Coronel Pedro Inácio',
            'numero' => '120',
            'bairro' => 'Centro',
            'municipio' => 'Orizona',
            'codigo_municipio' => '5215306',
            'cep' => '75280000',
            'uf' => 'GO',
            'telefone' => '64992338871',
            'ambiente_sefaz' => 2,
            'nfce_ativa' => true,
            // Site de exemplo (fase 2): m-diniz-multimarcas.localhost:8000
            'site_ativo' => true,
            'site_config' => [
                'cor_primaria' => '#1c1b19',
                'cor_destaque' => '#c6a15b',
                'cor_fundo' => '#faf8f4',
                'fontes' => 'classica',
                'faixa' => 'Até 4x sem juros · Enviamos para todo o Brasil',
                'sobre' => "Moda feminina, masculina e infantil, moda praia e semijoias em Orizona-GO.\nEnviamos para todo o Brasil.",
                'trocas' => "Você tem 7 dias depois de receber para trocar ou devolver, com a etiqueta.\nFale com a gente pelo WhatsApp.",
                'whatsapp' => '64992338871',
                'instagram' => 'mdinizmultimarcas',
            ],
            'frete_config' => ['cep_origem' => '75280000', 'retirada' => true, 'retirada_texto' => 'Rua Coronel Pedro Inácio, 120, Centro · seg. a sáb., 9h às 18h', 'gratis_acima' => 399],
        ]);

        $admin = User::create([
            'loja_id' => $mdiniz->id,
            'name' => 'Administrador M Diniz',
            'email' => 'admin@mdiniz.test',
            'password' => 'senha123',
            'perfil' => Perfil::Administrador,
        ]);

        $juliana = User::create([
            'loja_id' => $mdiniz->id,
            'name' => 'Juliana Alves',
            'email' => 'juliana@mdiniz.test',
            'password' => 'senha123',
            'perfil' => Perfil::Vendedor,
        ]);

        app(LojaAtual::class)->comLoja($mdiniz->id, function () use ($mdiniz, $admin, $juliana) {
            $this->cadastrosDeExemplo();
            $this->estoqueDeExemplo($mdiniz, $admin);
            $this->vendasDeExemplo($admin, $juliana);
        });
        $this->mensalidadeDeExemplo($mdiniz);
        app(LojaAtual::class)->comLoja($mdiniz->id, fn () => $this->fotosDeExemplo());

        $outra = Loja::create([
            'nome' => 'Loja Exemplo',
            'slug' => 'loja-exemplo',
            'plano' => Plano::LojaFisica,
        ]);

        User::create([
            'loja_id' => $outra->id,
            'name' => 'Administrador Exemplo',
            'email' => 'admin@exemplo.test',
            'password' => 'senha123',
            'perfil' => Perfil::Administrador,
        ]);
    }

    /**
     * Categorias, fornecedores, clientes e produtos do protótipo da M Diniz.
     */
    private function cadastrosDeExemplo(): void
    {
        $adulto = ['P', 'M', 'G', 'GG'];
        $cat = fn (string $nome, ?array $grade, ?string $a1 = 'Tamanho', ?string $a2 = 'Cor') => Categoria::create([
            'nome' => $nome, 'atributo1' => $a1, 'atributo2' => $a2, 'grade' => $grade,
        ]);

        $camisetas = $cat('Masculino › Camisetas', $adulto);
        $polos = $cat('Masculino › Polos', $adulto);
        $camisas = $cat('Feminino › Camisas', $adulto);
        $calcas = $cat('Feminino › Calças', ['36', '38', '40', '42', '44']);
        $infantil = $cat('Infantil › Feminino', ['1', '2', '3', '4', '6', '8']);
        $bebe = $cat('Infantil › Bebê', ['RN', 'P', 'M', 'G']);
        $semijoias = $cat('Semijoias', null, null, 'Acabamento');
        $praia = $cat('Moda praia', ['P', 'M', 'G']);

        $confeccoes = Fornecedor::create(['cnpj' => '12.345.678/0001-95', 'razao_social' => 'Confecções Exemplo Ltda', 'nome_fantasia' => 'Confecções Exemplo', 'telefone' => '(62) 3200-0000']);
        $malharia = Fornecedor::create(['cnpj' => '12.ABC.345/01DE-35', 'razao_social' => 'Malharia Exemplo Ltda', 'nome_fantasia' => 'Malharia Exemplo']);
        $kids = Fornecedor::create(['cnpj' => '11.222.333/0001-81', 'razao_social' => 'Kids Exemplo Comércio Ltda', 'nome_fantasia' => 'Kids Exemplo']);

        foreach ([
            ['Maria Aparecida Souza', '123.456.789-09', '(64) 99812-3344', 'maria.souza@email.com'],
            ['Carlos Henrique Lima', '987.654.321-00', '(64) 99654-1020', null],
            ['Fernanda Rocha', '529.982.247-25', '(64) 99233-8871', 'fe.rocha@email.com'],
            ['Luciana Pereira', '321.654.987-91', '(64) 99701-4455', null],
        ] as [$nome, $cpf, $telefone, $email]) {
            Cliente::create(compact('nome', 'cpf', 'telefone', 'email'));
        }

        $produto = function (string $nome, Categoria $categoria, ?Fornecedor $fornecedor, float $custo, float $venda, array $variacoes, ?string $ncm = null) {
            $p = Produto::create([
                'nome' => $nome, 'categoria_id' => $categoria->id, 'fornecedor_id' => $fornecedor?->id,
                'preco_custo' => $custo, 'preco_venda' => $venda, 'ncm' => $ncm,
            ]);
            foreach ($variacoes as $v) {
                $p->variacoes()->create(['valor1' => $v[0], 'valor2' => $v[1] ?? null, 'ean' => $v[2] ?? null]);
            }
        };
        $grade = fn (array $tamanhos, array $cores) => collect($tamanhos)->crossJoin($cores)->all();

        $produto('Camiseta básica algodão', $camisetas, $confeccoes, 24.90, 49.90, [['M', 'Preta', '7891000001011'], ['G', 'Preta', '7891000001028'], ['M', 'Branca'], ['G', 'Branca']], '61091000');
        $produto('Polo masculina piquet', $polos, $malharia, 44.95, 89.90, $grade($adulto, ['Preta', 'Branca', 'Azul-marinho']), '61051000');
        $produto('Camisa feminina manga longa jeans', $camisas, $confeccoes, 69.95, 139.90, $grade($adulto, ['Azul claro', 'Azul médio']), '62064000');
        $produto('Calça jeans feminina skinny', $calcas, $confeccoes, 79.95, 159.90, $grade(['36', '38', '40', '42', '44'], ['Azul escuro', 'Preta']), '62046200');
        $produto('Conjunto infantil coração cravejado', $infantil, $kids, 34.95, 69.90, $grade(['1', '2', '3', '4'], ['Rosa']), '61042200');
        $produto('Body manga curta Unicórnio', $bebe, $kids, 14.95, 29.90, $grade(['RN', 'P', 'M', 'G'], ['Branco']), '61112000');
        $produto('Brinco de Pérola', $semijoias, null, 12.45, 24.90, [[null, 'Dourado']], '71171900');
        $produto('Pulseira Inspiração', $semijoias, null, 29.95, 59.90, [[null, 'Dourada'], [null, 'Prateada']], '71171900');
        $produto('Biquíni Cecí gatinhos', $praia, null, 49.45, 98.90, $grade(['P', 'M', 'G'], ['Estampado']), '61124100');
    }

    /**
     * Estoque inicial por entrada manual (para o histórico ficar coerente),
     * alguns tamanhos baixos ou zerados e uma nota de fornecedor importada.
     */
    private function estoqueDeExemplo(Loja $loja, User $admin): void
    {
        mt_srand(2026);

        $itens = Variacao::query()->with('produto:id,preco_custo')->orderBy('id')->get()
            ->map(fn (Variacao $v) => [
                'variacao_id' => $v->id,
                'quantidade' => [0, 1, 2, 3, 4, 5, 6, 8][mt_rand(0, 7)],
                'custo_unitario' => (float) $v->produto->preco_custo,
            ])
            ->where('quantidade', '>', 0)
            ->values()
            ->all();

        // A contagem inicial fica 25 dias atrás, antes das vendas de exemplo.
        Carbon::setTestNow(now()->subDays(25)->setTime(8, 30));
        app(RegistrarEntrada::class)->executar($itens, observacao: 'Estoque inicial (contagem da implantação)', usuarioId: $admin->id);
        Carbon::setTestNow();

        app(ImportarNota::class)->executar(file_get_contents(__DIR__.'/dados/nfe-exemplo.xml'), $loja, $admin->id);
    }

    /**
     * Três semanas de vendas para os relatórios e o painel terem o que mostrar.
     */
    private function vendasDeExemplo(User $admin, User $juliana): void
    {
        mt_srand(77);
        $registrar = app(RegistrarVenda::class);
        $clientes = Cliente::query()->pluck('id')->all();
        $formas = ['pix', 'pix', 'debito', 'credito', 'credito', 'dinheiro'];
        $ultima = null;
        $hoje = now()->startOfDay(); // fixo: o setTestNow abaixo mexe no now()

        $caixa = app(ControleCaixa::class);

        for ($dias = 20; $dias >= 0; $dias--) {
            $quantas = $dias === 0 ? 3 : mt_rand(0, 4);
            if ($quantas === 0) {
                continue; // loja fechada
            }

            // Controle de caixa: abre de manhã com R$ 100 de troco.
            Carbon::setTestNow($hoje->copy()->subDays($dias)->setTime(8, 40));
            $aberto = $caixa->abrir($juliana, 10000);

            for ($n = 0; $n < $quantas; $n++) {
                Carbon::setTestNow($hoje->copy()->subDays($dias)->setTime($dias === 0 ? mt_rand(9, 11) : mt_rand(9, 17), mt_rand(0, 59)));

                $disponiveis = Variacao::query()->with('produto')->where('quantidade', '>', 1)->inRandomOrder()->limit(mt_rand(1, 3))->get();
                if ($disponiveis->isEmpty()) {
                    continue;
                }
                $itens = $disponiveis->map(fn (Variacao $v) => ['variacao_id' => $v->id, 'quantidade' => 1])->all();
                $total = $disponiveis->sum(fn (Variacao $v) => (int) round((float) $v->produto->preco_venda * 100));
                $forma = $formas[mt_rand(0, count($formas) - 1)];
                $pagamento = ['forma' => $forma, 'valor' => $total / 100];
                if ($forma === 'credito') {
                    $pagamento['parcelas'] = mt_rand(1, 3);
                } elseif ($forma === 'dinheiro') {
                    $pagamento['recebido'] = ceil($total / 1000) * 10; // nota redonda
                }

                $ultima = $registrar->executar(
                    mt_rand(0, 2) ? $juliana : $admin,
                    $itens,
                    [$pagamento],
                    clienteId: mt_rand(0, 2) === 0 && $clientes ? $clientes[mt_rand(0, count($clientes) - 1)] : null,
                );
            }

            // Hoje fica aberto; os outros dias fecham conferidos (um com falta de R$ 2 em moedas).
            if ($dias > 0) {
                Carbon::setTestNow($hoje->copy()->subDays($dias)->setTime(18, 10));
                $esperado = $caixa->resumo($aberto)['esperado'];
                $contado = array_intersect_key($esperado, array_flip(ControleCaixa::CONFERIDAS));
                $contado['dinheiro'] -= $dias === 6 ? 200 : 0;
                $caixa->fechar($juliana, $aberto, $contado, $dias === 6 ? 'Faltaram moedas' : null);
            }
        }

        if ($ultima) {
            app(CancelarVenda::class)->executar($ultima, $admin, 'Cliente desistiu (exemplo)');
        }
        Carbon::setTestNow();
    }

    /** Mensalidade de exemplo: as anteriores pagas e a mais nova vencendo em 3 dias (aparece a faixa). */
    private function mensalidadeDeExemplo(Loja $loja): void
    {
        $cobranca = app(Cobranca::class);
        $vencimento = now()->startOfDay()->addDays(3);
        $assinatura = $cobranca->criarAssinatura($loja, 350, min($vencimento->day, 28), now()->subMonthNoOverflow()->startOfMonth());

        $cobranca->gerarFaturas($assinatura);
        $assinatura->faturas()->reorder('vencimento')->get()->slice(0, -1)
            ->each(fn ($f) => $cobranca->registrarPagamento($f, $f->vencimento->copy()->subDays(2), 'Pix'));
    }

    /**
     * Fotos de exemplo geradas na hora (blocos na cor da peça), para o site não ficar vazio.
     * Numa loja de verdade, as fotos sobem pela tela do produto.
     */
    private function fotosDeExemplo(): void
    {
        $tons = ['Preta' => '#2b2a28', 'Branca' => '#ece8e1', 'Azul-marinho' => '#22304a', 'Azul claro' => '#9db6cf', 'Azul médio' => '#5677a0',
            'Azul escuro' => '#2c3e5c', 'Rosa' => '#e7b8c2', 'Branco' => '#f1ede6', 'Dourado' => '#c6a15b', 'Dourada' => '#c6a15b', 'Prateada' => '#b9bcc0', 'Estampado' => '#d98c5f'];
        $gerente = ImageManager::gd();

        Produto::with('variacoes')->get()->each(function (Produto $produto, int $i) use ($tons, $gerente) {
            $cores = $produto->variacoes->pluck('valor2')->filter()->unique()->values();
            foreach ($cores->isEmpty() ? collect([null]) : $cores as $ordem => $cor) {
                foreach ([0, 1] as $lado) {
                    $tom = $tons[$cor] ?? '#b8a88a';
                    $imagem = $gerente->create(900, 1200)->fill($lado ? Tema::misturar('#ffffff', $tom, 0.18) : $tom);
                    $imagem->drawRectangle(150, 260, function ($r) use ($tom) {
                        $r->size(600, 680);
                        $r->background(Tema::misturar('#ffffff', $tom, 0.25));
                    });
                    $arquivo = tempnam(sys_get_temp_dir(), 'foto').'.png';
                    $imagem->toPng()->save($arquivo);
                    $guardada = Imagens::guardar(new UploadedFile($arquivo, 'foto.png', 'image/png', null, true), 'fotos/'.$produto->loja_id);
                    $produto->fotos()->create([...$guardada, 'cor' => $cor, 'ordem' => $ordem * 2 + $lado]);
                    @unlink($arquivo);
                }
            }
            $produto->update(['destaque' => $i < 4]);
        });
    }
}
