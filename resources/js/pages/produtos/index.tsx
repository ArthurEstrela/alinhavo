import { AvisoSucesso, Cabecalho, CampoBusca, Paginacao, type Paginado, Situacao, Tabela, Td, Th, Vazio } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { dinheiro } from '@/lib/formato';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { FileSpreadsheet, Pencil, Plus, Tag } from 'lucide-react';
import { useState } from 'react';

interface ProdutoLinha {
    id: number;
    codigo: string;
    nome: string;
    categoria: string;
    fornecedor: string | null;
    precoVenda: number;
    precoCusto: number | null;
    ativo: boolean;
    variacoes: { id: number; descricao: string; codigo: string; quantidade: number }[];
    estoque: number;
}

interface Filtros {
    busca: string;
    categoria: number | null;
    situacao: 'ativos' | 'inativos' | 'todos';
}

const classeSelect = 'bg-card h-11 rounded-lg border px-3 text-sm';

/** Agrupa as variações por cor: "Preta: P, M, G, GG". */
function ResumoVariacoes({ variacoes }: { variacoes: ProdutoLinha['variacoes'] }) {
    const grupos = new Map<string, string[]>();
    variacoes.forEach((v) => {
        const [a, b] = v.descricao.split(' · ');
        const grupo = b ?? '';
        grupos.set(grupo, [...(grupos.get(grupo) ?? []), a]);
    });

    const linhas = [...grupos.entries()];
    return (
        <div className="flex flex-col gap-0.5 text-xs">
            {linhas.slice(0, 3).map(([grupo, valores]) => (
                <span key={grupo} className="truncate">
                    {grupo && <b className="font-semibold">{grupo}: </b>}
                    <span className="text-muted-foreground">{valores.join(', ')}</span>
                </span>
            ))}
            {linhas.length > 3 && <span className="text-muted-foreground">+{linhas.length - 3} cores</span>}
            <span className="text-muted-foreground">
                {variacoes.length} {variacoes.length === 1 ? 'variação' : 'variações'}
            </span>
        </div>
    );
}

export default function ProdutosIndex({
    produtos,
    filtros,
    categorias,
}: {
    produtos: Paginado<ProdutoLinha>;
    filtros: Filtros;
    categorias: { id: number; nome: string }[];
}) {
    const { auth } = usePage<SharedData>().props;
    const admin = auth.user.eAdministrador;
    const [selecionados, setSelecionados] = useState<number[]>([]);

    const filtrar = (mudanca: Partial<Filtros>) => {
        const f = { ...filtros, ...mudanca };
        router.get(
            route('produtos.index'),
            { busca: f.busca || undefined, categoria: f.categoria || undefined, situacao: f.situacao !== 'ativos' ? f.situacao : undefined },
            { preserveState: true, replace: true },
        );
    };

    const alternar = (p: ProdutoLinha) => {
        if (!window.confirm(`Deseja ${p.ativo ? 'inativar' : 'reativar'} ${p.nome}?`)) return;
        router.patch(route('produtos.situacao', p.id), {}, { preserveScroll: true });
    };

    const marcar = (id: number) => setSelecionados((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]));

    return (
        <AppLayout breadcrumbs={[{ title: 'Produtos', href: '/produtos' }]}>
            <Head title="Produtos" />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo="Produtos"
                    subtitulo={admin ? 'Cadastro único para a loja física e o site.' : 'Consulte preços e códigos das peças.'}
                >
                    {admin && selecionados.length > 0 && (
                        <Button asChild variant="outline" className="h-11">
                            <Link href={route('etiquetas', { produtos: selecionados.join(',') })}>
                                <Tag /> Etiquetas ({selecionados.length})
                            </Link>
                        </Button>
                    )}
                    {admin && (
                        <Button asChild variant="outline" className="h-11">
                            <Link href={route('importacao.create')}>
                                <FileSpreadsheet /> Importar planilha
                            </Link>
                        </Button>
                    )}
                    {admin && (
                        <Button asChild className="h-11">
                            <Link href={route('produtos.create')}>
                                <Plus /> Novo produto
                            </Link>
                        </Button>
                    )}
                </Cabecalho>
                <AvisoSucesso />

                <div className="flex flex-wrap gap-2">
                    <CampoBusca
                        valor={filtros.busca}
                        placeholder="Nome, código interno ou código de barras"
                        rota={route('produtos.index')}
                        extras={{ categoria: filtros.categoria || undefined, situacao: filtros.situacao !== 'ativos' ? filtros.situacao : undefined }}
                    />
                    <select
                        aria-label="Categoria"
                        className={classeSelect}
                        value={filtros.categoria ?? ''}
                        onChange={(e) => filtrar({ categoria: e.target.value ? Number(e.target.value) : null })}
                    >
                        <option value="">Todas as categorias</option>
                        {categorias.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.nome}
                            </option>
                        ))}
                    </select>
                    <select
                        aria-label="Situação"
                        className={classeSelect}
                        value={filtros.situacao}
                        onChange={(e) => filtrar({ situacao: e.target.value as Filtros['situacao'] })}
                    >
                        <option value="ativos">Ativos</option>
                        <option value="inativos">Inativos</option>
                        <option value="todos">Todos</option>
                    </select>
                </div>

                {produtos.data.length === 0 ? (
                    <Vazio mensagem={filtros.busca ? 'Nenhum produto encontrado.' : 'Nenhum produto cadastrado ainda.'}>
                        {admin && !filtros.busca && (
                            <Button asChild variant="outline">
                                <Link href={route('produtos.create')}>Cadastrar o primeiro produto</Link>
                            </Button>
                        )}
                    </Vazio>
                ) : (
                    <Tabela minimo={820}>
                        <thead>
                            <tr>
                                {admin && (
                                    <Th>
                                        <span className="sr-only">Selecionar</span>
                                    </Th>
                                )}
                                <Th>Código</Th>
                                <Th>Produto</Th>
                                <Th>Variações</Th>
                                <Th direita>Estoque</Th>
                                {admin && <Th direita>Custo</Th>}
                                <Th direita>Venda</Th>
                                <Th>Situação</Th>
                                {admin && <Th />}
                            </tr>
                        </thead>
                        <tbody>
                            {produtos.data.map((p) => (
                                <tr key={p.id} className={selecionados.includes(p.id) ? 'bg-dourado-claro/50' : ''}>
                                    {admin && (
                                        <Td>
                                            <input
                                                type="checkbox"
                                                aria-label={`Selecionar ${p.nome}`}
                                                checked={selecionados.includes(p.id)}
                                                onChange={() => marcar(p.id)}
                                                className="size-4 accent-[#1c1b19]"
                                            />
                                        </Td>
                                    )}
                                    <Td className="font-mono text-xs">{p.codigo}</Td>
                                    <Td>
                                        <div className="flex flex-col">
                                            <span className="font-semibold">{p.nome}</span>
                                            <span className="text-muted-foreground text-xs">
                                                {p.categoria}
                                                {p.fornecedor && ` · ${p.fornecedor}`}
                                            </span>
                                        </div>
                                    </Td>
                                    <Td>
                                        <ResumoVariacoes variacoes={p.variacoes} />
                                    </Td>
                                    <Td direita>
                                        <Link href={route('estoque.show', p.id)} className="font-mono font-semibold hover:underline">
                                            {p.estoque}
                                        </Link>
                                    </Td>
                                    {admin && (
                                        <Td direita className="text-muted-foreground">
                                            {dinheiro(p.precoCusto)}
                                        </Td>
                                    )}
                                    <Td direita className="font-semibold">
                                        {dinheiro(p.precoVenda)}
                                    </Td>
                                    <Td>
                                        <Situacao ativo={p.ativo} />
                                    </Td>
                                    {admin && (
                                        <Td>
                                            <div className="flex justify-end gap-2">
                                                <Button asChild variant="outline" size="sm">
                                                    <Link href={route('produtos.edit', p.id)}>
                                                        <Pencil /> Editar
                                                    </Link>
                                                </Button>
                                                <Button asChild variant="outline" size="sm">
                                                    <Link href={route('etiquetas', { produtos: p.id })} aria-label={`Etiquetas de ${p.nome}`}>
                                                        <Tag />
                                                    </Link>
                                                </Button>
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() => alternar(p)}
                                                    className={p.ativo ? 'text-destructive hover:text-destructive' : ''}
                                                >
                                                    {p.ativo ? 'Inativar' : 'Reativar'}
                                                </Button>
                                            </div>
                                        </Td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </Tabela>
                )}
                <Paginacao pagina={produtos} />
            </div>
        </AppLayout>
    );
}
