<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * RF16: "o produto CAM-BAS-PT-M deste fornecedor é a nossa Camiseta M · Preta".
 */
class VinculoFornecedor extends Model
{
    use PertenceALoja;

    protected $table = 'vinculos_fornecedor';

    protected $fillable = ['fornecedor_cnpj', 'codigo_fornecedor', 'variacao_id'];

    public function variacao(): BelongsTo
    {
        return $this->belongsTo(Variacao::class);
    }
}
