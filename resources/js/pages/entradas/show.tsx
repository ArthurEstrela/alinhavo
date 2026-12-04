import { AvisoSucesso, Cabecalho, Tabela, Td, Th } from '@/components/pagina';
import AppLayout from '@/layouts/app-layout';
import { dinheiro } from '@/lib/formato';
import { Head, Link } from '@inertiajs/react';

interface Entrada {
    id: number;
    quando: string;
    origem: string;
    notaId: number | null;
    fornecedor: string | null;
    usuario: string;
    observacao: string | null;
    itens: { id: number; produtoId: number; codigo: string; produto: string; variacao: string; quantidade: number; custo: number | null }[];
}

export default function EntradaShow({ entrada }: { entrada: Entrada }) {
    const pecas = entrada.itens.reduce((s, i) => s + i.quantidade, 0);
    const custo = entrada.itens.reduce((s, i) => s + (i.custo ?? 0) * i.quantidade, 0);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Entradas', href: '/entradas' },
                { title: entrada.quando, href: '#' },
            ]}
        >
            <Head title={`Entrada de ${entrada.quando}`} />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo={`Entrada de ${entrada.quando}`}
                    subtitulo={`${entrada.origem}${entrada.fornecedor ? ` · ${entrada.fornecedor}` : ''} · registrada por ${entrada.usuario}`}
                    voltar={{ href: route('entradas.index'), rotulo: 'Entradas' }}
                />
                <AvisoSucesso />

                {entrada.observacao && <p className="bg-card max-w-3xl rounded-lg border px-4 py-3 text-sm">{entrada.observacao}</p>}

                <div className="flex flex-wrap gap-3">
                    <div className="bg-card rounded-xl border px-5 py-3">
                        <p className="text-muted-foreground text-xs">Peças</p>
                        <p className="font-serif text-3xl font-semibold">{pecas}</p>
                    </div>
                    {custo > 0 && (
                        <div className="bg-card rounded-xl border px-5 py-3">
                            <p className="text-muted-foreground text-xs">Custo total</p>
                            <p className="font-serif text-3xl font-semibold">{dinheiro(custo)}</p>
                        </div>
                    )}
                </div>

                <Tabela minimo={640}>
                    <thead>
                        <tr>
                            <Th>Produto</Th>
                            <Th>Variação</Th>
                            <Th direita>Qtd.</Th>
                            <Th direita>Custo</Th>
                        </tr>
                    </thead>
                    <tbody>
                        {entrada.itens.map((i) => (
                            <tr key={i.id}>
                                <Td>
                                    <Link href={route('estoque.show', i.produtoId)} className="font-medium hover:underline">
                                        <span className="text-muted-foreground font-mono">{i.codigo}</span> {i.produto}
                                    </Link>
                                </Td>
                                <Td>{i.variacao}</Td>
                                <Td direita className="font-mono">
                                    {i.quantidade}
                                </Td>
                                <Td direita className="font-mono">
                                    {i.custo !== null ? dinheiro(i.custo) : '—'}
                                </Td>
                            </tr>
                        ))}
                    </tbody>
                </Tabela>
            </div>
        </AppLayout>
    );
}
