<?php

namespace App\Caixa;

use App\Enums\FormaPagamento;
use App\Models\Caixa;
use App\Models\CaixaMovimento;
use App\Models\Loja;
use App\Models\User;
use App\Models\VendaPagamento;
use App\Vendas\Centavos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Abertura, sangria, suprimento e fechamento do caixa (a gaveta da loja).
 *
 * Um caixa aberto por loja. Toda venda do balcão fica ligada ao caixa aberto.
 * No fechamento, o "esperado" de cada forma é calculado e guardado como retrato
 * daquela hora, ao lado do que foi contado.
 */
class ControleCaixa
{
    /** Formas conferidas no fechamento. Vale-troca não é dinheiro: aparece, mas não se conta. */
    public const CONFERIDAS = ['dinheiro', 'pix', 'debito', 'credito'];

    public function aberto(): ?Caixa
    {
        return Caixa::emAberto()->latest('id')->first();
    }

    public function abrir(User $usuario, int $troco, ?string $observacao = null): Caixa
    {
        if ($troco < 0) {
            throw new CaixaInvalido('Troco inválido.');
        }

        for ($tentativa = 1; ; $tentativa++) {
            try {
                return DB::transaction(function () use ($usuario, $troco, $observacao) {
                    Loja::lockForUpdate()->findOrFail($usuario->loja_id); // dois aparelhos abrindo ao mesmo tempo
                    if (Caixa::emAberto()->exists()) {
                        throw new CaixaInvalido('O caixa já está aberto.');
                    }

                    return Caixa::create([
                        'numero' => (int) Caixa::withoutGlobalScope('loja')->where('loja_id', $usuario->loja_id)->max('numero') + 1,
                        'aberto_por' => $usuario->id,
                        'aberto_em' => now(),
                        'troco_inicial' => Centavos::reais($troco),
                        'observacao_abertura' => $observacao,
                    ]);
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($tentativa >= 3) {
                    throw $e;
                }
            }
        }
    }

    /** Sangria (tira dinheiro da gaveta), suprimento (põe) ou devolução em dinheiro ao cliente. */
    public function movimentar(User $usuario, string $tipo, int $valor, string $motivo, ?Model $origem = null): CaixaMovimento
    {
        if (! array_key_exists($tipo, CaixaMovimento::TIPOS)) {
            throw new CaixaInvalido('Tipo de movimento inválido.');
        }
        if ($valor <= 0) {
            throw new CaixaInvalido('Informe o valor.');
        }
        if (trim($motivo) === '') {
            throw new CaixaInvalido('Informe o motivo.');
        }

        return DB::transaction(function () use ($usuario, $tipo, $valor, $motivo, $origem) {
            $caixa = Caixa::emAberto()->lockForUpdate()->first();
            if ($caixa === null) {
                throw new CaixaInvalido('O caixa está fechado. Abra o caixa primeiro.');
            }
            if ($tipo !== 'suprimento') {
                $naGaveta = $this->resumo($caixa)['esperado']['dinheiro'];
                if ($valor > $naGaveta) {
                    throw new CaixaInvalido('Pelas contas, a gaveta tem só '.Centavos::formatar($naGaveta).'.');
                }
            }

            return $caixa->movimentos()->create([
                'tipo' => $tipo,
                'valor' => Centavos::reais($valor),
                'motivo' => trim($motivo),
                'user_id' => $usuario->id,
                'origem_type' => $origem?->getMorphClass(),
                'origem_id' => $origem?->getKey(),
            ]);
        });
    }

    /**
     * O que deveria haver no caixa agora (em centavos).
     *
     * @return array{troco: int, vendas: int, qtdVendas: int, porForma: array<string, array{valor: int, qtd: int}>, suprimentos: int, sangrias: int, devolucoes: int, esperado: array<string, int>}
     */
    public function resumo(Caixa $caixa): array
    {
        $porForma = [];
        foreach (FormaPagamento::cases() as $f) {
            $porForma[$f->value] = ['valor' => 0, 'qtd' => 0];
        }

        $pagamentos = VendaPagamento::query()
            ->whereHas('venda', fn ($q) => $q->where('caixa_id', $caixa->id)->where('situacao', '!=', 'cancelada'))
            ->selectRaw('forma, SUM(valor) as total, COUNT(*) as qtd')
            ->groupBy('forma')
            ->get();
        foreach ($pagamentos as $p) {
            $forma = $p->forma instanceof FormaPagamento ? $p->forma->value : (string) $p->forma;
            $porForma[$forma] = ['valor' => Centavos::de($p->total), 'qtd' => (int) $p->qtd];
        }

        $vendas = $caixa->vendas()->where('situacao', '!=', 'cancelada');
        $movimentos = $caixa->movimentos()->selectRaw('tipo, SUM(valor) as total')->groupBy('tipo')->pluck('total', 'tipo');
        $mov = fn (string $t) => Centavos::de($movimentos[$t] ?? 0);

        $troco = Centavos::de($caixa->troco_inicial);
        $esperado = [];
        foreach (FormaPagamento::cases() as $f) {
            $esperado[$f->value] = $porForma[$f->value]['valor'];
        }
        $esperado['dinheiro'] += $troco + $mov('suprimento') - $mov('sangria') - $mov('devolucao');

        return [
            'troco' => $troco,
            'vendas' => Centavos::de((clone $vendas)->sum('total')),
            'qtdVendas' => (clone $vendas)->count(),
            'porForma' => $porForma,
            'suprimentos' => $mov('suprimento'),
            'sangrias' => $mov('sangria'),
            'devolucoes' => $mov('devolucao'),
            'esperado' => $esperado,
        ];
    }

    /**
     * Fecha conferindo. Dinheiro é obrigatório; Pix e cartões são opcionais
     * (confere com o relatório da maquininha e o extrato).
     *
     * @param  array<string, int|null>  $contado  forma => centavos
     */
    public function fechar(User $usuario, Caixa $caixa, array $contado, ?string $observacao = null): Caixa
    {
        if (! isset($contado['dinheiro']) || $contado['dinheiro'] < 0) {
            throw new CaixaInvalido('Conte o dinheiro da gaveta.');
        }

        return DB::transaction(function () use ($usuario, $caixa, $contado, $observacao) {
            // Travado: venda nenhuma entra enquanto fecha (a venda trava o caixa para leitura).
            $caixa = Caixa::lockForUpdate()->findOrFail($caixa->id);
            if (! $caixa->aberto()) {
                throw new CaixaInvalido('Este caixa já foi fechado.');
            }

            $resumo = $this->resumo($caixa);
            $contadoLimpo = [];
            foreach (self::CONFERIDAS as $f) {
                $v = $contado[$f] ?? null;
                $contadoLimpo[$f] = $v === null ? null : Centavos::reais(max(0, (int) $v));
            }

            $caixa->update([
                'fechado_por' => $usuario->id,
                'fechado_em' => now(),
                'esperado' => array_map(fn ($c) => Centavos::reais($c), $resumo['esperado']),
                'contado' => $contadoLimpo,
                'diferenca_dinheiro' => Centavos::reais((int) $contado['dinheiro'] - $resumo['esperado']['dinheiro']),
                'observacao_fechamento' => $observacao,
            ]);

            return $caixa;
        });
    }
}
