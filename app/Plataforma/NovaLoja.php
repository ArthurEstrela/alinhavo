<?php

namespace App\Plataforma;

use App\Cobranca\Cobranca;
use App\Enums\Perfil;
use App\Enums\Plano;
use App\Models\Categoria;
use App\Models\EventoPlataforma;
use App\Models\Loja;
use App\Models\Operador;
use App\Models\User;
use App\Rules\Cnpj;
use App\Support\Documento;
use App\Support\LojaAtual;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Cadastra uma loja com o primeiro administrador (RF62).
 * Usado pelo painel da plataforma, pelo comando alinhavo:criar-loja e pelo cadastro na página de vendas.
 */
class NovaLoja
{
    /** Categorias iniciais para quem não quer começar do zero. A loja muda tudo depois. */
    public const CATEGORIAS_MODA = [
        ['Feminino', ['PP', 'P', 'M', 'G', 'GG']],
        ['Masculino', ['P', 'M', 'G', 'GG', 'XG']],
        ['Jeans', ['36', '38', '40', '42', '44', '46']],
        ['Infantil', ['1', '2', '3', '4', '6', '8', '10', '12']],
        ['Calçados', ['33', '34', '35', '36', '37', '38', '39', '40', '41', '42']],
        ['Acessórios', null],
    ];

    public function __construct(private LojaAtual $lojaAtual, private Cobranca $cobranca) {}

    /**
     * @return array<string, mixed>
     */
    public static function regras(): array
    {
        return [
            'nome' => ['required', 'string', 'max:120'],
            'cnpj' => ['nullable', new Cnpj, Rule::unique('lojas', 'cnpj')],
            'plano' => ['required', Rule::enum(Plano::class)],
            'admin_nome' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'admin_senha' => ['required', 'string', 'min:8', 'max:255'],
            'categorias_moda' => ['boolean'],
            'valor_mensal' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'dia_vencimento' => ['nullable', 'integer', 'between:1,28'],
            'inicio_cobranca' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{0: Loja, 1: User}
     */
    public function criar(array $dados, ?Operador $operador = null, string $origem = 'painel'): array
    {
        $dados['cnpj'] = blank($dados['cnpj'] ?? null) ? null : Documento::limparCnpj($dados['cnpj']);
        $dados['admin_email'] = Str::lower(trim($dados['admin_email'] ?? ''));
        $dados = Validator::make($dados, self::regras(), [], [
            'admin_nome' => 'nome do administrador',
            'admin_email' => 'e-mail do administrador',
            'admin_senha' => 'senha',
            'valor_mensal' => 'mensalidade',
            'dia_vencimento' => 'dia de vencimento',
            'inicio_cobranca' => 'primeira cobrança',
        ])->validate();

        return DB::transaction(function () use ($dados, $operador, $origem) {
            $loja = Loja::create([
                'nome' => $dados['nome'],
                'cnpj' => $dados['cnpj'],
                'slug' => $this->slugDisponivel($dados['nome']),
                'plano' => $dados['plano'],
            ]);

            $admin = User::create([
                'loja_id' => $loja->id,
                'name' => $dados['admin_nome'],
                'email' => $dados['admin_email'],
                'password' => $dados['admin_senha'],
                'perfil' => Perfil::Administrador,
            ]);

            if ($dados['categorias_moda'] ?? false) {
                $this->lojaAtual->comLoja($loja->id, function () {
                    foreach (self::CATEGORIAS_MODA as [$nome, $grade]) {
                        Categoria::create([
                            'nome' => $nome,
                            'grade' => $grade,
                            'atributo1' => 'Tamanho',
                            'atributo2' => 'Cor',
                        ]);
                    }
                });
            }

            // Mensalidade: sem data, começa a cobrar depois do período de teste.
            $this->cobranca->criarAssinatura(
                $loja,
                (float) ($dados['valor_mensal'] ?? config("alinhavo.cobranca.precos.{$dados['plano']}")),
                (int) ($dados['dia_vencimento'] ?? 10),
                isset($dados['inicio_cobranca']) ? Carbon::parse($dados['inicio_cobranca']) : now()->addDays(config('alinhavo.cobranca.teste_dias')),
            );

            EventoPlataforma::registrar($loja, 'criada', "Pelo {$origem}. Administrador: {$admin->email}", $operador);

            return [$loja, $admin];
        });
    }

    private function slugDisponivel(string $nome): string
    {
        $base = Str::slug($nome) ?: 'loja';
        $slug = $base;
        $n = 2;

        while (Loja::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$n}";
            $n++;
        }

        return $slug;
    }
}
