<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Vale-troca: crédito do cliente, usado como pagamento no caixa. */
class Vale extends Model
{
    use PertenceALoja;

    protected $fillable = ['codigo', 'troca_id', 'cliente_id', 'valor', 'saldo', 'validade', 'cancelado_em'];

    protected function casts(): array
    {
        return ['valor' => 'decimal:2', 'saldo' => 'decimal:2', 'validade' => 'date', 'cancelado_em' => 'datetime'];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function troca(): BelongsTo
    {
        return $this->belongsTo(Troca::class);
    }

    /** Código curto, fácil de ditar e de ler no leitor: VT + 6 caracteres sem confusão (sem 0/O, 1/I). */
    public static function novoCodigo(int $lojaId): string
    {
        do {
            $codigo = 'VT'.collect(range(1, 6))->map(fn () => '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'[random_int(0, 31)])->implode('');
        } while (self::withoutGlobalScopes()->where('loja_id', $lojaId)->where('codigo', $codigo)->exists());

        return $codigo;
    }

    public static function normalizar(?string $codigo): string
    {
        return Str::upper(preg_replace('/[^A-Za-z0-9]/', '', (string) $codigo));
    }

    public function situacao(): string
    {
        return match (true) {
            $this->cancelado_em !== null => 'cancelado',
            (float) $this->saldo <= 0 => 'usado',
            $this->validade->endOfDay()->isPast() => 'vencido',
            default => 'ativo',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function paraTela(): array
    {
        return [
            'id' => $this->id,
            'codigo' => $this->codigo,
            'valor' => (float) $this->valor,
            'saldo' => (float) $this->saldo,
            'validade' => $this->validade->format('d/m/Y'),
            'situacao' => $this->situacao(),
            'cliente' => $this->cliente?->nome,
        ];
    }
}
