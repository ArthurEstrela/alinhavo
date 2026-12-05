import { AvisoSucesso, Cabecalho, CampoBusca, Paginacao, type Paginado, Tabela, Td, Th, Vazio } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { dinheiro } from '@/lib/formato';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { RefreshCcw, Ticket } from 'lucide-react';
import { useState } from 'react';

interface TrocaLinha {
    id: number;
    numero: string;
    quando: string;
    venda: string;
    vendaId: number;
    cliente: string | null;
    motivo: string;
    destino: string;
    valor: number;
    quem: string;
}

interface Vale {
    id: number;
    codigo: string;
    valor: number;
    saldo: number;
    validade: string;
    situacao: 'ativo' | 'usado' | 'vencido' | 'cancelado';
    cliente: string | null;
}

const rotuloVale: Record<Vale['situacao'], string> = { ativo: 'Ativo', usado: 'Sem saldo', vencido: 'Vencido', cancelado: 'Cancelado' };

export default function TrocasIndex({
    trocas,
    vale,
    busca,
    valesAtivos,
    saldoAtivo,
}: {
    trocas: Paginado<TrocaLinha>;
    vale: Vale | null;
    busca: string;
    valesAtivos: number;
    saldoAtivo: number;
}) {
    const { auth, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [numero, setNumero] = useState('');

    const cancelar = (v: Vale) => {
        if (confirm(`Cancelar o vale ${v.codigo}? O saldo de ${dinheiro(v.saldo)} deixa de valer.`)) {
            router.post(route('vales.cancelar', v.id), {}, { preserveScroll: true });
        }
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Trocas', href: route('trocas.index') }]}>
            <Head title="Trocas e vales" />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho titulo="Trocas e vales" subtitulo="O cliente voltou com a peça? Digite o número da venda (está no comprovante)." />
                <AvisoSucesso />

                <form
                    className="bg-card flex flex-wrap items-end gap-3 rounded-xl border p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get(route('trocas.venda'), { numero });
                    }}
                >
                    <label className="flex flex-col gap-1 text-sm">
                        <span className="font-semibold">Nova troca · número da venda</span>
                        <Input
                            className="h-11 w-40 font-mono"
                            inputMode="numeric"
                            value={numero}
                            onChange={(e) => setNumero(e.target.value)}
                            required
                        />
                    </label>
                    <Button type="submit" size="lg">
                        <RefreshCcw /> Começar troca
                    </Button>
                    {errors.numero && <p className="text-destructive w-full text-sm">{errors.numero}</p>}
                </form>

                <section className="grid gap-4 sm:grid-cols-2">
                    <div className="bg-card rounded-xl border p-5">
                        <p className="text-muted-foreground text-sm">Vales em aberto</p>
                        <p className="font-serif text-4xl font-semibold">{valesAtivos}</p>
                    </div>
                    <div className="bg-card rounded-xl border p-5">
                        <p className="text-muted-foreground text-sm">Crédito em aberto com clientes</p>
                        <p className="font-serif text-4xl font-semibold">{dinheiro(saldoAtivo)}</p>
                    </div>
                </section>

                <div className="flex flex-col gap-3">
                    <div className="flex">
                        <CampoBusca valor={busca} placeholder="Conferir um vale pelo código (ex.: VT7K2M9Q)" rota={route('trocas.index')} />
                    </div>
                    {busca !== '' &&
                        (vale ? (
                            <div className="bg-card flex flex-wrap items-center gap-4 rounded-xl border p-4 text-sm">
                                <Ticket className="size-6" />
                                <div className="flex-1">
                                    <p className="font-mono text-lg font-bold">{vale.codigo}</p>
                                    <p className="text-muted-foreground">
                                        {rotuloVale[vale.situacao]} · saldo {dinheiro(vale.saldo)} de {dinheiro(vale.valor)} · válido até{' '}
                                        {vale.validade}
                                        {vale.cliente && ` · ${vale.cliente}`}
                                    </p>
                                </div>
                                {auth.user.eAdministrador && vale.situacao === 'ativo' && (
                                    <Button variant="outline" onClick={() => cancelar(vale)}>
                                        Cancelar vale
                                    </Button>
                                )}
                            </div>
                        ) : (
                            <p className="text-muted-foreground text-sm">Nenhum vale com esse código.</p>
                        ))}
                </div>

                {trocas.data.length === 0 ? (
                    <Vazio mensagem="Nenhuma troca registrada ainda." />
                ) : (
                    <Tabela minimo={720}>
                        <thead>
                            <tr>
                                <Th>Troca</Th>
                                <Th>Venda</Th>
                                <Th>Cliente</Th>
                                <Th>Motivo</Th>
                                <Th>Destino</Th>
                                <Th direita>Valor</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {trocas.data.map((t) => (
                                <tr key={t.id}>
                                    <Td>
                                        <Link href={route('trocas.show', t.id)} className="font-medium hover:underline">
                                            nº {t.numero}
                                        </Link>
                                        <span className="text-muted-foreground block text-xs">
                                            {t.quando} · {t.quem}
                                        </span>
                                    </Td>
                                    <Td>
                                        <Link href={route('vendas.show', t.vendaId)} className="font-mono hover:underline">
                                            {t.venda}
                                        </Link>
                                    </Td>
                                    <Td>{t.cliente ?? '—'}</Td>
                                    <Td>{t.motivo}</Td>
                                    <Td className="font-mono text-xs">{t.destino}</Td>
                                    <Td direita className="font-mono font-semibold">
                                        {dinheiro(t.valor)}
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Tabela>
                )}
                <Paginacao pagina={trocas} />
            </div>
        </AppLayout>
    );
}
