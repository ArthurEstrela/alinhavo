import { AvisoSucesso, Cabecalho, CampoBusca, Paginacao, type Paginado, Tabela, Td, Th, Vazio } from '@/components/pagina';
import AppLayout from '@/layouts/app-layout';
import { dinheiro } from '@/lib/formato';
import { corPedido } from '@/lib/pedido';
import { Head, Link, router } from '@inertiajs/react';

interface Linha {
    id: number;
    numero: string;
    quando: string;
    nome: string;
    pecas: number;
    total: number;
    entrega: string;
    situacao: string;
    rotulo: string;
}

const abas: [string | null, string][] = [
    [null, 'Todos'],
    ['pago', 'Para separar'],
    ['em_separacao', 'Em separação'],
    ['pronto_retirada', 'Para retirar'],
    ['enviado', 'Enviados'],
    ['aguardando_pagamento', 'Aguardando pagamento'],
    ['entregue', 'Entregues'],
    ['cancelado', 'Cancelados'],
];

export default function PedidosIndex({
    pedidos,
    filtros,
    contagem,
}: {
    pedidos: Paginado<Linha>;
    filtros: { situacao: string | null; busca: string };
    contagem: Record<string, number>;
}) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Pedidos do site', href: '/pedidos' }]}>
            <Head title="Pedidos do site" />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho titulo="Pedidos do site" subtitulo="Separe, envie e acompanhe o que foi vendido na loja virtual." />
                <AvisoSucesso />

                <CampoBusca
                    valor={filtros.busca}
                    placeholder="Número, nome, CPF ou e-mail"
                    rota={route('pedidos.index')}
                    extras={{ situacao: filtros.situacao ?? undefined }}
                />
                <div className="flex flex-wrap gap-2">
                    {abas.map(([valor, rotulo]) => (
                        <button
                            key={rotulo}
                            onClick={() =>
                                router.get(
                                    route('pedidos.index'),
                                    { situacao: valor ?? undefined, busca: filtros.busca || undefined },
                                    { preserveState: true, replace: true },
                                )
                            }
                            className={`rounded-full border px-4 py-1.5 text-sm font-medium ${filtros.situacao === valor ? 'bg-grafite border-grafite text-white' : 'bg-card'}`}
                        >
                            {rotulo}
                            {valor && (contagem[valor] ?? 0) > 0 && <span className="ml-1.5 opacity-70">{contagem[valor]}</span>}
                        </button>
                    ))}
                </div>

                {pedidos.data.length === 0 ? (
                    <Vazio mensagem="Nenhum pedido aqui." />
                ) : (
                    <Tabela minimo={860}>
                        <thead>
                            <tr>
                                <Th>Pedido</Th>
                                <Th>Cliente</Th>
                                <Th>Entrega</Th>
                                <Th>Situação</Th>
                                <Th direita>Total</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {pedidos.data.map((p) => (
                                <tr key={p.id}>
                                    <Td>
                                        <Link href={route('pedidos.show', p.id)} className="text-dourado-texto font-mono font-semibold">
                                            {p.numero}
                                        </Link>
                                        <span className="text-muted-foreground block text-xs">{p.quando}</span>
                                    </Td>
                                    <Td>
                                        {p.nome}
                                        <span className="text-muted-foreground block text-xs">{p.pecas === 1 ? '1 peça' : `${p.pecas} peças`}</span>
                                    </Td>
                                    <Td>{p.entrega}</Td>
                                    <Td>
                                        <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${corPedido[p.situacao]}`}>{p.rotulo}</span>
                                    </Td>
                                    <Td direita className="font-mono">
                                        {dinheiro(p.total)}
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Tabela>
                )}
                <Paginacao pagina={pedidos} />
            </div>
        </AppLayout>
    );
}
