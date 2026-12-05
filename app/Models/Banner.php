<?php

namespace App\Models;

use App\Models\Concerns\PertenceALoja;
use App\Site\Imagens;
use Illuminate\Database\Eloquent\Model;

class Banner extends Model
{
    use PertenceALoja;

    protected $fillable = ['caminho', 'titulo', 'subtitulo', 'link', 'ordem', 'ativo'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function url(int $tamanho = 1600): string
    {
        return Imagens::url($this->caminho, $tamanho);
    }
}
