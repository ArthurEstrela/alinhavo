<?php

namespace App\Enums;

enum TipoMovimentacao: string
{
    case EntradaManual = 'entrada_manual';
    case EntradaNota = 'entrada_nota';
    case Ajuste = 'ajuste';
    case Venda = 'venda';
    case CancelamentoVenda = 'cancelamento_venda';
    case VendaSite = 'venda_site';
    case CancelamentoSite = 'cancelamento_site';
    case Troca = 'troca';

    public function rotulo(): string
    {
        return match ($this) {
            self::EntradaManual => 'Entrada manual',
            self::EntradaNota => 'Entrada por nota',
            self::Ajuste => 'Ajuste',
            self::Venda => 'Venda na loja',
            self::CancelamentoVenda => 'Venda cancelada',
            self::VendaSite => 'Venda no site',
            self::CancelamentoSite => 'Pedido do site cancelado',
            self::Troca => 'Troca/devolução',
        };
    }
}
