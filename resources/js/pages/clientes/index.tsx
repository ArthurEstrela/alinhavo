import { AvisoSucesso, Cabecalho, CampoBusca, Paginacao, type Paginado, Tabela, Td, Th, Vazio } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';

export interface Cliente {
    id: number;
    nome: string;
    cpf: string;
    telefone: string;
    email: string | null;
    desde: string | null;
    anonimizado?: boolean;
}

export default function ClientesIndex({ clientes, filtros }: { clientes: Paginado<Cliente>; filtros: { busca: string } }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Clientes', href: '/clientes' }]}>
            <Head title="Clientes" />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho titulo="Clientes" subtitulo="O mesmo cadastro serve para a loja física e para o site.">
                    <Button asChild className="h-11">
                        <Link href={route('clientes.create')}>
                            <Plus /> Novo cliente
                        </Link>
                    </Button>
                </Cabecalho>
                <AvisoSucesso />
                <CampoBusca valor={filtros.busca} placeholder="Buscar por nome ou CPF" rota={route('clientes.index')} />

                {clientes.data.length === 0 ? (
                    <Vazio mensagem={filtros.busca ? 'Nenhum cliente encontrado.' : 'Nenhum cliente cadastrado ainda.'}>
                        <Button asChild variant="outline">
                            <Link href={route('clientes.create')}>Cadastrar cliente</Link>
                        </Button>
                    </Vazio>
                ) : (
                    <Tabela>
                        <thead>
                            <tr>
                                <Th>Nome</Th>
                                <Th>CPF</Th>
                                <Th>Telefone</Th>
                                <Th>Cliente desde</Th>
                                <Th />
                            </tr>
                        </thead>
                        <tbody>
                            {clientes.data.map((c) => (
                                <tr key={c.id}>
                                    <Td>
                                        <div className="flex flex-col">
                                            <span className="font-semibold">{c.nome}</span>
                                            {c.email && <span className="text-muted-foreground text-xs">{c.email}</span>}
                                        </div>
                                    </Td>
                                    <Td className="font-mono text-xs whitespace-nowrap">{c.cpf}</Td>
                                    <Td className="whitespace-nowrap">{c.telefone}</Td>
                                    <Td className="text-muted-foreground">{c.desde}</Td>
                                    <Td>
                                        <div className="flex justify-end">
                                            <Button asChild variant="outline" size="sm">
                                                <Link href={route('clientes.edit', c.id)}>
                                                    <Pencil /> Editar
                                                </Link>
                                            </Button>
                                        </div>
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Tabela>
                )}
                <Paginacao pagina={clientes} />
            </div>
        </AppLayout>
    );
}
