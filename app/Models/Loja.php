<?php

namespace App\Models;

use App\Enums\Perfil;
use App\Enums\Plano;
use App\Support\Documento;
use Database\Factories\LojaFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Loja extends Model
{
    /** @use HasFactory<LojaFactory> */
    use HasFactory;

    protected $table = 'lojas';

    protected $fillable = [
        'nome',
        'razao_social',
        'cnpj',
        'slug',
        'plano',
        'ativa',
        'suspensa_em',
        'motivo_suspensao',
        'suspensa_por',
        'termos_versao',
        'site_ativo',
        'site_config',
        'site_logo',
        'dominio_proprio',
        'estoque_seguranca',
        'reserva_pix_minutos',
        'mp_access_token',
        'mp_public_key',
        'me_token',
        'me_sandbox',
        'frete_config',
        'prazo_troca_dias',
        'validade_vale_dias',
        'margem_padrao',
        'estoque_minimo_padrao',
        'uf',
        'ambiente_sefaz',
        'desconto_maximo_vendedor',
        'parcelas_maximas',
        'controle_caixa',
        'ibpt_versao', 'ibpt_chave', 'ibpt_fonte', 'ibpt_vigencia_inicio', 'ibpt_vigencia_fim', 'ibpt_importada_em',
        'inscricao_estadual', 'regime_tributario', 'logradouro', 'numero', 'complemento', 'bairro', 'municipio',
        'codigo_municipio', 'cep', 'telefone', 'nfce_ativa', 'nfce_serie', 'nfce_proximo_numero', 'nfce_csc_id',
        'nfce_csc', 'nfce_csosn', 'nfce_cst_pis_cofins', 'nfce_tipo_pix', 'nfce_prazo_cancelamento',
    ];

    protected $hidden = ['nfce_csc', 'mp_access_token', 'me_token'];

    protected function casts(): array
    {
        return [
            'plano' => Plano::class,
            'ativa' => 'boolean',
            'suspensa_em' => 'datetime',
            'site_ativo' => 'boolean',
            'site_config' => 'array',
            'mp_access_token' => 'encrypted',
            'me_token' => 'encrypted',
            'me_sandbox' => 'boolean',
            'frete_config' => 'array',
            'margem_padrao' => 'decimal:2',
            'estoque_minimo_padrao' => 'integer',
            'ambiente_sefaz' => 'integer',
            'desconto_maximo_vendedor' => 'decimal:2',
            'parcelas_maximas' => 'integer',
            'controle_caixa' => 'boolean',
            'ibpt_vigencia_inicio' => 'date',
            'ibpt_vigencia_fim' => 'date',
            'ibpt_importada_em' => 'datetime',
            'regime_tributario' => 'integer',
            'nfce_ativa' => 'boolean',
            'nfce_serie' => 'integer',
            'nfce_proximo_numero' => 'integer',
            'nfce_csc' => 'encrypted',
            'nfce_prazo_cancelamento' => 'integer',
        ];
    }

    /** Endereço do site da loja: domínio próprio ou {slug}.{dominio dos sites}. */
    public function urlSite(): string
    {
        $app = parse_url((string) config('app.url'));
        $esquema = $app['scheme'] ?? 'https';

        if ($this->dominio_proprio) {
            return "https://{$this->dominio_proprio}";
        }

        $porta = isset($app['port']) ? ':'.$app['port'] : '';

        return "{$esquema}://{$this->slug}.".config('alinhavo.site.dominio').$porta;
    }

    public function assinatura(): HasOne
    {
        return $this->hasOne(Assinatura::class);
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(EventoPlataforma::class)->latest('id');
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function administradoresAtivos(): HasMany
    {
        return $this->usuarios()
            ->where('perfil', Perfil::Administrador->value)
            ->where('ativo', true);
    }

    /** CNPJ sempre guardado limpo (14 caracteres), venha de onde vier. */
    protected function cnpj(): Attribute
    {
        return Attribute::make(set: fn (?string $valor) => blank($valor) ? null : Documento::limparCnpj($valor));
    }

    public function certificado(): HasOne
    {
        // O certificado tem o escopo da loja atual; aqui a relação já filtra pela loja.
        return $this->hasOne(CertificadoDigital::class)->withoutGlobalScope('loja');
    }
}
