<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use App\Support\Documento;
use Illuminate\Database\Eloquent\Model;
use NFePHP\Common\Certificate;

/**
 * e-CNPJ A1 da loja (RF23, RF64). Arquivo e senha ficam criptografados com a APP_KEY.
 */
class CertificadoDigital extends Model
{
    use PertenceALoja;

    /** A partir de quantos dias antes do vencimento o sistema avisa. */
    public const AVISAR_COM_DIAS = 30;

    protected $table = 'certificados';

    protected $fillable = ['pfx', 'senha', 'cnpj', 'titular', 'valido_de', 'valido_ate', 'enviado_por'];

    protected $hidden = ['pfx', 'senha'];

    protected function casts(): array
    {
        return [
            'pfx' => 'encrypted',
            'senha' => 'encrypted',
            'valido_de' => 'datetime',
            'valido_ate' => 'datetime',
        ];
    }

    public function certificado(): Certificate
    {
        return Certificate::readPfx(base64_decode($this->pfx), $this->senha);
    }

    public function vencido(): bool
    {
        return $this->valido_ate->isPast();
    }

    public function diasParaVencer(): int
    {
        return (int) floor(now()->diffInDays($this->valido_ate, false));
    }

    public function vencendo(): bool
    {
        return ! $this->vencido() && $this->diasParaVencer() <= self::AVISAR_COM_DIAS;
    }

    /**
     * @return array<string, mixed>
     */
    public function paraTela(): array
    {
        return [
            'titular' => $this->titular,
            'cnpj' => Documento::formatarCnpj($this->cnpj),
            'validoDe' => $this->valido_de->format('d/m/Y'),
            'validoAte' => $this->valido_ate->format('d/m/Y'),
            'diasParaVencer' => $this->diasParaVencer(),
            'vencido' => $this->vencido(),
            'vencendo' => $this->vencendo(),
            'enviadoEm' => $this->updated_at->format('d/m/Y H:i'),
        ];
    }
}
