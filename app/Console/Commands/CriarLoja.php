<?php

namespace App\Console\Commands;

use App\Enums\Plano;
use App\Plataforma\NovaLoja;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Cadastra uma loja nova com o primeiro administrador pelo terminal.
 * O mesmo cadastro existe no painel da plataforma (/plataforma).
 */
class CriarLoja extends Command
{
    protected $signature = 'alinhavo:criar-loja
        {--nome= : Nome da loja}
        {--cnpj= : CNPJ da loja (opcional)}
        {--plano= : loja_fisica ou loja_fisica_site}
        {--admin-nome= : Nome do administrador}
        {--admin-email= : E-mail de acesso do administrador}
        {--admin-senha= : Senha inicial do administrador}
        {--categorias : Já cria as categorias de moda com as grades}';

    protected $description = 'Cadastra uma loja e o primeiro administrador';

    public function handle(NovaLoja $novaLoja): int
    {
        $interativo = $this->option('nome') === null;

        $dados = [
            'nome' => $this->option('nome') ?? text('Nome da loja', required: true),
            'cnpj' => $this->option('cnpj') ?? ($interativo ? text('CNPJ (opcional)') : null),
            'plano' => $this->option('plano') ?? select('Plano', [
                Plano::LojaFisica->value => Plano::LojaFisica->rotulo(),
                Plano::LojaFisicaESite->value => Plano::LojaFisicaESite->rotulo(),
            ]),
            'admin_nome' => $this->option('admin-nome') ?? text('Nome do administrador', required: true),
            'admin_email' => $this->option('admin-email') ?? text('E-mail do administrador', required: true),
            'admin_senha' => $this->option('admin-senha') ?? password('Senha inicial (mínimo 8 caracteres)', required: true),
            'categorias_moda' => $this->option('categorias') || ($interativo && confirm('Criar as categorias de moda com as grades?')),
        ];

        try {
            [$loja, $admin] = $novaLoja->criar($dados, origem: 'terminal');
        } catch (ValidationException $e) {
            foreach ($e->validator->errors()->all() as $erro) {
                $this->error($erro);
            }

            return self::FAILURE;
        }

        $this->info("Loja \"{$loja->nome}\" criada (id {$loja->id}). O administrador já pode entrar com {$admin->email}.");

        return self::SUCCESS;
    }
}
