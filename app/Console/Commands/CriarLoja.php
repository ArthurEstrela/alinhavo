<?php

namespace App\Console\Commands;

use App\Enums\Perfil;
use App\Enums\Plano;
use App\Models\Loja;
use App\Models\User;
use App\Rules\Cnpj;
use App\Support\Documento;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Cadastra uma loja nova com o primeiro administrador.
 * (O cadastro pela própria loja, sem depender do desenvolvedor, é o RF62, na fase 1.5.)
 */
class CriarLoja extends Command
{
    protected $signature = 'alinhavo:criar-loja
        {--nome= : Nome da loja}
        {--cnpj= : CNPJ da loja (opcional)}
        {--plano= : loja_fisica ou loja_fisica_site}
        {--admin-nome= : Nome do administrador}
        {--admin-email= : E-mail de acesso do administrador}
        {--admin-senha= : Senha inicial do administrador}';

    protected $description = 'Cadastra uma loja e o primeiro administrador';

    public function handle(): int
    {
        $dados = [
            'nome' => $this->option('nome') ?? text('Nome da loja', required: true),
            'cnpj' => $this->option('cnpj') ?? text('CNPJ (opcional)'),
            'plano' => $this->option('plano') ?? select('Plano', [
                Plano::LojaFisica->value => Plano::LojaFisica->rotulo(),
                Plano::LojaFisicaESite->value => Plano::LojaFisicaESite->rotulo(),
            ]),
            'admin_nome' => $this->option('admin-nome') ?? text('Nome do administrador', required: true),
            'admin_email' => $this->option('admin-email') ?? text('E-mail do administrador', required: true),
            'admin_senha' => $this->option('admin-senha') ?? password('Senha inicial (mínimo 8 caracteres)', required: true),
        ];

        $dados['cnpj'] = blank($dados['cnpj']) ? null : Documento::limparCnpj($dados['cnpj']);

        $validacao = Validator::make($dados, [
            'nome' => ['required', 'string', 'max:255'],
            'cnpj' => ['nullable', new Cnpj, 'unique:lojas,cnpj'],
            'plano' => ['required', 'in:'.implode(',', array_column(Plano::cases(), 'value'))],
            'admin_nome' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'unique:users,email'],
            'admin_senha' => ['required', 'string', 'min:8'],
        ]);

        if ($validacao->fails()) {
            foreach ($validacao->errors()->all() as $erro) {
                $this->error($erro);
            }

            return self::FAILURE;
        }

        $loja = DB::transaction(function () use ($dados) {
            $loja = Loja::create([
                'nome' => $dados['nome'],
                'cnpj' => $dados['cnpj'],
                'slug' => $this->slugDisponivel($dados['nome']),
                'plano' => $dados['plano'],
            ]);

            User::create([
                'loja_id' => $loja->id,
                'name' => $dados['admin_nome'],
                'email' => Str::lower($dados['admin_email']),
                'password' => $dados['admin_senha'],
                'perfil' => Perfil::Administrador,
            ]);

            return $loja;
        });

        $this->info("Loja \"{$loja->nome}\" criada (id {$loja->id}). O administrador já pode entrar com {$dados['admin_email']}.");

        return self::SUCCESS;
    }

    private function slugDisponivel(string $nome): string
    {
        $base = Str::slug($nome);
        $slug = $base;
        $n = 2;

        while (Loja::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$n}";
            $n++;
        }

        return $slug;
    }
}
