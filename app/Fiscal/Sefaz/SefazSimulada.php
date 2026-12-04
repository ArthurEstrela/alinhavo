<?php

namespace App\Fiscal\Sefaz;

/**
 * SEFAZ de mentira para testes e para demonstrar o fluxo sem certificado.
 *
 * Conhece as notas de database/seeders/dados/sefaz/{chave}.xml. Como a de
 * verdade, primeiro devolve só o resumo; depois da ciência, devolve o XML.
 * Qualquer outra chave: "nenhum documento localizado".
 */
class SefazSimulada implements Sefaz
{
    /** @var array<string, bool> */
    private static array $ciencias = [];

    /** Para testes: próximas respostas forçadas (cStat => motivo). @var array<int, array{0: string, 1: string}> */
    public static array $forcar = [];

    public static bool $foraDoAr = false;

    public static function reiniciar(): void
    {
        self::$ciencias = [];
        self::$forcar = [];
        self::$foraDoAr = false;
    }

    public function baixarPorChave(string $chave): RespostaDistribuicao
    {
        if (self::$foraDoAr) {
            throw new SefazIndisponivel('Sem resposta da SEFAZ (simulação).');
        }

        if ($forcada = array_shift(self::$forcar)) {
            return new RespostaDistribuicao($forcada[0], $forcada[1]);
        }

        $arquivo = database_path("seeders/dados/sefaz/{$chave}.xml");
        if (! is_file($arquivo)) {
            return new RespostaDistribuicao(RespostaDistribuicao::NADA_LOCALIZADO, 'Nenhum documento localizado');
        }

        return isset(self::$ciencias[$chave])
            ? new RespostaDistribuicao(RespostaDistribuicao::LOCALIZADO, 'Documento localizado', (string) file_get_contents($arquivo))
            : new RespostaDistribuicao(RespostaDistribuicao::LOCALIZADO, 'Documento localizado', null, resumo: true);
    }

    public function manifestarCiencia(string $chave): RespostaEvento
    {
        if (self::$foraDoAr) {
            throw new SefazIndisponivel('Sem resposta da SEFAZ (simulação).');
        }

        self::$ciencias[$chave] = true;

        return new RespostaEvento('135', 'Evento registrado e vinculado a NF-e');
    }
}
