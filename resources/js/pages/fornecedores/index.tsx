import { AvisoSucesso, Cabecalho, CampoBusca, Paginacao, type Paginado, Situacao, Tabela, Td, Th, Vazio } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, router } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';

export interface Fornecedor {
    id: number;
    cnpj: string;
    razaoSocial: string;
    nomeFantasia: string | null;
    telefone: string | null;
    email: string | null;
    ativo: boolean;
}

export default function FornecedoresIndex({ fornecedores, filtros }: { fornecedores: Paginado<Fornecedor>; filtros: { busca: string } }) {
    const alternar = (f: Fornecedor) => {
        if (!window.confirm(`Deseja ${f.ativo ? 'inativar' : 'reativar'} ${f.razaoSocial}?`)) return;
        router.patch(route('fornecedores.situacao', f.id), {}, { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Fornecedores', href: '/fornecedores' }]}>
            <Head title="Fornecedores" />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo="Fornecedores"
                    subtitulo="Quem vende para a loja. Na entrada por nota, fornecedores novos são cadastrados sozinhos."
                >
                    <Button asChild className="h-11">
                        <Link href={route('fornecedores.create')}>
                            <Plus /> Novo fornecedor
                        </Link>
                    </Button>
                </Cabecalho>
                <AvisoSucesso />
                <CampoBusca valor={filtros.busca} placeholder="Buscar por nome ou CNPJ" rota={route('fornecedores.index')} />

                {fornecedores.data.length === 0 ? (
                    <Vazio mensagem={filtros.busca ? 'Nenhum fornecedor encontrado.' : 'Nenhum fornecedor cadastrado ainda.'} />
                ) : (
                    <Tabela minimo={720}>
                        <thead>
                            <tr>
                                <Th>Fornecedor</Th>
                                <Th>CNPJ</Th>
                                <Th>Contato</Th>
                                <Th>Situação</Th>
                                <Th />
                            </tr>
                        </thead>
                        <tbody>
                            {fornecedores.data.map((f) => (
                                <tr key={f.id}>
                                    <Td>
                                        <div className="flex flex-col">
                                            <span className="font-semibold">{f.nomeFantasia || f.razaoSocial}</span>
                                            {f.nomeFantasia && <span className="text-muted-foreground text-xs">{f.razaoSocial}</span>}
                                        </div>
                                    </Td>
                                    <Td className="font-mono text-xs whitespace-nowrap">{f.cnpj}</Td>
                                    <Td>
                                        <div className="text-muted-foreground flex flex-col text-xs">
                                            <span>{f.telefone}</span>
                                            <span>{f.email}</span>
                                        </div>
                                    </Td>
                                    <Td>
                                        <Situacao ativo={f.ativo} />
                                    </Td>
                                    <Td>
                                        <div className="flex justify-end gap-2">
                                            <Button asChild variant="outline" size="sm">
                                                <Link href={route('fornecedores.edit', f.id)}>
                                                    <Pencil /> Editar
                                                </Link>
                                            </Button>
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() => alternar(f)}
                                                className={f.ativo ? 'text-destructive hover:text-destructive' : ''}
                                            >
                                                {f.ativo ? 'Inativar' : 'Reativar'}
                                            </Button>
                                        </div>
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Tabela>
                )}
                <Paginacao pagina={fornecedores} />
            </div>
        </AppLayout>
    );
}
