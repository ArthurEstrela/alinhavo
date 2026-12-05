<?php

namespace App\Fiscal\Ibpt;

use App\Models\IbptAliquota;
use App\Models\Loja;
use App\Models\Venda;
use App\Models\VendaItem;
use App\Vendas\Centavos;

/**
 * Lei 12.741/2012: valor aproximado dos tributos (federal, estadual e municipal)
 * sobre o que o consumidor pagou por cada item, pela tabela do IBPT da loja.
 */
class TributosAproximados
{
    /**
     * @param  array<int, array{ncm: ?string, base: int}>  $itens  base em centavos (valor do item já com o desconto)
     * @return array{itens: array<int, int>, federal: int, estadual: int, municipal: int, total: int, texto: string, semAliquota: array<int, string>}|null null sem tabela importada
     */
    public function calcular(Loja $loja, array $itens): ?array
    {
        if ($loja->ibpt_importada_em === null) {
            return null;
        }

        $ncms = array_values(array_unique(array_filter(array_map(fn ($i) => preg_replace('/\D/', '', (string) $i['ncm']), $itens))));
        $aliquotas = IbptAliquota::withoutGlobalScopes()->where('loja_id', $loja->id)
            ->whereIn('ncm', $ncms)->where('ex', '')
            ->get()->keyBy('ncm');

        $porItem = [];
        $federal = $estadual = $municipal = 0;
        $semAliquota = [];
        foreach ($itens as $k => $i) {
            $ncm = preg_replace('/\D/', '', (string) $i['ncm']);
            $a = $aliquotas[$ncm] ?? null;
            if ($a === null) {
                $semAliquota[] = $ncm;
                $porItem[$k] = 0;

                continue;
            }
            // Mercadoria nacional (origem 0): alíquota federal "nacional".
            $f = (int) round($i['base'] * (float) $a->nacional / 100);
            $e = (int) round($i['base'] * (float) $a->estadual / 100);
            $m = (int) round($i['base'] * (float) $a->municipal / 100);
            $porItem[$k] = $f + $e + $m;
            $federal += $f;
            $estadual += $e;
            $municipal += $m;
        }

        $valor = fn (int $c) => number_format($c / 100, 2, ',', '.');
        $texto = "Tributos aproximados: R\$ {$valor($federal)} federal, R\$ {$valor($estadual)} estadual e R\$ {$valor($municipal)} municipal."
            .' Fonte: '.trim(($loja->ibpt_fonte ?: 'IBPT').' '.$loja->ibpt_chave).' (Lei 12.741/2012)';

        return [
            'itens' => $porItem,
            'federal' => $federal,
            'estadual' => $estadual,
            'municipal' => $municipal,
            'total' => $federal + $estadual + $municipal,
            'texto' => $texto,
            'semAliquota' => array_values(array_unique($semAliquota)),
        ];
    }

    /** Mesma conta para uma venda, com o desconto rateado como na NFC-e. */
    public function daVenda(Venda $venda, Loja $loja): ?array
    {
        $venda->loadMissing('itens.variacao.produto');

        return $this->calcular($loja, array_map(
            fn ($par) => ['ncm' => $par[0]->variacao->produto->ncm, 'base' => $par[1]],
            self::bases($venda),
        ));
    }

    /**
     * Valor de cada item já com o desconto da venda rateado (em centavos); o último leva a sobra.
     *
     * @return array<int, array{0: VendaItem, 1: int, 2: int}> [item, base, desconto do item]
     */
    public static function bases(Venda $venda): array
    {
        $subtotal = Centavos::de($venda->subtotal);
        $desconto = Centavos::de($venda->desconto);
        $rateado = 0;
        $itens = $venda->itens->values();
        $saida = [];
        foreach ($itens as $i => $item) {
            $total = Centavos::de($item->total);
            $d = $i === $itens->count() - 1 ? $desconto - $rateado : (int) floor($desconto * $total / max($subtotal, 1));
            $rateado += $d;
            $saida[] = [$item, $total - $d, $d];
        }

        return $saida;
    }
}
