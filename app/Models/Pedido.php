<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Pedido feito no site da loja (RF68–RF74). */
class Pedido extends Model
{
    use PertenceALoja;

    public const SITUACOES = [
        'aguardando_pagamento' => 'Aguardando pagamento',
        'pago' => 'Pago',
        'em_separacao' => 'Em separação',
        'enviado' => 'Enviado',
        'pronto_retirada' => 'Pronto para retirar',
        'entregue' => 'Entregue',
        'cancelado' => 'Cancelado',
        'expirado' => 'Expirado',
    ];

    protected $fillable = [
        'numero', 'token', 'cliente_id', 'venda_id', 'situacao', 'nome', 'cpf', 'email', 'telefone',
        'entrega', 'cep', 'logradouro', 'numero_endereco', 'complemento', 'bairro', 'cidade', 'uf',
        'frete_servico', 'frete_nome', 'frete_prazo', 'subtotal', 'frete', 'total',
        'forma_pagamento', 'parcelas', 'mp_pagamento_id', 'mp_status', 'mp_detalhe', 'pix_copia_cola', 'pix_qr_base64',
        'reserva_ate', 'pago_em', 'cancelado_em', 'motivo_cancelamento',
        'etiqueta_id', 'etiqueta_url', 'rastreio', 'enviado_em', 'entregue_em', 'estornado',
    ];

    protected $hidden = ['pix_qr_base64'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'frete' => 'decimal:2',
            'total' => 'decimal:2',
            'parcelas' => 'integer',
            'reserva_ate' => 'datetime',
            'pago_em' => 'datetime',
            'cancelado_em' => 'datetime',
            'enviado_em' => 'datetime',
            'entregue_em' => 'datetime',
            'estornado' => 'boolean',
        ];
    }

    public function itens(): HasMany
    {
        return $this->hasMany(PedidoItem::class);
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(PedidoEvento::class)->orderBy('id');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function venda(): BelongsTo
    {
        return $this->belongsTo(Venda::class);
    }

    public function numeroFormatado(): string
    {
        return str_pad((string) $this->numero, 6, '0', STR_PAD_LEFT);
    }

    public function rotuloSituacao(): string
    {
        return self::SITUACOES[$this->situacao] ?? $this->situacao;
    }

    public function aguardandoPagamento(): bool
    {
        return $this->situacao === 'aguardando_pagamento';
    }

    public function linkRastreio(): ?string
    {
        return $this->rastreio ? 'https://www.melhorrastreio.com.br/rastreio/'.urlencode($this->rastreio) : null;
    }

    public function linkPublico(Loja $loja): string
    {
        return $loja->urlSite().'/pedido/'.$this->token;
    }

    public function registrar(string $situacao, ?string $detalhe = null, ?int $usuarioId = null): void
    {
        $this->eventos()->create(['situacao' => $situacao, 'detalhe' => $detalhe, 'user_id' => $usuarioId]);
    }
}
