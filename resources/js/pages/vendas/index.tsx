import { AvisoSucesso, Cabecalho, Paginacao, type Paginado, Tabela, Td, Th, Vazio } from '@/components/pagina';
import { Periodo } from '@/components/periodo';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatarData } from '@/lib/datas';
import { dinheiro } from '@/lib/formato';
import { Head, Link } from '@inertiajs/react';
import { ShoppingBag } from 'lucide-react';

interface VendaLinha {
    id: number;
    numero: string;
    hora: string;
    cliente: string | null;
    vendedor: string;
    pecas: number;
    total: number;
    formas: string[];
    cancelada: boolean;
}

export default function VendasIndex({
    vendas,
    resumo,
    filtros,
    somenteMinhas,
}: {
    vendas: Paginado<VendaLinha>;
    resumo: { quantidade: number; total: number; canceladas: number };
    filtros: { de: string; ate: string };
    somenteMinhas: boolean;
}) {
    const periodo = filtros.de === filtros.ate ? formatarData(filtros.de) : `${formatarData(filtros.de)} a ${formatarData(filtros.ate)}`;

    return (
        <AppLayout breadcrumbs={[{ title: 'Vendas', href: '/vendas' }]}>
            <Head title="Vendas" />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho titulo="Vendas" subtitulo={somenteMinhas ? 'As suas vendas no período.' : 'Vendas do balcão no período.'}>
                    <Button asChild>
                        <Link href={route('vendas.create')}>
                            <ShoppingBag /> Nova venda
                        </Link>
                    </Button>
                </Cabecalho>
                <AvisoSucesso />

                <Periodo rota={route('vendas.index')} de={filtros.de} ate={filtros.ate} />

                <section className="grid gap-4 sm:grid-cols-3">
                    <div className="bg-card rounded-xl border p-5">
                        <p className="text-muted-foreground text-sm">Vendido · {periodo}</p>
                        <p className="font-serif text-4xl font-semibold">{dinheiro(resumo.total)}</p>
                    </div>
                    <div className="bg-card rounded-xl border p-5">
                        <p className="text-muted-foreground text-sm">Vendas</p>
                        <p className="font-serif text-4xl font-semibold">{resumo.quantidade}</p>
                        {resumo.canceladas > 0 && <p className="text-muted-foreground text-xs">+ {resumo.canceladas} canceladas</p>}
                    </div>
                    <div className="bg-card rounded-xl border p-5">
                        <p className="text-muted-foreground text-sm">Ticket médio</p>
                        <p className="font-serif text-4xl font-semibold">{dinheiro(resumo.quantidade ? resumo.total / resumo.quantidade : 0)}</p>
                    </div>
                </section>

                {vendas.data.length === 0 ? (
                    <Vazio mensagem="Nenhuma venda no período." />
                ) : (
                    <Tabela minimo={760}>
                        <thead>
                            <tr>
                                <Th>Nº</Th>
                                <Th>Hora</Th>
                                <Th>Cliente</Th>
                                <Th>Vendedor</Th>
                                <Th>Pagamento</Th>
                                <Th direita>Peças</Th>
                                <Th direita>Total</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {vendas.data.map((v) => (
                                <tr key={v.id} className={`hover:bg-muted/50 ${v.cancelada ? 'opacity-60' : ''}`}>
                                    <Td>
                                        <Link href={route('vendas.show', v.id)} className="text-dourado-texto font-mono font-semibold">
                                            {v.numero}
                                        </Link>
                                        {v.cancelada && <span className="ml-2 text-xs font-semibold text-[#8a2a1b]">cancelada</span>}
                                    </Td>
                                    <Td className="whitespace-nowrap">{v.hora}</Td>
                                    <Td>{v.cliente ?? <span className="text-muted-foreground">—</span>}</Td>
                                    <Td>{v.vendedor}</Td>
                                    <Td className="text-xs">{v.formas.join(' + ')}</Td>
                                    <Td direita className="font-mono">
                                        {v.pecas}
                                    </Td>
                                    <Td direita className={`font-mono font-semibold ${v.cancelada ? 'line-through' : ''}`}>
                                        {dinheiro(v.total)}
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Tabela>
                )}
                <Paginacao pagina={vendas} />
            </div>
        </AppLayout>
    );
}
