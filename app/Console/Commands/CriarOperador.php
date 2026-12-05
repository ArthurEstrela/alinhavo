<?php

namespace App\Console\Commands;

use App\Models\Operador;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Cria quem entra no painel da plataforma (/plataforma). Só pelo terminal, de propósito:
 * ninguém vira operador pela internet.
 */
class CriarOperador extends Command
{
    protected $signature = 'alinhavo:criar-operador {--nome=} {--email=} {--senha=}';

    protected $description = 'Cria um acesso ao painel da plataforma';

    public function handle(): int
    {
        $dados = [
            'nome' => $this->option('nome') ?? text('Nome', required: true),
            'email' => Str::lower($this->option('email') ?? text('E-mail', required: true)),
            'senha' => $this->option('senha') ?? password('Senha (mínimo 12 caracteres)', required: true),
        ];

        $v = Validator::make($dados, [
            'nome' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:operadores,email'],
            'senha' => ['required', 'string', 'min:12'],
        ]);

        if ($v->fails()) {
            foreach ($v->errors()->all() as $erro) {
                $this->error($erro);
            }

            return self::FAILURE;
        }

        Operador::create(['nome' => $dados['nome'], 'email' => $dados['email'], 'password' => $dados['senha']]);
        $this->info("Operador {$dados['email']} criado. Entre em /plataforma.");

        return self::SUCCESS;
    }
}
