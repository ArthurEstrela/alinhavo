<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * NFC-e (modelo 65) de uma venda do caixa (RF75).
 */
class NotaConsumidor extends Model
{
    use PertenceALoja;

    protected $table = 'notas_consumidor';

    protected $fillable = [
        'venda_id', 'serie', 'numero', 'chave', 'situacao', 'tipo_emissao', 'status_sefaz', 'mensagem', 'protocolo',
        'emitida_em', 'autorizada_em', 'url_qrcode', 'url_consulta', 'xml', 'tentativas', 'cancelada_em', 'protocolo_cancelamento',
        'tributos',
    ];

    protected $hidden = ['xml'];

    protected function casts(): array
    {
        return [
            'emitida_em' => 'datetime',
            'tributos' => 'array',
            'autorizada_em' => 'datetime',
            'cancelada_em' => 'datetime',
            'tipo_emissao' => 'integer',
        ];
    }

    public function venda(): BelongsTo
    {
        return $this->belongsTo(Venda::class);
    }

    public function rotuloSituacao(): string
    {
        return match ($this->situacao) {
            'autorizada' => 'Autorizada',
            'contingencia' => 'Em contingência (falta transmitir)',
            'rejeitada' => 'Rejeitada',
            'cancelada' => 'Cancelada',
            default => 'Processando',
        };
    }

    /** Ainda dá para cancelar na SEFAZ (prazo contado da autorização). */
    public function cancelavel(int $prazoMinutos): bool
    {
        return $this->situacao === 'autorizada' && $this->autorizada_em && $this->autorizada_em->diffInMinutes(now()) < $prazoMinutos;
    }

    /**
     * @return array<string, mixed>
     */
    public function paraTela(): array
    {
        return [
            'id' => $this->id,
            'numero' => $this->numero,
            'serie' => $this->serie,
            'chave' => $this->chave ? trim(chunk_split($this->chave, 4, ' ')) : null,
            'situacao' => $this->situacao,
            'rotulo' => $this->rotuloSituacao(),
            'contingencia' => $this->tipo_emissao === 9,
            'mensagem' => $this->mensagem,
            'protocolo' => $this->protocolo,
            'emitidaEm' => $this->emitida_em->format('d/m/Y H:i:s'),
            'autorizadaEm' => $this->autorizada_em?->format('d/m/Y H:i:s'),
            'urlQrcode' => $this->url_qrcode,
            'urlConsulta' => $this->url_consulta,
            'tributos' => $this->tributos['texto'] ?? null,
        ];
    }
}
