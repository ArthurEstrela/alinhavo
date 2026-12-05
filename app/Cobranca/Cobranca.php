<?php

namespace App\Cobranca;

use App\Models\Assinatura;
use App\Models\EventoPlataforma;
use App\Models\Fatura;
use App\Models\Loja;
use App\Models\Operador;
use App\Notifications\AvisoFatura;
use App\Plataforma\SituacaoLoja;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Mensalidade das lojas (RF65): gera as faturas, cobra no gateway, avisa antes de
 * suspender, suspende quem passou da carência e reativa quem pagou.
 */
class Cobranca
{
    public function __construct(private GatewayCobranca $gateway, private SituacaoLoja $situacao) {}

    public function criarAssinatura(Loja $loja, float $valor, int $dia, Carbon $inicio): Assinatura
    {
        return Assinatura::create([
            'loja_id' => $loja->id,
            'valor_mensal' => $valor,
            'dia_vencimento' => $dia,
            'inicio_cobranca' => $inicio->toDateString(),
        ]);
    }

    /** Rotina diária (alinhavo:cobrancas). */
    public function processar(?Carbon $hoje = null): array
    {
        $hoje = ($hoje ?? now())->copy()->startOfDay();
        $resumo = ['geradas' => 0, 'avisos' => 0, 'suspensas' => 0, 'falhas' => 0];

        Assinatura::with('loja')->where('situacao', 'ativa')->each(function (Assinatura $assinatura) use ($hoje, &$resumo) {
            try {
                $resumo['geradas'] += $this->gerarFaturas($assinatura, $hoje)->count();
            } catch (Throwable $e) {
                $resumo['falhas']++;
                Log::error("Cobrança da loja {$assinatura->loja_id}: {$e->getMessage()}");
            }
        });

        // Faturas que ficaram sem cobrança no gateway (ele estava fora, faltava CNPJ...): tenta de novo.
        Fatura::where('situacao', 'aberta')->whereNull('gateway_id')->where('gateway', '!=', 'manual')
            ->each(fn (Fatura $f) => $this->emitirNoGateway($f));

        Fatura::with('loja')->where('situacao', 'aberta')->where('vencimento', '<=', $hoje)->orderBy('vencimento')
            ->each(function (Fatura $fatura) use ($hoje, &$resumo) {
                [$avisos, $suspendeu] = $this->acompanharAtraso($fatura, $hoje);
                $resumo['avisos'] += $avisos;
                $resumo['suspensas'] += $suspendeu ? 1 : 0;
            });

        return $resumo;
    }

    /**
     * Cria as faturas que já deveriam existir (a partir de X dias antes do vencimento).
     *
     * @return Collection<int, Fatura>
     */
    public function gerarFaturas(Assinatura $assinatura, ?Carbon $hoje = null): Collection
    {
        $hoje = ($hoje ?? now())->copy()->startOfDay();
        $assinatura->loadMissing('loja');
        $limite = $hoje->copy()->addDays(config('alinhavo.cobranca.dias_antes'));
        $criadas = collect();

        $ultima = $assinatura->faturas()->reorder('vencimento', 'desc')->first();
        $vencimento = $ultima
            ? $assinatura->vencimentoNoMes($ultima->vencimento->copy()->startOfMonth()->addMonthNoOverflow())
            : $this->primeiroVencimento($assinatura);

        while ($vencimento->lte($limite)) {
            $fatura = DB::transaction(fn () => Fatura::firstOrCreate(
                ['assinatura_id' => $assinatura->id, 'referencia' => $vencimento->format('Y-m')],
                [
                    'loja_id' => $assinatura->loja_id,
                    'valor' => $assinatura->valor_mensal,
                    'vencimento' => $vencimento->toDateString(),
                    'gateway' => $this->gateway->nome(),
                ],
            ));

            if ($fatura->wasRecentlyCreated) {
                $this->emitirNoGateway($fatura);
                $this->avisar($fatura, AvisoFatura::CRIADA);
                EventoPlataforma::registrar($assinatura->loja, 'fatura gerada', "{$fatura->rotuloReferencia()}, vence em {$fatura->vencimento->format('d/m/Y')}");
                $criadas->push($fatura);
            }

            $vencimento = $assinatura->vencimentoNoMes($vencimento->copy()->startOfMonth()->addMonthNoOverflow());
        }

        return $criadas;
    }

    public function emitirNoGateway(Fatura $fatura): void
    {
        $fatura->loadMissing(['loja', 'assinatura']);

        try {
            $this->gateway->emitir($fatura);
            if ($fatura->observacao !== null) {
                $fatura->update(['observacao' => null]);
            }
        } catch (Throwable $e) {
            $fatura->update(['observacao' => mb_substr($e->getMessage(), 0, 255)]);
            Log::warning("Fatura {$fatura->id}: {$e->getMessage()}");
        }
    }

    public function registrarPagamento(Fatura $fatura, ?Carbon $quando = null, ?string $forma = null, ?Operador $operador = null): void
    {
        if (! $fatura->aberta()) {
            return;
        }
        $fatura->loadMissing('loja');

        DB::transaction(function () use ($fatura, $quando, $forma, $operador) {
            $fatura->update(['situacao' => 'paga', 'paga_em' => $quando ?? now(), 'forma_pagamento' => $forma, 'observacao' => null]);
            EventoPlataforma::registrar($fatura->loja, 'fatura paga', $fatura->rotuloReferencia().($forma ? " ({$forma})" : ''), $operador);
        });

        $loja = $fatura->loja->fresh();
        $this->avisar($fatura, AvisoFatura::PAGA);

        // Suspensa só por falta de pagamento e sem outra fatura passada da carência: volta sozinha.
        if (! $loja->ativa && $loja->suspensa_por === 'cobranca' && ! $this->temAtrasoAlemDaCarencia($loja)) {
            $this->situacao->reativar($loja, $operador, 'Pagamento confirmado');
        }
    }

    public function cancelarFatura(Fatura $fatura, ?Operador $operador = null): void
    {
        if (! $fatura->aberta()) {
            return;
        }
        $fatura->loadMissing('loja');

        $this->gateway->cancelar($fatura);
        $fatura->update(['situacao' => 'cancelada']);
        EventoPlataforma::registrar($fatura->loja, 'fatura cancelada', $fatura->rotuloReferencia(), $operador);

        $loja = $fatura->loja->fresh();
        if (! $loja->ativa && $loja->suspensa_por === 'cobranca' && ! $this->temAtrasoAlemDaCarencia($loja)) {
            $this->situacao->reativar($loja, $operador, 'Fatura cancelada');
        }
    }

    /** Data em que a loja é suspensa se a fatura não for paga. */
    public function dataSuspensao(Fatura $fatura): Carbon
    {
        return $fatura->vencimento->copy()->addDays(config('alinhavo.cobranca.carencia') + 1);
    }

    /**
     * Situação para a faixa de aviso dentro do sistema (só administradores veem).
     *
     * @return array{tipo: string, mensagem: string}|null
     */
    public function avisoParaLoja(Loja $loja, ?Carbon $hoje = null): ?array
    {
        $hoje = ($hoje ?? now())->copy()->startOfDay();
        $fatura = Fatura::where('loja_id', $loja->id)->where('situacao', 'aberta')
            ->where('vencimento', '<=', $hoje->copy()->addDays(5))->orderBy('vencimento')->first();

        if ($fatura === null) {
            return null;
        }

        $valor = 'R$ '.number_format((float) $fatura->valor, 2, ',', '.');

        if ($fatura->vencida($hoje)) {
            return [
                'tipo' => 'atraso',
                'mensagem' => "A mensalidade de {$fatura->rotuloReferencia()} ({$valor}) venceu em {$fatura->vencimento->format('d/m')}. Pague até {$this->dataSuspensao($fatura)->copy()->subDay()->format('d/m')} para o sistema não ser suspenso.",
            ];
        }

        $quando = $fatura->vencimento->isSameDay($hoje) ? 'vence hoje' : 'vence em '.$fatura->vencimento->format('d/m');

        return ['tipo' => 'aviso', 'mensagem' => "A mensalidade de {$fatura->rotuloReferencia()} ({$valor}) {$quando}."];
    }

    private function primeiroVencimento(Assinatura $assinatura): Carbon
    {
        $inicio = $assinatura->inicio_cobranca->copy()->startOfDay();
        $noMes = $assinatura->vencimentoNoMes($inicio);

        return $noMes->gte($inicio) ? $noMes : $assinatura->vencimentoNoMes($inicio->copy()->startOfMonth()->addMonthNoOverflow());
    }

    /**
     * @return array{0: int, 1: bool} avisos mandados e se suspendeu
     */
    private function acompanharAtraso(Fatura $fatura, Carbon $hoje): array
    {
        $avisos = 0;
        $suspensao = $this->dataSuspensao($fatura);
        $ultimoDia = $suspensao->copy()->subDay()->format('d/m/Y');

        if ($fatura->vencimento->isSameDay($hoje) && ! $fatura->jaAvisou(AvisoFatura::VENCE_HOJE)) {
            $this->avisar($fatura, AvisoFatura::VENCE_HOJE);
            $avisos++;
        }

        if ($fatura->vencida($hoje) && ! $fatura->jaAvisou(AvisoFatura::VENCIDA)) {
            $this->avisar($fatura, AvisoFatura::VENCIDA, $ultimoDia);
            $avisos++;
        }

        if ($hoje->gte($suspensao->copy()->subDays(3)) && $hoje->lt($suspensao) && ! $fatura->jaAvisou(AvisoFatura::SUSPENSAO)) {
            $this->avisar($fatura, AvisoFatura::SUSPENSAO, $suspensao->format('d/m/Y'));
            $avisos++;
        }

        $loja = $fatura->loja;
        if ($hoje->gte($suspensao) && $loja->ativa) {
            $this->situacao->suspender($loja, "Mensalidade de {$fatura->rotuloReferencia()} vencida em {$fatura->vencimento->format('d/m/Y')}", por: 'cobranca');
            $this->avisar($fatura, AvisoFatura::SUSPENSA);

            return [$avisos + 1, true];
        }

        return [$avisos, false];
    }

    private function temAtrasoAlemDaCarencia(Loja $loja): bool
    {
        return Fatura::where('loja_id', $loja->id)->where('situacao', 'aberta')
            ->where('vencimento', '<', now()->startOfDay()->subDays(config('alinhavo.cobranca.carencia')))
            ->exists();
    }

    private function avisar(Fatura $fatura, string $tipo, ?string $data = null): void
    {
        $fatura->loadMissing('loja');
        $admins = $fatura->loja->administradoresAtivos()->get();
        if ($admins->isNotEmpty()) {
            try {
                Notification::send($admins, new AvisoFatura($fatura, $tipo, $data));
            } catch (Throwable $e) {
                // E-mail fora do ar não pode travar a cobrança: o aviso também aparece dentro do sistema.
                Log::warning("Aviso de fatura {$fatura->id} ({$tipo}) não enviado: {$e->getMessage()}");
            }
        }
        $fatura->marcarAviso($tipo);
    }
}
