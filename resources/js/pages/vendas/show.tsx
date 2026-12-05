import { AvisoSucesso, Cabecalho, Tabela, Td, Th } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { dinheiro } from '@/lib/formato';
import { type VendaDetalhe } from '@/lib/venda';
import { type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, FileCheck2, LoaderCircle, Printer, RefreshCcw, ShoppingBag, XCircle } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

function Cancelar({ venda }: { venda: VendaDetalhe }) {
    const [aberto, setAberto] = useState(false);
    const { data, setData, post, processing, errors } = useForm({ motivo: '' });

    const enviar: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('vendas.cancelar', venda.id), { preserveScroll: true, onSuccess: () => setAberto(false) });
    };

    if (!aberto)
        return (
            <Button variant="outline" onClick={() => setAberto(true)}>
                Cancelar venda
            </Button>
        );

    return (
        <form onSubmit={enviar} className="bg-card flex w-full max-w-xl flex-col gap-3 rounded-xl border p-4">
            <p className="text-sm">
                As {venda.itens.reduce((s, i) => s + i.quantidade, 0)} peças voltam para o estoque. Devolva ao cliente {dinheiro(venda.total)} pela
                mesma forma de pagamento.
            </p>
            <Input
                placeholder="Motivo (ex.: cliente desistiu, troca)"
                value={data.motivo}
                onChange={(e) => setData('motivo', e.target.value)}
                autoFocus
                required
            />
            {errors.motivo && <p className="text-destructive text-sm">{errors.motivo}</p>}
            <div className="flex gap-2">
                <Button type="submit" variant="destructive" disabled={processing}>
                    {processing && <LoaderCircle className="animate-spin" />} Confirmar cancelamento
                </Button>
                <Button type="button" variant="ghost" onClick={() => setAberto(false)}>
                    Voltar
                </Button>
            </div>
        </form>
    );
}

const estiloNfce: Record<string, string> = {
    autorizada: 'bg-[#e3efe5] text-[#22552f]',
    contingencia: 'bg-[#fbefd9] text-[#7a4b06]',
    rejeitada: 'bg-[#f6e1dc] text-[#8a2a1b]',
    cancelada: 'bg-muted text-muted-foreground',
    processando: 'bg-muted text-muted-foreground',
};

/** Situação da NFC-e da venda, com o que dá para fazer em cada caso. */
function CartaoNfce({ venda, admin }: { venda: VendaDetalhe; admin: boolean }) {
    const nfce = venda.nfce;
    const [enviando, setEnviando] = useState(false);
    const visita = { preserveScroll: true, onStart: () => setEnviando(true), onFinish: () => setEnviando(false) };
    if (!nfce) return null;

    return (
        <section className={`flex flex-wrap items-center justify-between gap-3 rounded-xl px-5 py-4 text-sm ${estiloNfce[nfce.situacao]}`}>
            <div className="min-w-0">
                <p className="flex items-center gap-2 font-semibold">
                    <FileCheck2 className="size-4" /> NFC-e nº {nfce.numero} · {nfce.rotulo}
                </p>
                {nfce.protocolo && (
                    <p className="text-xs opacity-80">
                        Protocolo {nfce.protocolo} · {nfce.autorizadaEm}
                    </p>
                )}
                {nfce.mensagem && <p className="mt-1">{nfce.mensagem}</p>}
            </div>
            {admin && nfce.situacao === 'rejeitada' && !venda.cancelada && (
                <Button
                    size="sm"
                    variant="outline"
                    className="bg-white"
                    disabled={enviando}
                    onClick={() => router.post(route('nfce.emitir', venda.id), {}, visita)}
                >
                    {enviando && <LoaderCircle className="animate-spin" />} Emitir de novo
                </Button>
            )}
            {admin && nfce.situacao === 'contingencia' && (
                <Button
                    size="sm"
                    variant="outline"
                    className="bg-white"
                    disabled={enviando}
                    onClick={() => router.post(route('nfce.transmitir', nfce.id), {}, visita)}
                >
                    {enviando && <LoaderCircle className="animate-spin" />} Transmitir agora
                </Button>
            )}
        </section>
    );
}

export default function VendaShow({ venda, concluida }: { venda: VendaDetalhe; concluida: boolean }) {
    const { auth, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const imprimir = () => window.open(route('vendas.comprovante', { venda: venda.id, imprimir: 1 }), '_blank', 'width=420,height=700');

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Vendas', href: '/vendas' },
                { title: `nº ${venda.numero}`, href: '#' },
            ]}
        >
            <Head title={`Venda ${venda.numero}`} />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                {concluida && !venda.cancelada && (
                    <section className="flex flex-col items-center gap-3 rounded-xl bg-[#e3efe5] px-6 py-8 text-center text-[#22552f]">
                        <CheckCircle2 className="size-10" />
                        <h1 className="font-serif text-4xl font-semibold">Venda concluída</h1>
                        {venda.troco > 0 ? (
                            <p className="text-lg">
                                Troco: <b className="font-serif text-4xl">{dinheiro(venda.troco)}</b>
                            </p>
                        ) : (
                            <p className="text-lg">{dinheiro(venda.total)} recebidos</p>
                        )}
                        <div className="mt-2 flex flex-wrap justify-center gap-3">
                            <Button size="lg" variant="outline" className="bg-white" onClick={imprimir}>
                                <Printer /> Imprimir comprovante
                            </Button>
                            <Button size="lg" asChild>
                                <Link href={route('vendas.create')}>
                                    <ShoppingBag /> Nova venda
                                </Link>
                            </Button>
                        </div>
                    </section>
                )}

                <Cabecalho
                    titulo={`Venda nº ${venda.numero}`}
                    subtitulo={`${venda.quando} · vendedor ${venda.vendedor}${venda.operador !== venda.vendedor ? ` · registrada por ${venda.operador}` : ''}`}
                    voltar={{ href: route('vendas.index'), rotulo: 'Vendas' }}
                >
                    {!concluida && (
                        <Button variant="outline" onClick={imprimir}>
                            <Printer /> Comprovante
                        </Button>
                    )}
                </Cabecalho>

                <AvisoSucesso />
                {errors.venda && <p className="rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm font-medium text-[#8a2a1b]">{errors.venda}</p>}

                {errors.nfce && <p className="rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm font-medium text-[#8a2a1b]">{errors.nfce}</p>}
                <CartaoNfce venda={venda} admin={auth.user.eAdministrador} />

                {venda.cancelada && (
                    <p className="flex items-center gap-2 rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm font-medium text-[#8a2a1b]">
                        <XCircle className="size-4" /> Cancelada em {venda.canceladaEm} por {venda.canceladaPor}: {venda.motivoCancelamento}
                    </p>
                )}

                <div className="grid items-start gap-6 lg:grid-cols-[1fr_320px]">
                    <Tabela minimo={560}>
                        <thead>
                            <tr>
                                <Th>Peça</Th>
                                <Th direita>Qtd.</Th>
                                <Th direita>Preço</Th>
                                <Th direita>Total</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {venda.itens.map((i) => (
                                <tr key={i.id}>
                                    <Td>
                                        <Link href={route('estoque.show', i.produtoId)} className="font-medium hover:underline">
                                            {i.produto}
                                        </Link>
                                        <span className="text-muted-foreground block text-xs">
                                            <span className="font-mono">{i.codigo}</span> · {i.variacao}
                                        </span>
                                    </Td>
                                    <Td direita className="font-mono">
                                        {i.quantidade}
                                    </Td>
                                    <Td direita className="font-mono">
                                        {dinheiro(i.preco)}
                                    </Td>
                                    <Td direita className="font-mono font-semibold">
                                        {dinheiro(i.total)}
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Tabela>

                    <aside className="bg-card flex flex-col gap-3 rounded-xl border p-5 text-sm">
                        {venda.cliente && (
                            <p>
                                <span className="text-muted-foreground text-xs">Cliente</span>
                                <br />
                                <b>{venda.cliente.nome}</b> <span className="text-muted-foreground font-mono text-xs">{venda.cliente.cpf}</span>
                            </p>
                        )}
                        <div className="flex justify-between">
                            <span>Subtotal</span> <span className="font-mono">{dinheiro(venda.subtotal)}</span>
                        </div>
                        {venda.desconto > 0 && (
                            <div className="flex justify-between">
                                <span>Desconto</span> <span className="font-mono">− {dinheiro(venda.desconto)}</span>
                            </div>
                        )}
                        <div className="flex items-baseline justify-between border-t pt-2">
                            <b>Total</b> <b className="font-serif text-3xl">{dinheiro(venda.total)}</b>
                        </div>
                        <div className="flex flex-col gap-1 border-t pt-2">
                            {venda.pagamentos.map((p, i) => (
                                <div key={i} className="flex justify-between">
                                    <span>
                                        {p.forma}
                                        {p.parcelas > 1 && ` ${p.parcelas}x`}
                                    </span>
                                    <span className="font-mono">{dinheiro(p.valor)}</span>
                                </div>
                            ))}
                            {venda.troco > 0 && (
                                <div className="text-muted-foreground flex justify-between">
                                    <span>Troco</span> <span className="font-mono">{dinheiro(venda.troco)}</span>
                                </div>
                            )}
                        </div>
                    </aside>
                </div>

                {venda.trocas && venda.trocas.length > 0 && (
                    <section className="bg-card flex flex-col gap-2 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">Trocas e devoluções</h2>
                        {venda.trocas.map((t) => (
                            <Link key={t.id} href={route('trocas.show', t.id)} className="flex justify-between gap-3 hover:underline">
                                <span>
                                    Troca nº {t.numero} · {t.quando} · {t.destino}
                                </span>
                                <span className="font-mono">{dinheiro(t.valor)}</span>
                            </Link>
                        ))}
                    </section>
                )}

                {!venda.cancelada && venda.canal !== 'site' && (
                    <div className="flex flex-wrap items-start gap-3">
                        <Button variant="outline" asChild>
                            <Link href={route('trocas.create', venda.id)}>
                                <RefreshCcw /> Troca / devolução
                            </Link>
                        </Button>
                        {auth.user.eAdministrador && !venda.trocas?.length && <Cancelar venda={venda} />}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
