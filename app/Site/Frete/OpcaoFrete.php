<?php

namespace App\Site\Frete;

final class OpcaoFrete
{
    public function __construct(
        public readonly int $servico, // 0 = retirar na loja
        public readonly string $nome,
        public readonly string $empresa,
        public readonly float $preco,
        public readonly ?int $prazo, // dias úteis
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function paraTela(): array
    {
        return ['servico' => $this->servico, 'nome' => $this->nome, 'empresa' => $this->empresa, 'preco' => $this->preco, 'prazo' => $this->prazo];
    }
}
