import { AvisoSucesso, Cabecalho, Paginacao, type Paginado, Tabela, Td, Th, Vazio } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';
import { PackagePlus } from 'lucide-react';

interface EntradaLinha {
    id: number;
    quando: string;
    origem: string;
    fornecedor: string | null;
    itens: number;
    pecas: number;
    usuario: string;
    observacao: string | null;
}

export default function EntradasIndex({ entradas }: { entradas: Paginado<EntradaLinha> }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Entradas', href: '/entradas' }]}>
            <Head title="Entradas" />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho titulo="Entradas" subtitulo="Toda mercadoria que entrou no estoque, por nota ou manual.">
                    <Button asChild>
                        <Link href={route('entradas.create')}>
                            <PackagePlus /> Entrada manual
                        </Link>
                    </Button>
                </Cabecalho>

                <AvisoSucesso />

                {entradas.data.length === 0 ? (
                    <Vazio mensagem="Nenhuma entrada ainda." />
                ) : (
                    <Tabela minimo={720}>
                        <thead>
                            <tr>
                                <Th>Quando</Th>
                                <Th>Origem</Th>
                                <Th>Fornecedor</Th>
                                <Th direita>Peças</Th>
                                <Th>Por</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {entradas.data.map((e) => (
                                <tr key={e.id} className="hover:bg-muted/50">
                                    <Td className="whitespace-nowrap">
                                        <Link href={route('entradas.show', e.id)} className="text-dourado-texto font-semibold">
                                            {e.quando}
                                        </Link>
                                    </Td>
                                    <Td>
                                        {e.origem}
                                        {e.observacao && <span className="text-muted-foreground block truncate text-xs">{e.observacao}</span>}
                                    </Td>
                                    <Td>{e.fornecedor ?? <span className="text-muted-foreground">—</span>}</Td>
                                    <Td direita className="font-mono">
                                        {e.pecas}
                                    </Td>
                                    <Td className="text-muted-foreground">{e.usuario}</Td>
                                </tr>
                            ))}
                        </tbody>
                    </Tabela>
                )}
                <Paginacao pagina={entradas} />
            </div>
        </AppLayout>
    );
}
