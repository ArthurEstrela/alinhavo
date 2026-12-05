<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventoPlataforma extends Model
{
    protected $table = 'eventos_plataforma';

    public const UPDATED_AT = null;

    protected $fillable = ['loja_id', 'operador_id', 'acao', 'detalhe'];

    public function operador(): BelongsTo
    {
        return $this->belongsTo(Operador::class);
    }

    public static function registrar(Loja $loja, string $acao, ?string $detalhe = null, ?Operador $operador = null): self
    {
        return self::create([
            'loja_id' => $loja->id,
            'operador_id' => $operador?->id,
            'acao' => $acao,
            'detalhe' => $detalhe,
        ]);
    }
}
