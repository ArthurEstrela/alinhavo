<?php

namespace App\Http\Controllers;

use App\Models\Assinatura;
use App\Models\Fatura;
use App\Support\LojaAtual;
use Inertia\Inertia;
use Inertia\Response;

/** A mensalidade do Alinhavo, vista pela loja (só administradores). */
class AssinaturaController extends Controller
{
    public function __invoke(LojaAtual $lojaAtual): Response
    {
        $assinatura = Assinatura::with('loja')->where('loja_id', $lojaAtual->id())->first();

        return Inertia::render('loja/assinatura', [
            'assinatura' => $assinatura ? [
                'plano' => $assinatura->loja->plano->rotulo(),
                'valorMensal' => (float) $assinatura->valor_mensal,
                'diaVencimento' => $assinatura->dia_vencimento,
                'gratisAte' => $assinatura->gratisAte()?->format('d/m/Y'),
                'cancelada' => $assinatura->situacao === 'cancelada',
            ] : null,
            'faturas' => Fatura::where('loja_id', $lojaAtual->id())->where('situacao', '!=', 'cancelada')
                ->orderByDesc('vencimento')->limit(24)->get()->map->paraTela(),
            'pix' => [
                'chave' => config('alinhavo.cobranca.pix_chave'),
                'favorecido' => config('alinhavo.cobranca.pix_favorecido'),
                'contato' => config('alinhavo.cobranca.contato'),
            ],
            'carencia' => config('alinhavo.cobranca.carencia'),
        ]);
    }
}
