import { CodigoDeBarras } from '@/components/codigo-de-barras';
import { Cabecalho, Vazio } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { dinheiro } from '@/lib/formato';
import { Head, Link } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useState } from 'react';
import { createPortal } from 'react-dom';

interface Item {
    variacaoId: number;
    produto: string;
    codigoProduto: string;
    variacao: string;
    preco: number;
    codigoBarras: string;
}

type Formato = 'termica' | 'a4';

const formatos: Record<Formato, { rotulo: string; ajuda: string }> = {
    termica: { rotulo: 'Impressora de etiquetas (50 × 30 mm)', ajuda: 'Uma etiqueta por página, para impressora térmica.' },
    a4: { rotulo: 'Folha A4 (3 colunas, 63,5 × 33,9 mm)', ajuda: 'Para folhas adesivas no padrão Pimaco A4 (24 por folha).' },
};

function Etiqueta({ item, loja }: { item: Item; loja: string }) {
    return (
        <div className="etiqueta flex flex-col justify-between overflow-hidden bg-white px-[2mm] py-[1.5mm] text-black">
            <div className="flex items-baseline justify-between gap-2 text-[7pt] leading-tight">
                <span className="truncate">{loja}</span>
                <span className="font-mono">{item.codigoProduto}</span>
            </div>
            <div className="truncate text-[8pt] leading-tight font-semibold">{item.produto}</div>
            <div className="flex items-baseline justify-between gap-2 leading-tight">
                <span className="truncate text-[8pt]">{item.variacao}</span>
                <span className="text-[11pt] font-bold">{dinheiro(item.preco)}</span>
            </div>
            <div className="flex justify-center">
                <CodigoDeBarras valor={item.codigoBarras} altura={26} largura={1.15} />
            </div>
        </div>
    );
}

export default function Etiquetas({ itens, loja }: { itens: Item[]; loja: string }) {
    const [formato, setFormato] = useState<Formato>('termica');
    const [quantidades, setQuantidades] = useState<Record<number, number>>(() => Object.fromEntries(itens.map((i) => [i.variacaoId, 1])));

    const paraImprimir = itens.flatMap((i) => Array.from({ length: Math.max(0, quantidades[i.variacaoId] ?? 0) }, () => i));

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Produtos', href: '/produtos' },
                { title: 'Etiquetas', href: '#' },
            ]}
        >
            <Head title="Etiquetas" />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo="Etiquetas"
                    subtitulo="Informe quantas etiquetas imprimir de cada variação."
                    voltar={{ href: route('produtos.index'), rotulo: 'Produtos' }}
                >
                    <Button className="h-11" onClick={() => window.print()} disabled={paraImprimir.length === 0}>
                        <Printer /> Imprimir {paraImprimir.length} {paraImprimir.length === 1 ? 'etiqueta' : 'etiquetas'}
                    </Button>
                </Cabecalho>

                {itens.length === 0 ? (
                    <Vazio mensagem="Nenhuma variação selecionada.">
                        <Button asChild variant="outline">
                            <Link href={route('produtos.index')}>Escolher produtos</Link>
                        </Button>
                    </Vazio>
                ) : (
                    <div className="flex flex-wrap gap-6">
                        <section className="bg-card flex min-w-0 flex-[2_1_420px] flex-col gap-4 rounded-xl border p-5">
                            <fieldset className="grid gap-2">
                                <legend className="mb-2 text-sm font-semibold">Formato</legend>
                                {(Object.keys(formatos) as Formato[]).map((f) => (
                                    <label key={f} className="flex items-start gap-3 text-sm">
                                        <input
                                            type="radio"
                                            name="formato"
                                            checked={formato === f}
                                            onChange={() => setFormato(f)}
                                            className="mt-1 accent-[#1c1b19]"
                                        />
                                        <span>
                                            <b>{formatos[f].rotulo}</b>
                                            <span className="text-muted-foreground block text-xs">{formatos[f].ajuda}</span>
                                        </span>
                                    </label>
                                ))}
                            </fieldset>

                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="text-muted-foreground border-b text-left text-xs">
                                        <th className="py-2 font-semibold">Peça</th>
                                        <th className="py-2 font-semibold">Código</th>
                                        <th className="py-2 text-right font-semibold">Quantidade</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {itens.map((i) => (
                                        <tr key={i.variacaoId} className="border-b last:border-0">
                                            <td className="py-2">
                                                <span className="font-semibold">{i.produto}</span>
                                                <span className="text-muted-foreground block text-xs">{i.variacao}</span>
                                            </td>
                                            <td className="text-muted-foreground py-2 font-mono text-xs">{i.codigoBarras}</td>
                                            <td className="py-2 text-right">
                                                <Input
                                                    type="number"
                                                    min={0}
                                                    max={500}
                                                    aria-label={`Quantidade de etiquetas de ${i.produto} ${i.variacao}`}
                                                    className="ml-auto h-9 w-20 bg-white text-right"
                                                    value={quantidades[i.variacaoId] ?? 0}
                                                    onChange={(e) =>
                                                        setQuantidades({
                                                            ...quantidades,
                                                            [i.variacaoId]: Math.min(500, Math.max(0, Number(e.target.value) || 0)),
                                                        })
                                                    }
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </section>

                        <section className="flex flex-[1_1_260px] flex-col items-start gap-2">
                            <span className="text-sm font-semibold">Prévia</span>
                            <div className="etiquetas-termica rounded-md border shadow-sm">
                                <Etiqueta item={itens[0]} loja={loja} />
                            </div>
                        </section>
                    </div>
                )}
            </div>

            {/* Só aparece na impressão: fica direto no <body> para o resto da tela sumir. */}
            {createPortal(
                <div className={`area-impressao etiquetas-${formato}`} aria-hidden="true">
                    {paraImprimir.map((item, n) => (
                        <Etiqueta key={`${item.variacaoId}-${n}`} item={item} loja={loja} />
                    ))}
                </div>,
                document.body,
            )}
        </AppLayout>
    );
}
