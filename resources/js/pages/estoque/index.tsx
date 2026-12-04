import { GradeEstoque, LegendaGrade, type VariacaoEstoque } from '@/components/grade-estoque';
import { AvisoSucesso, Cabecalho, CampoBusca, Paginacao, type Paginado, Vazio } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { FileUp, PackagePlus } from 'lucide-react';

export interface ProdutoEstoque {
    id: number;
    codigo: string;
    nome: string;
    categoria: string;
    atributo1: string;
    atributo2: string;
    minimo: number;
    total: number;
    variacoes: VariacaoEstoque[];
}

interface Filtros {
    busca: string;
    categoria: number | null;
    filtro: 'todos' | 'baixo' | 'zerado';
}

export default function EstoqueIndex({
    produtos,
    filtros,
    categorias,
    contagem,
}: {
    produtos: Paginado<ProdutoEstoque>;
    filtros: Filtros;
    categorias: { id: number; nome: string }[];
    contagem: { baixo: number; zerado: number };
}) {
    const { auth } = usePage<SharedData>().props;
    const admin = auth.user.eAdministrador;

    const filtrar = (mudanca: Partial<Filtros>) => {
        const f = { ...filtros, ...mudanca };
        router.get(
            route('estoque.index'),
            { busca: f.busca || undefined, categoria: f.categoria || undefined, filtro: f.filtro !== 'todos' ? f.filtro : undefined },
            { preserveState: true, replace: true },
        );
    };

    const abas: { valor: Filtros['filtro']; rotulo: string; n?: number }[] = [
        { valor: 'todos', rotulo: 'Todos' },
        { valor: 'baixo', rotulo: 'Abaixo do mínimo', n: contagem.baixo },
        { valor: 'zerado', rotulo: 'Com tamanho zerado', n: contagem.zerado },
    ];

    return (
        <AppLayout breadcrumbs={[{ title: 'Estoque', href: '/estoque' }]}>
            <Head title="Estoque" />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho titulo="Estoque" subtitulo="Quantidade de cada tamanho e cor. Clique no produto para ver o histórico.">
                    {admin && (
                        <>
                            <Button asChild variant="outline">
                                <Link href={route('notas.index')}>
                                    <FileUp /> Importar nota
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href={route('entradas.create')}>
                                    <PackagePlus /> Entrada manual
                                </Link>
                            </Button>
                        </>
                    )}
                </Cabecalho>

                <AvisoSucesso />

                <div className="flex flex-wrap gap-2" role="tablist">
                    {abas.map((a) => (
                        <button
                            key={a.valor}
                            role="tab"
                            aria-selected={filtros.filtro === a.valor}
                            onClick={() => filtrar({ filtro: a.valor })}
                            className={`rounded-full border px-4 py-1.5 text-sm font-medium ${
                                filtros.filtro === a.valor ? 'bg-grafite border-grafite text-white' : 'bg-card'
                            }`}
                        >
                            {a.rotulo}
                            {a.n !== undefined && a.n > 0 && (
                                <span
                                    className={`ml-2 rounded-full px-1.5 text-xs ${filtros.filtro === a.valor ? 'bg-white/20' : 'bg-dourado-claro text-dourado-texto'}`}
                                >
                                    {a.n}
                                </span>
                            )}
                        </button>
                    ))}
                </div>

                <div className="flex flex-wrap gap-3">
                    <CampoBusca
                        valor={filtros.busca}
                        placeholder="Buscar por nome, código ou código de barras"
                        rota={route('estoque.index')}
                        extras={{ categoria: filtros.categoria || undefined, filtro: filtros.filtro !== 'todos' ? filtros.filtro : undefined }}
                    />
                    <select
                        aria-label="Categoria"
                        className="bg-card h-11 rounded-lg border px-3 text-sm"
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
                </div>

                <LegendaGrade />

                {produtos.data.length === 0 ? (
                    <Vazio
                        mensagem={
                            filtros.filtro === 'baixo'
                                ? 'Nenhum produto abaixo do mínimo. 🎉'
                                : filtros.filtro === 'zerado'
                                  ? 'Nenhum tamanho zerado.'
                                  : 'Nenhum produto encontrado.'
                        }
                    />
                ) : (
                    <div className="grid gap-3 lg:grid-cols-2">
                        {produtos.data.map((p) => (
                            <Link
                                key={p.id}
                                href={route('estoque.show', p.id)}
                                className="bg-card hover:border-dourado flex min-w-0 flex-col gap-3 rounded-xl border p-4 transition"
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <p className="truncate font-semibold">{p.nome}</p>
                                        <p className="text-muted-foreground text-xs">
                                            <span className="font-mono">{p.codigo}</span> · {p.categoria} · mínimo {p.minimo}
                                        </p>
                                    </div>
                                    <div className="text-right">
                                        <p className="font-serif text-2xl leading-none font-semibold tabular-nums">{p.total}</p>
                                        <p className="text-muted-foreground text-xs">{p.total === 1 ? 'peça' : 'peças'}</p>
                                    </div>
                                </div>
                                <GradeEstoque variacoes={p.variacoes} atributo1={p.atributo1} atributo2={p.atributo2} compacta />
                            </Link>
                        ))}
                    </div>
                )}

                <Paginacao pagina={produtos} />
            </div>
        </AppLayout>
    );
}
