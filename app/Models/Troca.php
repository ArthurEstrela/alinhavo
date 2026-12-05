<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Troca ou devolução no balcão. */
class Troca extends Model
{
    use PertenceALoja;

    public const MOTIVOS = [
        'tamanho' => 'Tamanho não serviu',
        'defeito' => 'Defeito',
        'nao_gostou' => 'Não gostou / desistiu',
        'presente' => 'Presente',
        'outro' => 'Outro',
    ];

    protected $fillable = ['numero', 'venda_id', 'cliente_id', 'user_id', 'destino', 'motivo', 'observacao', 'valor'];

    protected function casts(): array
    {
        return ['valor' => 'decimal:2'];
    }

    public function itens(): HasMany
    {
        return $this->hasMany(TrocaItem::class);
    }

    public function venda(): BelongsTo
    {
        return $this->belongsTo(Venda::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function vale(): HasOne
    {
        return $this->hasOne(Vale::class);
    }

    public function numeroFormatado(): string
    {
        return str_pad((string) $this->numero, 6, '0', STR_PAD_LEFT);
    }
}
