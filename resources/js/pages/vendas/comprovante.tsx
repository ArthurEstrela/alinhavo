import { Button } from '@/components/ui/button';
import { dinheiro } from '@/lib/formato';
import { type VendaDetalhe } from '@/lib/venda';
import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useEffect } from 'react';
import { createPortal } from 'react-dom';

interface Loja {
    nome: string;
    razaoSocial: string | null;
    cnpj: string | null;
}

/** O cupom em si: o mesmo na tela e na bobina de 80 mm. */
function Cupom({ venda, loja }: { venda: VendaDetalhe; loja: Loja }) {
    const linha = <div className="my-2 border-t border-dashed border-black" />;

    return (
        <div className="font-mono text-[11px] leading-snug text-black">
            <p className="text-center text-sm font-bold">{loja.nome}</p>
            {loja.razaoSocial && <p className="text-center">{loja.razaoSocial}</p>}
            {loja.cnpj && <p className="text-center">CNPJ {loja.cnpj}</p>}
            {linha}
            <p className="text-center font-bold">COMPROVANTE DE VENDA Nº {venda.numero}</p>
            <p className="text-center">{venda.quando}</p>
            {venda.cancelada && <p className="text-center font-bold">*** VENDA CANCELADA ***</p>}
            {linha}
            {venda.itens.map((i) => (
                <div key={i.id} className="mb-1">
                    <p>
                        {i.produto} {i.variacao}
                    </p>
                    <p className="flex justify-between">
                        <span>
                            {i.quantidade} x {dinheiro(i.preco)}
                        </span>
                        <span>{dinheiro(i.total)}</span>
                    </p>
                </div>
            ))}
            {linha}
            <p className="flex justify-between">
                <span>Subtotal</span>
                <span>{dinheiro(venda.subtotal)}</span>
            </p>
            {venda.desconto > 0 && (
                <p className="flex justify-between">
                    <span>Desconto</span>
                    <span>-{dinheiro(venda.desconto)}</span>
                </p>
            )}
            <p className="flex justify-between text-sm font-bold">
                <span>TOTAL</span>
                <span>{dinheiro(venda.total)}</span>
            </p>
            {linha}
            {venda.pagamentos.map((p, i) => (
                <p key={i} className="flex justify-between">
                    <span>
                        {p.forma}
                        {p.parcelas > 1 && ` ${p.parcelas}x`}
                    </span>
                    <span>{dinheiro(p.recebido ?? p.valor)}</span>
                </p>
            ))}
            {venda.troco > 0 && (
                <p className="flex justify-between">
                    <span>Troco</span>
                    <span>{dinheiro(venda.troco)}</span>
                </p>
            )}
            {linha}
            {venda.cliente && <p>Cliente: {venda.cliente.nome}</p>}
            <p>Vendedor: {venda.vendedor}</p>
            {linha}
            <p className="text-center">Não é documento fiscal.</p>
            <p className="text-center">Obrigado pela preferência!</p>
        </div>
    );
}

export default function Comprovante({ venda, loja }: { venda: VendaDetalhe; loja: Loja }) {
    useEffect(() => {
        if (new URLSearchParams(window.location.search).get('imprimir')) setTimeout(() => window.print(), 300);
    }, []);

    return (
        <div className="flex min-h-screen flex-col items-center gap-4 bg-[#f6f4f0] p-6">
            <Head title={`Comprovante ${venda.numero}`} />
            <Button onClick={() => window.print()}>
                <Printer /> Imprimir
            </Button>
            <div className="w-[72mm] bg-white p-3 shadow">
                <Cupom venda={venda} loja={loja} />
            </div>
            {createPortal(
                <div className="area-impressao cupom">
                    <Cupom venda={venda} loja={loja} />
                </div>,
                document.body,
            )}
        </div>
    );
}
