import { AvisoSucesso, Cabecalho, Tabela, Td, Th } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { dinheiro } from '@/lib/formato';
import { corPedido } from '@/lib/pedido';
import { type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, LoaderCircle, MessageCircle, PackageCheck, Printer, Store, Tag, Truck, XCircle } from 'lucide-react';
import { type ReactNode, useState } from 'react';

interface Pedido {
    id: number;
    numero: string;
    quando: string;
    situacao: string;
    rotulo: string;
    nome: string;
    cpf: string;
    email: string;
    telefone: string | null;
    clienteId: number | null;
    entrega: 'envio' | 'retirada';
    endereco: { linha1: string; linha2: string } | null;
    freteNome: string;
    fretePrazo: number | null;
    subtotal: number;
    frete: number;
    total: number;
    forma: string;
    mpId: string | null;
    estornado: boolean;
    vendaId: number | null;
    etiquetaUrl: string | null;
    temEtiqueta: boolean;
    rastreio: string | null;
    linkRastreio: string | null;
    motivoCancelamento: string | null;
    whatsapp: string | null;
    itens: { id: number; descricao: string; codigo: string | null; quantidade: number; preco: number; total: number }[];
    eventos: { id: number; rotulo: string; detalhe: string | null; quem: string | null; quando: string }[];
}

function Acao({
    pedido,
    acao,
    children,
    variante = 'default',
}: {
    pedido: number;
    acao: string;
    children: ReactNode;
    variante?: 'default' | 'outline';
}) {
    const [enviando, setEnviando] = useState(false);
    return (
        <Button
            variant={variante}
            disabled={enviando}
            onClick={() =>
                router.post(
                    route('pedidos.acao', [pedido, acao]),
                    {},
                    {
                        preserveScroll: true,
                        onStart: () => setEnviando(true),
                        onFinish: () => setEnviando(false),
                    },
                )
            }
        >
            {enviando && <LoaderCircle className="animate-spin" />}
            {children}
        </Button>
    );
}

function Envio({ pedido }: { pedido: Pedido }) {
    const { data, setData, post, processing } = useForm({ rastreio: pedido.rastreio ?? '' });
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                post(route('pedidos.acao', [pedido.id, 'enviar']), { preserveScroll: true });
            }}
            className="flex flex-wrap items-end gap-2"
        >
            <label className="text-sm">
                Código de rastreio {pedido.temEtiqueta && <span className="text-muted-foreground">(em branco: busca no Melhor Envio)</span>}
                <Input
                    className="mt-1 h-10 w-56 bg-white font-mono uppercase"
                    value={data.rastreio}
                    onChange={(e) => setData('rastreio', e.target.value)}
                />
            </label>
            <Button disabled={processing}>{processing ? <LoaderCircle className="animate-spin" /> : <Truck />} Marcar como enviado</Button>
        </form>
    );
}

function Cancelar({ pedido }: { pedido: Pedido }) {
    const [aberto, setAberto] = useState(false);
    const { data, setData, post, processing, errors } = useForm({ motivo: '' });
    const pago = !['aguardando_pagamento'].includes(pedido.situacao);

    if (!aberto) {
        return (
            <Button variant="ghost" className="text-[#8a2a1b]" onClick={() => setAberto(true)}>
                <XCircle /> {['enviado', 'entregue'].includes(pedido.situacao) ? 'Registrar devolução' : 'Cancelar pedido'}
            </Button>
        );
    }

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                post(route('pedidos.acao', [pedido.id, 'cancelar']), { preserveScroll: true });
            }}
            className="flex w-full flex-col gap-3 rounded-lg border border-[#e7c4bb] bg-[#fbf1ee] p-4 text-sm"
        >
            <p>
                As peças voltam ao estoque
                {pago && pedido.mpId ? (
                    <>
                        {' '}
                        e o valor de <b>{dinheiro(pedido.total)}</b> é devolvido ao cliente pelo Mercado Pago
                    </>
                ) : (
                    ''
                )}
                . O cliente recebe um e-mail. Não dá para desfazer.
            </p>
            <Input
                autoFocus
                placeholder="Motivo (o cliente vê)"
                className="h-10 bg-white"
                value={data.motivo}
                onChange={(e) => setData('motivo', e.target.value)}
            />
            {errors.motivo && <p className="text-destructive">{errors.motivo}</p>}
            <div className="flex gap-2">
                <Button variant="destructive" disabled={processing}>
                    {processing && <LoaderCircle className="animate-spin" />} Confirmar
                </Button>
                <Button type="button" variant="ghost" onClick={() => setAberto(false)}>
                    Voltar
                </Button>
            </div>
        </form>
    );
}

export default function PedidoShow({ pedido }: { pedido: Pedido }) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const ativo = !['cancelado', 'expirado'].includes(pedido.situacao);
    const paraPreparar = ['pago', 'em_separacao'].includes(pedido.situacao);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Pedidos do site', href: '/pedidos' },
                { title: pedido.numero, href: '#' },
            ]}
        >
            <Head title={`Pedido ${pedido.numero}`} />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo={`Pedido ${pedido.numero}`}
                    subtitulo={pedido.quando}
                    voltar={{ href: route('pedidos.index'), rotulo: 'Pedidos do site' }}
                >
                    <span className={`self-center rounded-full px-3 py-1.5 text-sm font-semibold ${corPedido[pedido.situacao]}`}>
                        {pedido.rotulo}
                    </span>
                </Cabecalho>
                <AvisoSucesso />
                {errors.pedido && <p className="rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm font-medium text-[#8a2a1b]">{errors.pedido}</p>}

                {/* O que fazer agora */}
                {ativo && (
                    <section className="bg-card flex flex-col gap-4 rounded-xl border p-5">
                        <h2 className="text-base font-semibold">Próximo passo</h2>
                        <div className="flex flex-wrap items-end gap-3">
                            {pedido.situacao === 'aguardando_pagamento' && (
                                <p className="text-muted-foreground text-sm">
                                    Esperando o cliente pagar. Se não pagar no prazo, o pedido cai sozinho.
                                </p>
                            )}
                            {pedido.situacao === 'pago' && (
                                <Acao pedido={pedido.id} acao="separar">
                                    <PackageCheck /> Começar a separar
                                </Acao>
                            )}
                            {paraPreparar && pedido.entrega === 'retirada' && (
                                <Acao pedido={pedido.id} acao="retirada" variante={pedido.situacao === 'pago' ? 'outline' : 'default'}>
                                    <Store /> Avisar que está pronto para retirar
                                </Acao>
                            )}
                            {paraPreparar && pedido.entrega === 'envio' && !pedido.temEtiqueta && (
                                <Acao pedido={pedido.id} acao="etiqueta" variante="outline">
                                    <Tag /> Gerar etiqueta no Melhor Envio
                                </Acao>
                            )}
                            {pedido.etiquetaUrl && paraPreparar && (
                                <Button asChild variant="outline">
                                    <a href={pedido.etiquetaUrl} target="_blank" rel="noopener">
                                        <Printer /> Imprimir etiqueta
                                    </a>
                                </Button>
                            )}
                            {paraPreparar && pedido.entrega === 'envio' && <Envio pedido={pedido} />}
                            {['enviado', 'pronto_retirada'].includes(pedido.situacao) && (
                                <Acao pedido={pedido.id} acao="entregue">
                                    <CheckCircle2 /> {pedido.entrega === 'retirada' ? 'Cliente retirou' : 'Marcar como entregue'}
                                </Acao>
                            )}
                            {pedido.linkRastreio && (
                                <Button asChild variant="outline">
                                    <a href={pedido.linkRastreio} target="_blank" rel="noopener">
                                        <Truck /> Rastrear {pedido.rastreio}
                                    </a>
                                </Button>
                            )}
                        </div>
                        <div className="border-t pt-3">
                            <Cancelar pedido={pedido} />
                        </div>
                    </section>
                )}
                {!ativo && (
                    <p className="rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm text-[#8a2a1b]">
                        {pedido.rotulo}: {pedido.motivoCancelamento}
                        {pedido.estornado && ' · valor devolvido ao cliente'}
                    </p>
                )}

                <div className="grid gap-6 lg:grid-cols-[1fr_22rem]">
                    <div className="flex flex-col gap-6">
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
                                {pedido.itens.map((i) => (
                                    <tr key={i.id}>
                                        <Td>
                                            {i.descricao}
                                            {i.codigo && <span className="text-muted-foreground block font-mono text-xs">{i.codigo}</span>}
                                        </Td>
                                        <Td direita>{i.quantidade}</Td>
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

                        <section className="bg-card rounded-xl border p-5">
                            <h2 className="mb-3 text-base font-semibold">Histórico</h2>
                            <ol className="flex flex-col gap-2 text-sm">
                                {pedido.eventos.map((e) => (
                                    <li key={e.id} className="flex flex-wrap justify-between gap-2">
                                        <span>
                                            <b>{e.rotulo}</b>
                                            {e.detalhe && <span className="text-muted-foreground"> · {e.detalhe}</span>}
                                        </span>
                                        <span className="text-muted-foreground text-xs">
                                            {e.quem ? `${e.quem} · ` : ''}
                                            {e.quando}
                                        </span>
                                    </li>
                                ))}
                            </ol>
                        </section>
                    </div>

                    <aside className="flex flex-col gap-4">
                        <section className="bg-card flex flex-col gap-1 rounded-xl border p-5 text-sm">
                            <h2 className="mb-1 text-base font-semibold">Cliente</h2>
                            {pedido.clienteId ? (
                                <Link href={route('clientes.edit', pedido.clienteId)} className="font-semibold underline">
                                    {pedido.nome}
                                </Link>
                            ) : (
                                <b>{pedido.nome}</b>
                            )}
                            <span className="text-muted-foreground font-mono text-xs">{pedido.cpf}</span>
                            <span>{pedido.email}</span>
                            {pedido.whatsapp && (
                                <a
                                    href={`https://wa.me/${pedido.whatsapp}`}
                                    target="_blank"
                                    rel="noopener"
                                    className="text-dourado-texto mt-1 flex items-center gap-1 font-semibold"
                                >
                                    <MessageCircle className="size-4" /> WhatsApp
                                </a>
                            )}
                        </section>
                        <section className="bg-card flex flex-col gap-1 rounded-xl border p-5 text-sm">
                            <h2 className="mb-1 text-base font-semibold">Entrega</h2>
                            <b>{pedido.freteNome}</b>
                            {pedido.endereco ? (
                                <>
                                    <span>{pedido.endereco.linha1}</span>
                                    <span>{pedido.endereco.linha2}</span>
                                    {pedido.fretePrazo && (
                                        <span className="text-muted-foreground">Prazo prometido: {pedido.fretePrazo} dias úteis</span>
                                    )}
                                </>
                            ) : (
                                <span className="text-muted-foreground">O cliente busca na loja.</span>
                            )}
                        </section>
                        <section className="bg-card flex flex-col gap-1.5 rounded-xl border p-5 text-sm">
                            <h2 className="mb-1 text-base font-semibold">Pagamento</h2>
                            <div className="flex justify-between">
                                <span>Peças</span>
                                <span className="font-mono">{dinheiro(pedido.subtotal)}</span>
                            </div>
                            <div className="flex justify-between">
                                <span>Frete</span>
                                <span className="font-mono">{pedido.frete === 0 ? 'Grátis' : dinheiro(pedido.frete)}</span>
                            </div>
                            <div className="flex justify-between border-t pt-1.5 text-base font-semibold">
                                <span>Total</span>
                                <span className="font-mono">{dinheiro(pedido.total)}</span>
                            </div>
                            <span className="text-muted-foreground">
                                {pedido.forma}
                                {pedido.mpId && ` · Mercado Pago ${pedido.mpId}`}
                            </span>
                            {pedido.vendaId && (
                                <Link href={route('vendas.show', pedido.vendaId)} className="text-dourado-texto font-semibold">
                                    Ver a venda →
                                </Link>
                            )}
                        </section>
                    </aside>
                </div>
            </div>
        </AppLayout>
    );
}
