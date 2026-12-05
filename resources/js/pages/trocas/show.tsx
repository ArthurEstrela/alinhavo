import { AvisoSucesso, Cabecalho } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { dinheiro } from '@/lib/formato';
import { Head, Link } from '@inertiajs/react';
import { Printer, ShoppingBag, Ticket } from 'lucide-react';
import { createPortal } from 'react-dom';

interface Vale {
    codigo: string;
    valor: number;
    saldo: number;
    validade: string;
    situacao: string;
    cliente: string | null;
}

interface Props {
    troca: {
        id: number;
        numero: string;
        quando: string;
        venda: string;
        vendaId: number;
        cliente: string | null;
        motivo: string;
        destino: 'vale' | 'dinheiro';
        valor: number;
        quem: string;
        itens: { descricao: string; quantidade: number; total: number }[];
        vale: Vale | null;
        loja: string;
    };
}

/** Bobina de 80 mm: o vale que o cliente leva (ou o comprovante da devolução). */
function Cupom({ troca }: Props) {
    const linha = <div className="my-2 border-t border-dashed border-black" />;
    return (
        <div className="font-mono text-[11px] leading-snug text-black">
            <p className="text-center text-sm font-bold">{troca.loja}</p>
            {linha}
            <p className="text-center font-bold">{troca.vale ? 'VALE-TROCA' : 'COMPROVANTE DE DEVOLUÇÃO'}</p>
            {troca.vale && <p className="text-center text-2xl font-bold tracking-widest">{troca.vale.codigo}</p>}
            {troca.vale && <p className="text-center text-base font-bold">{dinheiro(troca.vale.valor)}</p>}
            {troca.vale && <p className="text-center">Válido até {troca.vale.validade}</p>}
            {linha}
            <p>
                Troca nº {troca.numero} · {troca.quando}
            </p>
            <p>Venda nº {troca.venda}</p>
            {troca.cliente && <p>Cliente: {troca.cliente}</p>}
            {linha}
            {troca.itens.map((i, k) => (
                <p key={k} className="flex justify-between gap-2">
                    <span>
                        {i.quantidade}x {i.descricao}
                    </span>
                    <span>{dinheiro(i.total)}</span>
                </p>
            ))}
            {linha}
            <p className="flex justify-between font-bold">
                <span>{troca.vale ? 'Crédito' : 'Devolvido'}</span>
                <span>{dinheiro(troca.valor)}</span>
            </p>
            <p>Atendido por {troca.quem}</p>
            {linha}
            {troca.vale ? (
                <p className="text-center">
                    Apresente este código no caixa. Pode ser usado em mais de uma compra até acabar o saldo. Não é trocado por dinheiro.
                </p>
            ) : (
                <p className="text-center">Não é documento fiscal.</p>
            )}
        </div>
    );
}

export default function TrocaShow({ troca }: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Trocas', href: route('trocas.index') },
                { title: troca.numero, href: '#' },
            ]}
        >
            <Head title={`Troca ${troca.numero}`} />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo={`Troca nº ${troca.numero}`}
                    subtitulo={`${troca.quando} · ${troca.motivo} · ${troca.quem}`}
                    voltar={{ href: route('vendas.show', troca.vendaId), rotulo: `Venda ${troca.venda}` }}
                >
                    <Button variant="outline" onClick={() => window.print()}>
                        <Printer /> Imprimir
                    </Button>
                </Cabecalho>
                <AvisoSucesso />

                <section className="flex flex-col items-center gap-2 rounded-xl bg-[#e3efe5] px-6 py-8 text-center text-[#22552f]">
                    {troca.vale ? (
                        <>
                            <Ticket className="size-8" />
                            <p className="text-sm font-semibold">Vale-troca</p>
                            <p className="font-mono text-4xl font-bold tracking-widest">{troca.vale.codigo}</p>
                            <p className="font-serif text-3xl">{dinheiro(troca.vale.valor)}</p>
                            <p className="text-sm">
                                Válido até {troca.vale.validade}
                                {troca.vale.saldo < troca.vale.valor && ` · saldo ${dinheiro(troca.vale.saldo)}`}
                            </p>
                        </>
                    ) : (
                        <>
                            <p className="text-sm font-semibold">Devolução em dinheiro</p>
                            <p className="font-serif text-3xl">{dinheiro(troca.valor)}</p>
                            <p className="text-sm">Devolva ao cliente pela mesma forma que ele pagou.</p>
                        </>
                    )}
                    <div className="mt-3 flex flex-wrap justify-center gap-3">
                        <Button size="lg" variant="outline" className="bg-white" onClick={() => window.print()}>
                            <Printer /> Imprimir {troca.vale ? 'o vale' : 'comprovante'}
                        </Button>
                        <Button size="lg" asChild>
                            <Link href={route('vendas.create')}>
                                <ShoppingBag /> Ir para o caixa
                            </Link>
                        </Button>
                    </div>
                </section>

                <div className="mx-auto w-[72mm] bg-white p-3 shadow">
                    <Cupom troca={troca} />
                </div>
                {createPortal(
                    <div className="area-impressao cupom">
                        <Cupom troca={troca} />
                    </div>,
                    document.body,
                )}
            </div>
        </AppLayout>
    );
}
