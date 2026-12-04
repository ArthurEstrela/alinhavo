<?php

namespace App\Models;

use App\Enums\TipoMovimentacao;
use App\Models\Concerns\PertenceALoja;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Uma linha do livro-razão do estoque. Nunca é alterada nem apagada.
 */
class Movimentacao extends Model
{
    use PertenceALoja;

    protected $table = 'movimentacoes_estoque';

    public const UPDATED_AT = null;

    protected $fillable = [
        'variacao_id', 'tipo', 'quantidade', 'saldo', 'motivo', 'usuario_id',
        'origem_type', 'origem_id', 'lote', 'validade',
    ];

    protected function casts(): array
    {
        return [
            'tipo' => TipoMovimentacao::class,
            'validade' => 'date',
        ];
    }

    public function variacao(): BelongsTo
    {
        return $this->belongsTo(Variacao::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function origem(): MorphTo
    {
        return $this->morphTo();
    }
}
