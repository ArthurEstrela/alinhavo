import { Cabecalho, Paginacao, type Paginado, Tabela, Td, Th, Vazio } from '@/components/pagina';
import AppLayout from '@/layouts/app-layout';
import { corDiferenca, rotuloDiferenca } from '@/lib/caixa';
import { dinheiro } from '@/lib/formato';
import { Head, Link } from '@inertiajs/react';

interface Linha {
    id: number;
    numero: string;
    aberto: boolean;
    abertura: string;
    abertoPor: string;
    fechamento: string | null;
    fechadoPor: string | null;
    vendido: number;
    diferenca: number | null;
}

export default function CaixasIndex({ caixas }: { caixas: Paginado<Linha> }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Caixas', href: route('caixas.index') }]}>
            <Head title="Caixas" />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho titulo="Caixas" subtitulo="Cada abertura e fechamento, com a conferência do dinheiro da gaveta." />
                {caixas.data.length === 0 ? (
                    <Vazio mensagem="Nenhum caixa aberto ainda. O primeiro abre na tela do caixa." />
                ) : (
                    <Tabela minimo={720}>
                        <thead>
                            <tr>
                                <Th>Caixa</Th>
                                <Th>Abertura</Th>
                                <Th>Fechamento</Th>
                                <Th direita>Vendido</Th>
                                <Th direita>Dinheiro</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {caixas.data.map((c) => (
                                <tr key={c.id}>
                                    <Td>
                                        <Link href={route('caixas.show', c.id)} className="font-medium hover:underline">
                                            nº {c.numero}
                                        </Link>
                                    </Td>
                                    <Td>
                                        {c.abertura}
                                        <span className="text-muted-foreground block text-xs">{c.abertoPor}</span>
                                    </Td>
                                    <Td>
                                        {c.aberto ? (
                                            <span className="rounded-full bg-[#e3efe5] px-2 py-0.5 text-xs font-semibold text-[#22552f]">Aberto</span>
                                        ) : (
                                            <>
                                                {c.fechamento}
                                                <span className="text-muted-foreground block text-xs">{c.fechadoPor}</span>
                                            </>
                                        )}
                                    </Td>
                                    <Td direita className="font-mono">
                                        {dinheiro(c.vendido)}
                                    </Td>
                                    <Td direita>
                                        {c.diferenca === null ? (
                                            <span className="text-muted-foreground">—</span>
                                        ) : (
                                            <span className={`font-semibold ${corDiferenca(c.diferenca)}`}>
                                                {rotuloDiferenca(c.diferenca)} {Math.abs(c.diferenca) >= 0.005 && dinheiro(Math.abs(c.diferenca))}
                                            </span>
                                        )}
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Tabela>
                )}
                <Paginacao pagina={caixas} />
            </div>
        </AppLayout>
    );
}
