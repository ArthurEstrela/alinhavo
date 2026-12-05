import { AvisoSucesso, Cabecalho } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type CaixaDetalhe, corDiferenca, rotuloDiferenca } from '@/lib/caixa';
import { dinheiro } from '@/lib/formato';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { Lock, Printer, ShoppingBag } from 'lucide-react';
import { createPortal } from 'react-dom';

function Diferenca({ esperado, contado }: { esperado: number | null; contado: number | null }) {
    if (esperado === null || contado === null) return <span className="text-muted-foreground">—</span>;
    const d = contado - esperado;
    return (
        <span className={`font-semibold ${corDiferenca(d)}`}>
            {rotuloDiferenca(d)} {Math.abs(d) >= 0.005 && dinheiro(Math.abs(d))}
        </span>
    );
}

/** Resumo do fechamento na bobina de 80 mm. */
function Cupom({ caixa }: { caixa: CaixaDetalhe }) {
    const linha = <div className="my-2 border-t border-dashed border-black" />;
    const par = (a: string, b: string) => (
        <p className="flex justify-between gap-2">
            <span>{a}</span>
            <span>{b}</span>
        </p>
    );
    return (
        <div className="font-mono text-[11px] leading-snug text-black">
            <p className="text-center text-sm font-bold">{caixa.loja}</p>
            <p className="text-center font-bold">{caixa.aberto ? 'CAIXA (PARCIAL)' : 'FECHAMENTO DE CAIXA'}</p>
            <p className="text-center">Caixa nº {caixa.numero}</p>
            {linha}
            {par('Abertura', caixa.abertura)}
            <p>por {caixa.abertoPor}</p>
            {caixa.fechamento && par('Fechamento', caixa.fechamento)}
            {caixa.fechadoPor && <p>por {caixa.fechadoPor}</p>}
            {linha}
            {par('Vendas', `${caixa.qtdVendas} · ${dinheiro(caixa.vendido ?? 0)}`)}
            {caixa.formas
                .filter((f) => f.qtd > 0)
                .map((f) => (
                    <div key={f.forma}>{par(`  ${f.rotulo} (${f.qtd})`, dinheiro(f.vendas ?? 0))}</div>
                ))}
            {linha}
            {par('Troco inicial', dinheiro(caixa.troco))}
            {par('Suprimentos', dinheiro(caixa.suprimentos))}
            {par('Sangrias', `-${dinheiro(caixa.sangrias)}`)}
            {caixa.devolucoes > 0 && par('Devoluções', `-${dinheiro(caixa.devolucoes)}`)}
            {linha}
            {caixa.formas
                .filter((f) => f.confere && (f.contado !== null || f.forma === 'dinheiro'))
                .map((f) => (
                    <div key={f.forma} className="mb-1">
                        <p className="font-bold">{f.rotulo}</p>
                        {par('  Esperado', dinheiro(f.esperado ?? 0))}
                        {f.contado !== null && par('  Contado', dinheiro(f.contado))}
                        {f.contado !== null &&
                            f.esperado !== null &&
                            par('  ' + rotuloDiferenca(f.contado - f.esperado), dinheiro(Math.abs(f.contado - f.esperado)))}
                    </div>
                ))}
            {caixa.observacaoFechamento && (
                <>
                    {linha}
                    <p>Obs.: {caixa.observacaoFechamento}</p>
                </>
            )}
            {linha}
            <p className="mt-6 text-center">______________________________</p>
            <p className="text-center">Conferido por</p>
        </div>
    );
}

export default function CaixaShow({ caixa, ultimo = false }: { caixa: CaixaDetalhe; ultimo?: boolean }) {
    const { auth } = usePage<SharedData>().props;
    const dinheiroForma = caixa.formas.find((f) => f.forma === 'dinheiro');

    return (
        <AppLayout
            breadcrumbs={[
                auth.user.eAdministrador ? { title: 'Caixas', href: route('caixas.index') } : { title: 'Caixa', href: route('vendas.create') },
                { title: caixa.numero, href: '#' },
            ]}
        >
            <Head title={`Caixa ${caixa.numero}`} />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo={`Caixa nº ${caixa.numero}`}
                    subtitulo={`Aberto em ${caixa.abertura} por ${caixa.abertoPor}${caixa.fechamento ? ` · fechado em ${caixa.fechamento} por ${caixa.fechadoPor}` : ' · aberto agora'}`}
                >
                    <Button variant="outline" onClick={() => window.print()}>
                        <Printer /> Imprimir
                    </Button>
                    {caixa.aberto && (
                        <Button asChild>
                            <Link href={route('caixas.fechamento', caixa.id)}>
                                <Lock /> Fechar
                            </Link>
                        </Button>
                    )}
                </Cabecalho>
                <AvisoSucesso />

                {!caixa.aberto && caixa.diferenca !== null && (
                    <section
                        className={`flex flex-wrap items-center justify-between gap-4 rounded-xl px-6 py-5 ${Math.abs(caixa.diferenca) < 0.005 ? 'bg-[#e3efe5]' : caixa.diferenca > 0 ? 'bg-[#fbefd9]' : 'bg-[#f6e1dc]'}`}
                    >
                        <div>
                            <p className="text-sm font-semibold">Dinheiro na gaveta</p>
                            <p className={`font-serif text-3xl font-semibold ${corDiferenca(caixa.diferenca)}`}>
                                {rotuloDiferenca(caixa.diferenca)}
                                {Math.abs(caixa.diferenca) >= 0.005 && ` de ${dinheiro(Math.abs(caixa.diferenca))}`}
                            </p>
                        </div>
                        <p className="text-sm">
                            Esperado {dinheiro(dinheiroForma?.esperado ?? 0)} · contado {dinheiro(dinheiroForma?.contado ?? 0)}
                        </p>
                        {ultimo && (
                            <Button size="lg" asChild>
                                <Link href={route('vendas.create')}>
                                    <ShoppingBag /> Ir para o caixa
                                </Link>
                            </Button>
                        )}
                    </section>
                )}

                <section className="grid gap-4 sm:grid-cols-4">
                    {[
                        ['Vendas', `${caixa.qtdVendas}`],
                        ['Vendido', dinheiro(caixa.vendido ?? 0)],
                        ['Troco inicial', dinheiro(caixa.troco)],
                        ['Sangrias', dinheiro(caixa.sangrias)],
                    ].map(([r, v]) => (
                        <div key={r} className="bg-card rounded-xl border p-4">
                            <p className="text-muted-foreground text-sm">{r}</p>
                            <p className="font-serif text-2xl font-semibold">{v}</p>
                        </div>
                    ))}
                </section>

                <section className="bg-card relative overflow-x-auto rounded-xl border">
                    <table className="w-full min-w-[560px] text-sm">
                        <thead className="text-muted-foreground text-left text-xs uppercase">
                            <tr className="border-b">
                                <th className="px-4 py-2 font-medium">Forma</th>
                                <th className="px-4 py-2 text-right font-medium">Vendas</th>
                                <th className="px-4 py-2 text-right font-medium">Esperado</th>
                                <th className="px-4 py-2 text-right font-medium">Contado</th>
                                <th className="px-4 py-2 text-right font-medium">Conferência</th>
                            </tr>
                        </thead>
                        <tbody>
                            {caixa.formas.map((f) => (
                                <tr key={f.forma} className="border-b last:border-0">
                                    <td className="px-4 py-2">
                                        {f.rotulo} <span className="text-muted-foreground">({f.qtd})</span>
                                    </td>
                                    <td className="px-4 py-2 text-right font-mono">{dinheiro(f.vendas ?? 0)}</td>
                                    <td className="px-4 py-2 text-right font-mono">{f.confere ? dinheiro(f.esperado ?? 0) : '—'}</td>
                                    <td className="px-4 py-2 text-right font-mono">{f.contado !== null ? dinheiro(f.contado) : '—'}</td>
                                    <td className="px-4 py-2 text-right">
                                        {f.confere ? (
                                            <Diferenca esperado={f.esperado} contado={f.contado} />
                                        ) : (
                                            <span className="text-muted-foreground">não conta</span>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>

                <section className="bg-card flex flex-col gap-2 rounded-xl border p-4 text-sm">
                    <h2 className="font-semibold">Entradas e saídas da gaveta</h2>
                    {caixa.movimentos.length === 0 ? (
                        <p className="text-muted-foreground">Nenhuma sangria, suprimento ou devolução.</p>
                    ) : (
                        caixa.movimentos.map((m) => (
                            <p key={m.id} className="flex justify-between gap-3">
                                <span>
                                    {m.hora} · <b>{m.rotulo}</b> · {m.motivo} · {m.quem}
                                </span>
                                <span className="font-mono">
                                    {m.tipo === 'suprimento' ? '+' : '−'}
                                    {dinheiro(m.valor)}
                                </span>
                            </p>
                        ))
                    )}
                    {caixa.observacaoAbertura && <p className="text-muted-foreground">Na abertura: {caixa.observacaoAbertura}</p>}
                    {caixa.observacaoFechamento && <p className="text-muted-foreground">No fechamento: {caixa.observacaoFechamento}</p>}
                </section>

                {createPortal(
                    <div className="area-impressao cupom">
                        <Cupom caixa={caixa} />
                    </div>,
                    document.body,
                )}
            </div>
        </AppLayout>
    );
}
