<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use App\Site\Imagens;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** RF55: foto do produto, guardada em três tamanhos (400, 800 e 1600 px, WebP). */
class ProdutoFoto extends Model
{
    use PertenceALoja;

    protected $table = 'produto_fotos';

    protected $fillable = ['produto_id', 'caminho', 'cor', 'ordem', 'largura', 'altura'];

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class);
    }

    public function url(int $tamanho = 800): string
    {
        return Imagens::url($this->caminho, $tamanho);
    }

    /**
     * @return array<string, mixed>
     */
    public function paraTela(): array
    {
        return [
            'id' => $this->id,
            'cor' => $this->cor,
            'miniatura' => $this->url(400),
            'url' => $this->url(800),
            'grande' => $this->url(1600),
            'largura' => $this->largura,
            'altura' => $this->altura,
        ];
    }
}
