<?php

namespace App\Fiscal\Sefaz;

use App\Fiscal\ChaveAcesso;
use App\Fiscal\ImportarNota;
use App\Fiscal\NfeInvalida;
use App\Fiscal\NotaJaImportada;
use App\Models\ConsultaSefaz;
use App\Models\Loja;
use App\Models\NotaEntrada;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * RF21 e RF22: a pessoa lê o código de barras do DANFE e o sistema baixa a nota na SEFAZ.
 *
 * 1. Consulta a chave (NFeDistribuicaoDFe / consChNFe).
 * 2. Se vier só o resumo, registra a Ciência da Operação (210210) e consulta de novo.
 * 3. Com o XML completo, importa como se fosse o arquivo (a conferência é a mesma).
 *
 * Respeita as regras de uso da NT 2014.002: no máximo 20 consultas por chave por
 * hora, 1 hora de espera depois de "nenhum documento" e 1 hora de bloqueio do CNPJ
 * em caso de consumo indevido (656). Quando não dá na hora, a consulta fica
 * "aguardando" e o comando alinhavo:consultar-sefaz tenta de novo sozinho.
 */
class BuscarNotaNaSefaz
{
    public const MAXIMO_TENTATIVAS = 12;

    public function __construct(private FabricaSefaz $fabrica, private ImportarNota $importar) {}

    public function solicitar(string $codigo, Loja $loja, int $usuarioId): ConsultaSefaz
    {
        $chave = preg_replace('/\D/', '', $codigo);

        if (! ChaveAcesso::valida($chave)) {
            throw new NfeInvalida('Código inválido. Leia o código de barras do DANFE (44 números) ou digite a chave de acesso.');
        }

        $modelo = ChaveAcesso::partes($chave)['modelo'];
        if ($modelo !== '55') {
            throw new NfeInvalida($modelo === '65' ? 'Esta chave é de uma NFC-e (cupom de consumidor), não de nota de fornecedor.' : 'Esta chave não é de uma NF-e.');
        }

        if ($nota = NotaEntrada::query()->where('chave', $chave)->first()) {
            throw new NotaJaImportada($nota);
        }

        $this->exigirConfiguracao($loja);

        $consulta = ConsultaSefaz::query()->firstOrCreate(['chave' => $chave], ['usuario_id' => $usuarioId]);

        if ($consulta->situacao !== 'aguardando') {
            // Leu de novo uma chave que tinha dado erro: começa outra vez.
            $consulta->update(['situacao' => 'aguardando', 'tentativas' => 0, 'mensagem' => null, 'proxima_tentativa_em' => null, 'usuario_id' => $usuarioId]);
        }

        if ($consulta->podeTentarAgora()) {
            $this->tentar($consulta, $loja);
        }

        return $consulta->refresh();
    }

    /**
     * Uma tentativa. Nunca lança erro de SEFAZ: o resultado fica gravado na consulta.
     */
    public function tentar(ConsultaSefaz $consulta, Loja $loja): void
    {
        if ($consulta->situacao !== 'aguardando') {
            return;
        }

        $bloqueadaAte = Cache::get($this->chaveBloqueio($loja));
        if ($bloqueadaAte && Carbon::parse($bloqueadaAte)->isFuture()) {
            $consulta->update([
                'proxima_tentativa_em' => Carbon::parse($bloqueadaAte),
                'mensagem' => 'A SEFAZ pediu uma pausa nas consultas deste CNPJ. Tentamos de novo às '.Carbon::parse($bloqueadaAte)->format('H:i').'.',
            ]);

            return;
        }

        try {
            $this->exigirConfiguracao($loja);
        } catch (NfeInvalida $e) {
            $this->falhar($consulta, $e->getMessage());

            return;
        }

        $sefaz = $this->fabrica->para($loja, $loja->certificado);
        $consulta->increment('tentativas');

        try {
            $resposta = $sefaz->baixarPorChave($consulta->chave);

            if ($resposta->status === RespostaDistribuicao::LOCALIZADO && $resposta->resumo && ! $consulta->ciencia_em) {
                $evento = $sefaz->manifestarCiencia($consulta->chave);

                if (! $evento->registrado()) {
                    $this->falhar($consulta, "A SEFAZ recusou a ciência da operação ({$evento->status}: {$evento->motivo}).", $evento->status);

                    return;
                }

                $consulta->update(['ciencia_em' => now()]);
                $resposta = $sefaz->baixarPorChave($consulta->chave);
            }
        } catch (SefazIndisponivel) {
            $this->aguardar($consulta, null, 'A SEFAZ não respondeu. Tentamos de novo em 15 minutos.', 15);

            return;
        }

        $this->tratar($consulta, $resposta, $loja);
    }

    private function tratar(ConsultaSefaz $consulta, RespostaDistribuicao $resposta, Loja $loja): void
    {
        match (true) {
            $resposta->status === RespostaDistribuicao::LOCALIZADO && $resposta->xml !== null => $this->importar($consulta, $resposta->xml, $loja),

            $resposta->status === RespostaDistribuicao::LOCALIZADO => $this->aguardar(
                $consulta, $resposta->status,
                'Ciência da operação registrada. A SEFAZ está liberando o XML; tentamos de novo em alguns minutos.',
                min(60, 5 * 2 ** max(0, $consulta->tentativas - 1)),
            ),

            $resposta->status === RespostaDistribuicao::NADA_LOCALIZADO => $this->aguardar(
                $consulta, $resposta->status,
                'A SEFAZ ainda não tem esta nota para o CNPJ da loja (nota recém-emitida ou emitida para outro CNPJ). Tentamos de novo em 1 hora.',
                60,
            ),

            $resposta->status === RespostaDistribuicao::CONSUMO_INDEVIDO => $this->bloquear($consulta, $loja),

            default => $this->falhar($consulta, "A SEFAZ respondeu: {$resposta->motivo} ({$resposta->status}).", $resposta->status),
        };
    }

    private function importar(ConsultaSefaz $consulta, string $xml, Loja $loja): void
    {
        try {
            $nota = $this->importar->executar($xml, $loja, $consulta->usuario_id, 'sefaz');
        } catch (NotaJaImportada $e) {
            $nota = $e->nota;
        } catch (NfeInvalida $e) {
            $this->falhar($consulta, $e->getMessage(), '138');

            return;
        }

        $consulta->update([
            'situacao' => 'concluida',
            'ultimo_status' => '138',
            'mensagem' => null,
            'proxima_tentativa_em' => null,
            'nota_entrada_id' => $nota->id,
        ]);
    }

    private function aguardar(ConsultaSefaz $consulta, ?string $status, string $mensagem, int $minutos): void
    {
        if ($consulta->tentativas >= self::MAXIMO_TENTATIVAS) {
            $this->falhar($consulta, 'Depois de '.self::MAXIMO_TENTATIVAS.' tentativas a SEFAZ não liberou a nota. Peça o XML ao fornecedor e importe o arquivo.', $status);

            return;
        }

        $consulta->update([
            'ultimo_status' => $status,
            'mensagem' => $mensagem,
            'proxima_tentativa_em' => now()->addMinutes($minutos),
        ]);
    }

    private function bloquear(ConsultaSefaz $consulta, Loja $loja): void
    {
        $ate = now()->addMinutes(61);
        Cache::put($this->chaveBloqueio($loja), $ate->toIso8601String(), $ate);

        $consulta->update([
            'ultimo_status' => RespostaDistribuicao::CONSUMO_INDEVIDO,
            'mensagem' => 'A SEFAZ bloqueou as consultas deste CNPJ por 1 hora (consumo indevido). Tentamos de novo às '.$ate->format('H:i').'.',
            'proxima_tentativa_em' => $ate,
        ]);
    }

    private function falhar(ConsultaSefaz $consulta, string $mensagem, ?string $status = null): void
    {
        $consulta->update([
            'situacao' => 'erro',
            'ultimo_status' => $status,
            'mensagem' => $mensagem,
            'proxima_tentativa_em' => null,
        ]);
    }

    /**
     * Sem certificado válido não há como consultar (na SEFAZ simulada, dispensa).
     */
    private function exigirConfiguracao(Loja $loja): void
    {
        if ($this->fabrica->simulada()) {
            return;
        }

        if (! $loja->cnpj) {
            throw new NfeInvalida('Cadastre o CNPJ da loja em Configurações da loja para buscar notas na SEFAZ.');
        }

        $certificado = $loja->certificado;
        if (! $certificado) {
            throw new NfeInvalida('Cadastre o certificado digital (e-CNPJ A1) da loja em Configurações da loja para buscar notas na SEFAZ.');
        }

        if ($certificado->vencido()) {
            throw new NfeInvalida("O certificado digital da loja venceu em {$certificado->valido_ate->format('d/m/Y')}. Envie o certificado renovado.");
        }
    }

    private function chaveBloqueio(Loja $loja): string
    {
        return "sefaz:bloqueio:{$loja->id}";
    }
}
