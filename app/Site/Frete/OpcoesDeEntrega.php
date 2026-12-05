<?php

namespace App\Site\Frete;

use App\Models\Loja;
use App\Site\Sacola;
use Illuminate\Support\Facades\Cache;

/**
 * RF70: opções de entrega para a sacola: transportadoras cotadas, frete grátis acima do
 * valor da loja (na opção mais barata) e retirada na loja. A cotação fica guardada 20 min,
 * e o pedido confere o preço por aqui (o navegador nunca diz quanto custa o frete).
 */
class OpcoesDeEntrega
{
    public function __construct(private CotadorFrete $cotador) {}

    /**
     * @return array<int, OpcaoFrete>
     *
     * @throws FalhaFrete
     */
    public function para(Loja $loja, string $cep, Sacola $sacola): array
    {
        $config = ConfigFrete::de($loja);
        $cep = preg_replace('/\D/', '', $cep);
        if (strlen($cep) !== 8) {
            throw new FalhaFrete('Informe um CEP com 8 números.');
        }

        $opcoes = [];

        if (filled($config['cep_origem'])) {
            $volumes = $this->volumes($sacola, $config);
            $chave = 'frete:'.$loja->id.':'.$cep.':'.md5(json_encode($volumes));
            $cotadas = Cache::remember($chave, now()->addMinutes(20), fn () => array_map(
                fn (OpcaoFrete $o) => $o->paraTela(),
                $this->cotador->cotar($loja, preg_replace('/\D/', '', $config['cep_origem']), $cep, $volumes),
            ));

            $manuseio = (int) $config['prazo_manuseio'];
            $gratis = $config['gratis_acima'] !== null && $sacola->subtotal() >= (float) $config['gratis_acima'];

            foreach ($cotadas as $i => $o) {
                $opcoes[] = new OpcaoFrete(
                    $o['servico'],
                    $o['nome'],
                    $o['empresa'],
                    $gratis && $i === 0 ? 0.0 : $o['preco'],
                    $o['prazo'] !== null ? $o['prazo'] + $manuseio : null,
                );
            }
        }

        if ($retirada = $this->retirada($loja)) {
            $opcoes[] = $retirada;
        }

        if ($opcoes === []) {
            throw new FalhaFrete('A loja ainda não configurou a entrega.');
        }

        return $opcoes;
    }

    public function retirada(Loja $loja): ?OpcaoFrete
    {
        return ConfigFrete::de($loja)['retirada'] ? new OpcaoFrete(0, 'Retirar na loja', $loja->nome, 0.0, null) : null;
    }

    public function escolher(Loja $loja, string $cep, Sacola $sacola, int $servico): ?OpcaoFrete
    {
        foreach ($this->para($loja, $cep, $sacola) as $opcao) {
            if ($opcao->servico === $servico) {
                return $opcao;
            }
        }

        return null;
    }

    /**
     * @return array<int, array{id: int, peso: int, altura: int, largura: int, comprimento: int, valor: float, quantidade: int}>
     */
    private function volumes(Sacola $sacola, array $config): array
    {
        return $sacola->linhas()->map(fn (array $l) => [
            'id' => $l['variacao']->id,
            'peso' => (int) ($l['variacao']->produto->peso_gramas ?: $config['peso_gramas']),
            'altura' => (int) $config['altura'],
            'largura' => (int) $config['largura'],
            'comprimento' => (int) $config['comprimento'],
            'valor' => (float) $l['variacao']->produto->preco_venda,
            'quantidade' => $l['quantidade'],
        ])->values()->all();
    }
}
