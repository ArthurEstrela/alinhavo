import { AvisoSucesso, Cabecalho, Situacao, Tabela, Td, Th } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, router } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';

export interface Categoria {
    id: number;
    nome: string;
    atributo1: string | null;
    atributo2: string | null;
    grade: string[];
    usaValidade: boolean;
    ativa: boolean;
}

export default function CategoriasIndex({ categorias }: { categorias: (Categoria & { produtos: number })[] }) {
    const alternar = (c: Categoria) => {
        if (!window.confirm(`Deseja ${c.ativa ? 'inativar' : 'reativar'} a categoria ${c.nome}?`)) return;
        router.patch(route('categorias.situacao', c.id), {}, { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Categorias', href: '/categorias' }]}>
            <Head title="Categorias" />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo="Categorias"
                    subtitulo="A categoria define como os produtos variam: os atributos (ex.: tamanho e cor) e a grade de tamanhos."
                >
                    <Button asChild className="h-11">
                        <Link href={route('categorias.create')}>
                            <Plus /> Nova categoria
                        </Link>
                    </Button>
                </Cabecalho>
                <AvisoSucesso />

                <Tabela>
                    <thead>
                        <tr>
                            <Th>Categoria</Th>
                            <Th>Variações</Th>
                            <Th>Grade</Th>
                            <Th direita>Produtos</Th>
                            <Th>Situação</Th>
                            <Th />
                        </tr>
                    </thead>
                    <tbody>
                        {categorias.map((c) => (
                            <tr key={c.id}>
                                <Td className="font-semibold">{c.nome}</Td>
                                <Td className="text-muted-foreground">{[c.atributo1, c.atributo2].filter(Boolean).join(' e ') || 'Sem variação'}</Td>
                                <Td>
                                    <div className="flex flex-wrap gap-1">
                                        {c.grade.length ? (
                                            c.grade.map((g) => (
                                                <span key={g} className="bg-muted rounded px-2 py-0.5 text-xs font-medium">
                                                    {g}
                                                </span>
                                            ))
                                        ) : (
                                            <span className="text-muted-foreground text-xs">Livre</span>
                                        )}
                                    </div>
                                </Td>
                                <Td direita>{c.produtos}</Td>
                                <Td>
                                    <Situacao ativo={c.ativa} feminino />
                                </Td>
                                <Td>
                                    <div className="flex justify-end gap-2">
                                        <Button asChild variant="outline" size="sm">
                                            <Link href={route('categorias.edit', c.id)}>
                                                <Pencil /> Editar
                                            </Link>
                                        </Button>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => alternar(c)}
                                            className={c.ativa ? 'text-destructive hover:text-destructive' : ''}
                                        >
                                            {c.ativa ? 'Inativar' : 'Reativar'}
                                        </Button>
                                    </div>
                                </Td>
                            </tr>
                        ))}
                    </tbody>
                </Tabela>
            </div>
        </AppLayout>
    );
}
