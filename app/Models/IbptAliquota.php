<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use Illuminate\Database\Eloquent\Model;

/** Carga tributária aproximada de um NCM (tabela do IBPT da loja). */
class IbptAliquota extends Model
{
    use PertenceALoja;

    public $timestamps = false;

    protected $fillable = ['ncm', 'ex', 'nacional', 'importado', 'estadual', 'municipal'];

    protected function casts(): array
    {
        return ['nacional' => 'decimal:2', 'importado' => 'decimal:2', 'estadual' => 'decimal:2', 'municipal' => 'decimal:2'];
    }
}
