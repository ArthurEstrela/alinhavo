<?php

namespace App\Fiscal\Certificado;

use Carbon\CarbonImmutable;
use NFePHP\Common\Certificate;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Lê o certificado e-CNPJ A1 (.pfx/.p12) enviado pela loja (RF23).
 *
 * Muitos A1 ainda vêm com criptografia antiga (RC2/3DES), que o OpenSSL 3 não
 * abre por padrão. Nesses casos o arquivo é convertido uma vez pelo `openssl`
 * de linha de comando (opção -legacy) e guardado já no formato atual.
 */
class LeitorCertificado
{
    /**
     * @return array{pfx: string, cnpj: string, titular: string, valido_de: CarbonImmutable, valido_ate: CarbonImmutable}
     */
    public function ler(string $conteudo, string $senha): array
    {
        if ($conteudo === '') {
            throw new CertificadoInvalido('O arquivo está vazio.');
        }

        $pfx = $conteudo;
        $certificado = $this->abrir($pfx, $senha);

        if (! $certificado) {
            $pfx = $this->converterLegado($conteudo, $senha);
            $certificado = $this->abrir($pfx, $senha);
        }

        if (! $certificado) {
            throw new CertificadoInvalido('Não foi possível abrir o certificado. Confira se é o arquivo .pfx do e-CNPJ A1.');
        }

        $cnpj = strtoupper((string) $certificado->getCnpj());
        if (strlen($cnpj) !== 14) {
            throw new CertificadoInvalido('Este certificado não é de empresa (e-CNPJ). Para buscar notas na SEFAZ é preciso o e-CNPJ A1 da loja.');
        }

        $validoAte = CarbonImmutable::instance($certificado->getValidTo());
        if ($validoAte->isPast()) {
            throw new CertificadoInvalido("Este certificado venceu em {$validoAte->format('d/m/Y')}. Envie o certificado renovado.");
        }

        // O nome vem como "RAZAO SOCIAL:CNPJ" no padrão ICP-Brasil.
        $titular = trim(explode(':', (string) $certificado->getCompanyName())[0]);

        return [
            'pfx' => $pfx,
            'cnpj' => $cnpj,
            'titular' => $titular !== '' ? $titular : $cnpj,
            'valido_de' => CarbonImmutable::instance($certificado->getValidFrom()),
            'valido_ate' => $validoAte,
        ];
    }

    private function abrir(string $pfx, string $senha): ?Certificate
    {
        try {
            return Certificate::readPfx($pfx, $senha);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Converte um PFX antigo para o formato atual (AES) com o mesmo conteúdo e senha.
     */
    private function converterLegado(string $conteudo, string $senha): string
    {
        $pasta = sys_get_temp_dir().'/alinhavo-cert-'.bin2hex(random_bytes(8));
        mkdir($pasta, 0700);
        $entrada = "$pasta/entrada.pfx";
        $pem = "$pasta/certificado.pem";
        $saida = "$pasta/saida.pfx";
        file_put_contents($entrada, $conteudo);

        try {
            // A senha vai por variável de ambiente, nunca na linha de comando.
            $ambiente = ['ALINHAVO_PFX_SENHA' => $senha];

            $ler = new Process(['openssl', 'pkcs12', '-legacy', '-in', $entrada, '-nodes', '-out', $pem, '-passin', 'env:ALINHAVO_PFX_SENHA'], null, $ambiente, null, 20);
            $ler->run();

            if (! $ler->isSuccessful()) {
                $erro = $ler->getErrorOutput();
                throw new CertificadoInvalido(str_contains($erro, 'mac verify') || str_contains($erro, 'invalid password')
                    ? 'Senha do certificado incorreta.'
                    : 'Não foi possível abrir o certificado. Confira se é o arquivo .pfx do e-CNPJ A1.');
            }

            $exportar = new Process(['openssl', 'pkcs12', '-export', '-in', $pem, '-out', $saida, '-passout', 'env:ALINHAVO_PFX_SENHA'], null, $ambiente, null, 20);
            $exportar->run();

            if (! $exportar->isSuccessful()) {
                throw new CertificadoInvalido('Não foi possível converter o certificado. Fale com o suporte.');
            }

            return (string) file_get_contents($saida);
        } finally {
            foreach ([$entrada, $pem, $saida] as $arquivo) {
                if (is_file($arquivo)) {
                    file_put_contents($arquivo, str_repeat("\0", (int) filesize($arquivo))); // apaga a chave privada do disco
                    unlink($arquivo);
                }
            }
            @rmdir($pasta);
        }
    }
}
