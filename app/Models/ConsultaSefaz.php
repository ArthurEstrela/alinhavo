<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma chave lida no DANFE e o andamento da busca na SEFAZ (RF21, RF22).
 */
class ConsultaSefaz extends Model
{
    use PertenceALoja;

    protected $table = 'consultas_sefaz';

    protected $fillable = [
        'chave', 'situacao', 'tentativas', 'ultimo_status', 'mensagem', 'ciencia_em',
        'proxima_tentativa_em', 'nota_entrada_id', 'usuario_id',
    ];

    protected function casts(): array
    {
        return [
            'ciencia_em' => 'datetime',
            'proxima_tentativa_em' => 'datetime',
            'tentativas' => 'integer',
        ];
    }

    public function nota(): BelongsTo
    {
        return $this->belongsTo(NotaEntrada::class, 'nota_entrada_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function podeTentarAgora(): bool
    {
        return $this->situacao === 'aguardando' && ($this->proxima_tentativa_em === null || $this->proxima_tentativa_em->isPast());
    }
}
