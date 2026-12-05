import { AvisoSucesso, Cabecalho, Paginacao, type Paginado, Tabela, Td, Th, Vazio } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { dinheiro } from '@/lib/formato';
import { type NfceTela } from '@/lib/venda';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Settings2 } from 'lucide-react';

type Linha = NfceTela & { vendaId: number; vendaNumero: string; total: number };

const abas = [
    { valor: null, rotulo: 'Todas' },
    { valor: 'autorizada', rotulo: 'Autorizadas' },
    { valor: 'contingencia', rotulo: 'Em contingência' },
    { valor: 'rejeitada', rotulo: 'Rejeitadas' },
    { valor: 'cancelada', rotulo: 'Canceladas' },
];

const cor: Record<string, string> = {
    autorizada: 'bg-[#e3efe5] text-[#22552f]',
    contingencia: 'bg-[#fbefd9] text-[#7a4b06]',
    rejeitada: 'bg-[#f6e1dc] text-[#8a2a1b]',
    cancelada: 'bg-muted text-muted-foreground',
    processando: 'bg-muted text-muted-foreground',
};

export default function NfceIndex({
    notas,
    filtros,
    contagem,
    ativa,
}: {
    notas: Paginado<Linha>;
    filtros: { situacao: string | null };
    contagem: Record<string, number>;
    ativa: boolean;
}) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;

    return (
        <AppLayout breadcrumbs={[{ title: 'NFC-e', href: '/nfce' }]}>
            <Head title="NFC-e" />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho titulo="NFC-e" subtitulo="Notas fiscais de consumidor emitidas no caixa.">
                    <Button asChild variant="outline">
                        <Link href={route('fiscal.edit')}>
                            <Settings2 /> Configuração fiscal
                        </Link>
                    </Button>
                </Cabecalho>
                <AvisoSucesso />
                {errors.nfce && <p className="rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm font-medium text-[#8a2a1b]">{errors.nfce}</p>}
                {!ativa && (
                    <p className="bg-dourado-claro text-dourado-texto rounded-lg px-4 py-3 text-sm">
                        A NFC-e está desligada: o caixa emite só o comprovante sem valor fiscal. Ligue em{' '}
                        <Link href={route('fiscal.edit')} className="font-semibold underline">
                            Configuração fiscal
                        </Link>
                        .
                    </p>
                )}
                {(contagem.contingencia ?? 0) > 0 && (
                    <p className="rounded-lg bg-[#fbefd9] px-4 py-3 text-sm text-[#7a4b06]">
                        <b>{contagem.contingencia}</b> em contingência: o sistema transmite sozinho a cada 5 minutos. A lei dá 24 horas para isso.
                    </p>
                )}
                {(contagem.rejeitada ?? 0) > 0 && (
                    <p className="rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm text-[#8a2a1b]">
                        <b>{contagem.rejeitada}</b> rejeitadas: abra a venda, corrija o que a mensagem pede e use "Emitir de novo".
                    </p>
                )}

                <div className="flex flex-wrap gap-2">
                    {abas.map((a) => (
                        <button
                            key={a.rotulo}
                            onClick={() =>
                                router.get(route('nfce.index'), { situacao: a.valor ?? undefined }, { preserveState: true, replace: true })
                            }
                            className={`rounded-full border px-4 py-1.5 text-sm font-medium ${filtros.situacao === a.valor ? 'bg-grafite border-grafite text-white' : 'bg-card'}`}
                        >
                            {a.rotulo}
                            {a.valor && (contagem[a.valor] ?? 0) > 0 && <span className="ml-1.5 opacity-70">{contagem[a.valor]}</span>}
                        </button>
                    ))}
                </div>

                {notas.data.length === 0 ? (
                    <Vazio mensagem="Nenhuma NFC-e aqui." />
                ) : (
                    <Tabela minimo={820}>
                        <thead>
                            <tr>
                                <Th>NFC-e</Th>
                                <Th>Emissão</Th>
                                <Th>Venda</Th>
                                <Th>Situação</Th>
                                <Th direita>Valor</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {notas.data.map((n) => (
                                <tr key={n.id}>
                                    <Td>
                                        <span className="font-mono font-semibold">
                                            {n.numero} <span className="text-muted-foreground text-xs">série {n.serie}</span>
                                        </span>
                                        {n.chave && <span className="text-muted-foreground block font-mono text-[11px]">{n.chave}</span>}
                                    </Td>
                                    <Td className="whitespace-nowrap">{n.emitidaEm}</Td>
                                    <Td>
                                        <Link href={route('vendas.show', n.vendaId)} className="text-dourado-texto font-mono font-semibold">
                                            {n.vendaNumero}
                                        </Link>
                                    </Td>
                                    <Td>
                                        <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${cor[n.situacao]}`}>{n.rotulo}</span>
                                        {n.mensagem && n.situacao === 'rejeitada' && (
                                            <span className="mt-1 block max-w-md text-xs text-[#8a2a1b]">{n.mensagem}</span>
                                        )}
                                    </Td>
                                    <Td direita className="font-mono">
                                        {dinheiro(n.total)}
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Tabela>
                )}
                <Paginacao pagina={notas} />
            </div>
        </AppLayout>
    );
}
