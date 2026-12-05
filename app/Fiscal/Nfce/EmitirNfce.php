<?php

namespace App\Fiscal\Nfce;

use App\Fiscal\Sefaz\FabricaSefaz;
use App\Fiscal\Sefaz\SefazIndisponivel;
use App\Models\Loja;
use App\Models\NotaConsumidor;
use App\Models\Venda;
use DOMDocument;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Emite a NFC-e de uma venda do caixa (RF75).
 *
 * 1. Reserva o próximo número da série (com a loja travada, sem repetir).
 * 2. Monta, assina e manda para a SEFAZ (autorização síncrona).
 * 3. Sem resposta da SEFAZ: confere se a nota chegou; se não chegou, emite em
 *    contingência offline (a venda não para) e o comando alinhavo:transmitir-nfce
 *    transmite depois. A legislação dá 24 horas para isso.
 * 4. Rejeição: guarda o motivo; depois de corrigir, "Emitir de novo" usa o mesmo número.
 *
 * Nunca desfaz a venda: problema fiscal fica registrado na nota para resolver depois.
 */
class EmitirNfce
{
    public function __construct(
        private MontarNfce $montar,
        private RequisitosNfce $requisitos,
        private FabricaSefaz $fabrica,
    ) {}

    public function emitir(Venda $venda): ?NotaConsumidor
    {
        $loja = Loja::query()->findOrFail($venda->loja_id);
        if (! $loja->nfce_ativa) {
            return null;
        }

        $venda->loadMissing(['itens.variacao.produto', 'nota']);
        $nota = $venda->nota;

        if ($nota && $nota->situacao !== 'rejeitada') {
            return $nota; // já autorizada, em contingência ou cancelada
        }

        $nota ??= $this->reservarNumero($venda, $loja);

        $faltas = [...$this->requisitos->daLoja($loja), ...$this->requisitos->daVenda($venda)];
        if ($faltas !== []) {
            return $this->rejeitar($nota, null, 'Não foi emitida: '.implode(' ', $faltas));
        }

        try {
            $autorizador = $this->fabrica->nfce($loja);
            $emissao = now();
            $assinado = $autorizador->assinar($this->montar->montar($venda, $loja, $nota->serie, $nota->numero, 1, $emissao));
            $this->guardarDados($nota, $assinado, 1, $emissao);
        } catch (Throwable $e) {
            report($e);

            return $this->rejeitar($nota, null, 'Erro ao montar a nota: '.$e->getMessage());
        }

        try {
            $resposta = $autorizador->autorizar($assinado);
        } catch (SefazIndisponivel) {
            // A nota pode ter chegado e a resposta é que se perdeu: confere antes de ir para a contingência.
            try {
                $resposta = $autorizador->consultar($nota->chave, $assinado);
            } catch (SefazIndisponivel) {
                $resposta = null;
            }

            if (! $resposta?->autorizada()) {
                return $this->contingencia($venda, $loja, $nota, $autorizador);
            }
        }

        return $this->registrar($nota, $resposta);
    }

    /**
     * Transmite uma nota emitida em contingência. Devolve true se saiu da contingência.
     */
    public function transmitir(NotaConsumidor $nota): bool
    {
        if ($nota->situacao !== 'contingencia') {
            return false;
        }

        $loja = Loja::query()->findOrFail($nota->loja_id);
        $nota->increment('tentativas');

        try {
            $resposta = $this->fabrica->nfce($loja)->autorizar($nota->xml);
        } catch (SefazIndisponivel) {
            $nota->update(['mensagem' => 'Ainda sem resposta da SEFAZ. Nova tentativa em alguns minutos.']);

            return false;
        }

        $this->registrar($nota, $resposta);

        return true;
    }

    /**
     * Cancela a NFC-e na SEFAZ (prazo da loja, normalmente 30 minutos).
     *
     * @throws NfceInvalida quando não dá para cancelar
     */
    public function cancelar(NotaConsumidor $nota, string $justificativa): void
    {
        $loja = Loja::query()->findOrFail($nota->loja_id);

        if ($nota->situacao === 'contingencia') {
            throw new NfceInvalida('A NFC-e desta venda ainda está em contingência. Transmita a nota (Notas de consumidor › Transmitir) e cancele em seguida.');
        }
        if ($nota->situacao !== 'autorizada') {
            return; // rejeitada ou já cancelada: não há nada valendo na SEFAZ
        }
        if (! $nota->cancelavel($loja->nfce_prazo_cancelamento)) {
            throw new NfceInvalida("A NFC-e passou do prazo de cancelamento ({$loja->nfce_prazo_cancelamento} minutos depois da autorização). Para desfazer a venda agora é preciso uma nota de devolução: fale com o contador.");
        }

        // A SEFAZ pede de 15 a 255 caracteres, sem acento problemático.
        $justificativa = mb_substr(str_pad(trim($justificativa), 15, '.'), 0, 255);

        try {
            $evento = $this->fabrica->nfce($loja)->cancelar($nota->chave, $nota->protocolo, $justificativa);
        } catch (SefazIndisponivel) {
            throw new NfceInvalida('A SEFAZ não respondeu ao cancelamento. Tente de novo em instantes.');
        }

        // 135/136: cancelamento registrado; 155: cancelamento homologado fora de prazo.
        if (! in_array($evento->status, ['135', '136', '155'], true)) {
            throw new NfceInvalida("A SEFAZ recusou o cancelamento: {$evento->motivo} ({$evento->status}).");
        }

        $nota->update(['situacao' => 'cancelada', 'cancelada_em' => now(), 'mensagem' => null]);
    }

    private function reservarNumero(Venda $venda, Loja $loja): NotaConsumidor
    {
        return DB::transaction(function () use ($venda, $loja) {
            $travada = Loja::query()->lockForUpdate()->findOrFail($loja->id);
            $numero = $travada->nfce_proximo_numero;
            $travada->update(['nfce_proximo_numero' => $numero + 1]);

            return $venda->nota()->create([
                'serie' => $travada->nfce_serie,
                'numero' => $numero,
                'situacao' => 'processando',
                'emitida_em' => now(),
            ]);
        });
    }

    private function contingencia(Venda $venda, Loja $loja, NotaConsumidor $nota, AutorizadorNfce $autorizador): NotaConsumidor
    {
        try {
            $emissao = now();
            $assinado = $autorizador->assinar($this->montar->montar($venda, $loja, $nota->serie, $nota->numero, 9, $emissao));
        } catch (Throwable $e) {
            report($e);

            return $this->rejeitar($nota, null, 'SEFAZ sem resposta e não foi possível emitir em contingência: '.$e->getMessage());
        }

        $this->guardarDados($nota, $assinado, 9, $emissao);
        $nota->update([
            'situacao' => 'contingencia',
            'status_sefaz' => null,
            'mensagem' => 'SEFAZ sem resposta: emitida em contingência. O sistema transmite sozinho assim que a SEFAZ voltar.',
            'xml' => $assinado,
        ]);

        return $nota;
    }

    private function registrar(NotaConsumidor $nota, RespostaNfce $resposta): NotaConsumidor
    {
        if ($resposta->autorizada()) {
            $nota->update([
                'situacao' => 'autorizada',
                'status_sefaz' => $resposta->status,
                'mensagem' => null,
                'protocolo' => $resposta->protocolo,
                'autorizada_em' => $resposta->autorizadaEm ? Carbon::parse($resposta->autorizadaEm) : now(),
                'xml' => $resposta->xmlAutorizado,
            ]);

            return $nota;
        }

        return $this->rejeitar($nota, $resposta->status, "Rejeitada pela SEFAZ: {$resposta->motivo} ({$resposta->status}).");
    }

    private function rejeitar(NotaConsumidor $nota, ?string $status, string $mensagem): NotaConsumidor
    {
        $nota->update(['situacao' => 'rejeitada', 'status_sefaz' => $status, 'mensagem' => mb_substr($mensagem, 0, 500)]);

        return $nota;
    }

    /** Chave, QR code e endereço de consulta saem do próprio XML assinado. */
    private function guardarDados(NotaConsumidor $nota, string $assinado, int $tipoEmissao, Carbon $emissao): void
    {
        $doc = new DOMDocument;
        $doc->loadXML($assinado);
        $infNFe = $doc->getElementsByTagName('infNFe')->item(0);

        $nota->update([
            'chave' => substr((string) $infNFe?->getAttribute('Id'), 3),
            'tipo_emissao' => $tipoEmissao,
            'emitida_em' => $emissao,
            'url_qrcode' => trim((string) $doc->getElementsByTagName('qrCode')->item(0)?->textContent),
            'url_consulta' => trim((string) $doc->getElementsByTagName('urlChave')->item(0)?->textContent),
            'xml' => $assinado,
            'tributos' => $this->montar->tributos !== null ? array_intersect_key($this->montar->tributos, array_flip(['federal', 'estadual', 'municipal', 'total', 'texto'])) : null,
        ]);
    }
}
