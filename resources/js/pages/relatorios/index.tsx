import { GraficoBarras } from '@/components/grafico-barras';
import { Cabecalho, Tabela, Td, Th, Vazio } from '@/components/pagina';
import { Periodo } from '@/components/periodo';
import AppLayout from '@/layouts/app-layout';
import { formatarData } from '@/lib/datas';
import { dinheiro } from '@/lib/formato';
import { Head, Link } from '@inertiajs/react';
import { type ReactNode } from 'react';

interface Props {
    filtros: { de: string; ate: string };
    resumo: {
        vendas: number;
        total: number;
        pecas: number;
        descontos: number;
        ticketMedio: number;
        lucroBruto: number;
        margem: number | null;
        canceladas: number;
    };
    porDia: { data: string; total: number; vendas: number }[];
    porForma: { forma: string; vendas: number; total: number }[];
    porVendedor: { nome: string; vendas: number; total: number; descontos: number }[];
    porCanal: { canal: string; vendas: number; total: number }[];
    maisVendidos: { id: number; codigo: string; nome: string; pecas: number; total: number }[];
    entradas: { fornecedor: string; entradas: number; pecas: number; custo: number }[];
    estoque: {
        zeradas: number;
        baixas: number;
        produtosBaixos: number;
        lista: { produtoId: number; produto: string; variacao: string; quantidade: number; minimo: number }[];
    };
}

const pct = (parte: number, todo: number) => (todo > 0 ? `${Math.round((parte / todo) * 100)}%` : '—');

function Cartao({ titulo, valor, detalhe }: { titulo: string; valor: string; detalhe?: ReactNode }) {
    return (
        <div className="bg-card rounded-xl border p-5">
            <p className="text-muted-foreground text-sm">{titulo}</p>
            <p className="font-serif text-3xl font-semibold">{valor}</p>
            {detalhe && <p className="text-muted-foreground text-xs">{detalhe}</p>}
        </div>
    );
}

function Secao({ titulo, children, ajuda }: { titulo: string; children: ReactNode; ajuda?: string }) {
    return (
        <section className="flex min-w-0 flex-col gap-3">
            <div>
                <h2 className="font-serif text-2xl font-semibold">{titulo}</h2>
                {ajuda && <p className="text-muted-foreground text-sm">{ajuda}</p>}
            </div>
            {children}
        </section>
    );
}

const diaSemana = new Intl.DateTimeFormat('pt-BR', { weekday: 'short' });

export default function Relatorios({ filtros, resumo, porDia, porForma, porVendedor, porCanal, maisVendidos, entradas, estoque }: Props) {
    const periodo = filtros.de === filtros.ate ? formatarData(filtros.de) : `${formatarData(filtros.de)} a ${formatarData(filtros.ate)}`;

    return (
        <AppLayout breadcrumbs={[{ title: 'Relatórios', href: '/relatorios' }]}>
            <Head title="Relatórios" />
            <div className="flex flex-1 flex-col gap-8 p-6 md:p-8">
                <Cabecalho titulo="Relatórios" subtitulo={`Período: ${periodo}`} />
                <Periodo rota={route('relatorios')} de={filtros.de} ate={filtros.ate} />

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Cartao
                        titulo="Vendido"
                        valor={dinheiro(resumo.total)}
                        detalhe={`${resumo.vendas} ${resumo.vendas === 1 ? 'venda' : 'vendas'} · ${resumo.pecas} ${resumo.pecas === 1 ? 'peça' : 'peças'}`}
                    />
                    <Cartao
                        titulo="Ticket médio"
                        valor={dinheiro(resumo.ticketMedio)}
                        detalhe={
                            resumo.canceladas > 0
                                ? `${resumo.canceladas} ${resumo.canceladas === 1 ? 'venda cancelada' : 'vendas canceladas'} fora da conta`
                                : undefined
                        }
                    />
                    <Cartao
                        titulo="Lucro bruto"
                        valor={dinheiro(resumo.lucroBruto)}
                        detalhe={resumo.margem !== null ? `margem de ${resumo.margem.toLocaleString('pt-BR')}% sobre o vendido` : undefined}
                    />
                    <Cartao
                        titulo="Descontos dados"
                        valor={dinheiro(resumo.descontos)}
                        detalhe={pct(resumo.descontos, resumo.total + resumo.descontos) + ' do preço cheio'}
                    />
                </section>

                {porDia.length > 1 && (
                    <Secao titulo="Vendido por dia">
                        <div className="bg-card rounded-xl border p-5">
                            {porDia.every((d) => d.total === 0) ? (
                                <p className="text-muted-foreground py-6 text-center text-sm">Sem vendas no período.</p>
                            ) : (
                                <GraficoBarras
                                    titulo="Vendido por dia no período"
                                    pontos={porDia.map((d) => {
                                        const data = new Date(`${d.data}T12:00:00`);
                                        return {
                                            rotulo: formatarData(d.data).slice(0, 5),
                                            detalhe: `${diaSemana.format(data)} ${formatarData(d.data)} · ${d.vendas} ${d.vendas === 1 ? 'venda' : 'vendas'}`,
                                            valor: d.total,
                                        };
                                    })}
                                />
                            )}
                            <details className="mt-3 text-sm">
                                <summary className="text-dourado-texto cursor-pointer font-semibold">Ver em tabela</summary>
                                <table className="mt-2 w-full max-w-md text-sm">
                                    <tbody>
                                        {porDia.map((d) => (
                                            <tr key={d.data} className="border-b">
                                                <td className="py-1">{formatarData(d.data)}</td>
                                                <td className="py-1 text-right font-mono">{d.vendas}</td>
                                                <td className="py-1 text-right font-mono">{dinheiro(d.total)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </details>
                        </div>
                    </Secao>
                )}

                <div className="grid gap-8 xl:grid-cols-2">
                    <Secao titulo="Formas de pagamento">
                        {porForma.length === 0 ? (
                            <Vazio mensagem="Sem vendas no período." />
                        ) : (
                            <Tabela minimo={420}>
                                <thead>
                                    <tr>
                                        <Th>Forma</Th>
                                        <Th direita>Vendas</Th>
                                        <Th direita>Valor</Th>
                                        <Th direita>%</Th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {porForma.map((f) => (
                                        <tr key={f.forma}>
                                            <Td>{f.forma}</Td>
                                            <Td direita className="font-mono">
                                                {f.vendas}
                                            </Td>
                                            <Td direita className="font-mono">
                                                {dinheiro(f.total)}
                                            </Td>
                                            <Td direita className="text-muted-foreground">
                                                {pct(f.total, resumo.total)}
                                            </Td>
                                        </tr>
                                    ))}
                                </tbody>
                            </Tabela>
                        )}
                    </Secao>

                    <Secao titulo="Por vendedor">
                        {porVendedor.length === 0 ? (
                            <Vazio mensagem="Sem vendas no período." />
                        ) : (
                            <Tabela minimo={480}>
                                <thead>
                                    <tr>
                                        <Th>Vendedor</Th>
                                        <Th direita>Vendas</Th>
                                        <Th direita>Vendido</Th>
                                        <Th direita>Ticket médio</Th>
                                        <Th direita>Descontos</Th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {porVendedor.map((v) => (
                                        <tr key={v.nome}>
                                            <Td>{v.nome}</Td>
                                            <Td direita className="font-mono">
                                                {v.vendas}
                                            </Td>
                                            <Td direita className="font-mono font-semibold">
                                                {dinheiro(v.total)}
                                            </Td>
                                            <Td direita className="font-mono">
                                                {dinheiro(v.total / v.vendas)}
                                            </Td>
                                            <Td direita className="text-muted-foreground font-mono">
                                                {dinheiro(v.descontos)}
                                            </Td>
                                        </tr>
                                    ))}
                                </tbody>
                            </Tabela>
                        )}
                    </Secao>
                </div>

                <Secao titulo="Mais vendidos" ajuda="Por peças vendidas no período.">
                    {maisVendidos.length === 0 ? (
                        <Vazio mensagem="Sem vendas no período." />
                    ) : (
                        <Tabela minimo={560}>
                            <thead>
                                <tr>
                                    <Th>#</Th>
                                    <Th>Produto</Th>
                                    <Th direita>Peças</Th>
                                    <Th direita>Vendido</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {maisVendidos.map((p, i) => (
                                    <tr key={p.id}>
                                        <Td className="text-muted-foreground font-mono">{i + 1}</Td>
                                        <Td>
                                            <Link href={route('estoque.show', p.id)} className="font-medium hover:underline">
                                                <span className="text-muted-foreground font-mono text-xs">{p.codigo}</span> {p.nome}
                                            </Link>
                                        </Td>
                                        <Td direita className="font-mono font-semibold">
                                            {p.pecas}
                                        </Td>
                                        <Td direita className="font-mono">
                                            {dinheiro(p.total)}
                                        </Td>
                                    </tr>
                                ))}
                            </tbody>
                        </Tabela>
                    )}
                </Secao>

                <div className="grid gap-8 xl:grid-cols-2">
                    <Secao
                        titulo="Estoque baixo agora"
                        ajuda={`${estoque.zeradas} tamanhos zerados e ${estoque.baixas} abaixo do mínimo, em ${estoque.produtosBaixos} produtos.`}
                    >
                        {estoque.lista.length === 0 ? (
                            <Vazio mensagem="Nada abaixo do mínimo." />
                        ) : (
                            <Tabela minimo={420}>
                                <thead>
                                    <tr>
                                        <Th>Produto</Th>
                                        <Th direita>Tem</Th>
                                        <Th direita>Mínimo</Th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {estoque.lista.map((v, i) => (
                                        <tr key={i}>
                                            <Td>
                                                <Link href={route('estoque.show', v.produtoId)} className="font-medium hover:underline">
                                                    {v.produto}
                                                </Link>{' '}
                                                <span className="text-muted-foreground text-xs">{v.variacao}</span>
                                            </Td>
                                            <Td
                                                direita
                                                className={`font-mono font-semibold ${v.quantidade === 0 ? 'text-[#8a2a1b]' : 'text-[#7a4b06]'}`}
                                            >
                                                {v.quantidade}
                                            </Td>
                                            <Td direita className="text-muted-foreground font-mono">
                                                {v.minimo}
                                            </Td>
                                        </tr>
                                    ))}
                                </tbody>
                            </Tabela>
                        )}
                        <Link href={route('estoque.index', { filtro: 'baixo' })} className="text-dourado-texto text-sm font-semibold">
                            Ver tudo no estoque →
                        </Link>
                    </Secao>

                    <div className="flex flex-col gap-8">
                        <Secao titulo="Entradas por fornecedor" ajuda="Mercadoria que entrou no período (nota e manual).">
                            {entradas.length === 0 ? (
                                <Vazio mensagem="Nenhuma entrada no período." />
                            ) : (
                                <Tabela minimo={420}>
                                    <thead>
                                        <tr>
                                            <Th>Fornecedor</Th>
                                            <Th direita>Entradas</Th>
                                            <Th direita>Peças</Th>
                                            <Th direita>Custo</Th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {entradas.map((e) => (
                                            <tr key={e.fornecedor}>
                                                <Td>{e.fornecedor}</Td>
                                                <Td direita className="font-mono">
                                                    {e.entradas}
                                                </Td>
                                                <Td direita className="font-mono">
                                                    {e.pecas}
                                                </Td>
                                                <Td direita className="font-mono">
                                                    {dinheiro(e.custo)}
                                                </Td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </Tabela>
                            )}
                        </Secao>

                        <Secao titulo="Por canal">
                            <Tabela minimo={360}>
                                <tbody>
                                    {(porCanal.length ? porCanal : [{ canal: 'Loja física', vendas: 0, total: 0 }]).map((c) => (
                                        <tr key={c.canal}>
                                            <Td>{c.canal}</Td>
                                            <Td direita className="font-mono">
                                                {c.vendas} vendas
                                            </Td>
                                            <Td direita className="font-mono">
                                                {dinheiro(c.total)}
                                            </Td>
                                        </tr>
                                    ))}
                                    {!porCanal.some((c) => c.canal === 'Site') && (
                                        <tr>
                                            <Td className="text-muted-foreground">Site</Td>
                                            <Td direita className="text-muted-foreground">
                                                chega na fase 2
                                            </Td>
                                            <Td />
                                        </tr>
                                    )}
                                </tbody>
                            </Tabela>
                        </Secao>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
