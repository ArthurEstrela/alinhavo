import { AvisoSucesso, Cabecalho, CampoBusca, Paginacao, type Paginado, Tabela, Td, Th, Vazio } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import PlataformaLayout from '@/layouts/plataforma-layout';
import { dinheiro } from '@/lib/formato';
import { Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';

interface Linha {
    id: number;
    nome: string;
    cnpj: string | null;
    plano: string;
    ativa: boolean;
    criadaEm: string;
    usuarios: number;
    vendas30: number;
    valor30: number;
    ultimoAcesso: string | null;
    cobranca: { tipo: 'sem' | 'atraso' | 'teste' | 'ok'; rotulo: string };
}

const corCobranca = {
    sem: 'text-muted-foreground',
    atraso: 'font-semibold text-[#8a2a1b]',
    teste: 'text-dourado-texto',
    ok: 'text-[#22552f]',
};

const abas = [
    { valor: null, rotulo: 'Todas' },
    { valor: 'ativas', rotulo: 'Ativas' },
    { valor: 'suspensas', rotulo: 'Suspensas' },
];

export default function LojasPlataforma({
    lojas,
    filtros,
    totais,
}: {
    lojas: Paginado<Linha>;
    filtros: { busca: string | null; situacao: string | null };
    totais: { ativas: number; suspensas: number; novasNoMes: number };
}) {
    return (
        <PlataformaLayout titulo="Lojas">
            <Cabecalho titulo="Lojas" subtitulo="Todas as lojas que usam o Alinhavo.">
                <Button asChild>
                    <Link href={route('plataforma.lojas.create')}>
                        <Plus /> Nova loja
                    </Link>
                </Button>
            </Cabecalho>
            <AvisoSucesso />

            <div className="grid gap-4 sm:grid-cols-3">
                {[
                    ['Ativas', totais.ativas],
                    ['Suspensas', totais.suspensas],
                    ['Novas este mês', totais.novasNoMes],
                ].map(([rotulo, valor]) => (
                    <div key={rotulo} className="bg-card rounded-xl border px-5 py-4">
                        <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">{rotulo}</p>
                        <p className="font-serif text-3xl font-semibold">{valor}</p>
                    </div>
                ))}
            </div>

            <div className="flex flex-wrap items-center gap-3">
                <CampoBusca
                    valor={filtros.busca ?? ''}
                    placeholder="Buscar por nome, CNPJ ou e-mail de usuário"
                    rota={route('plataforma.lojas.index')}
                    extras={{ situacao: filtros.situacao ?? undefined }}
                />
                <div className="flex gap-2">
                    {abas.map((a) => (
                        <button
                            key={a.rotulo}
                            onClick={() =>
                                router.get(
                                    route('plataforma.lojas.index'),
                                    { busca: filtros.busca ?? undefined, situacao: a.valor ?? undefined },
                                    { preserveState: true, replace: true },
                                )
                            }
                            className={`rounded-full border px-4 py-1.5 text-sm font-medium ${filtros.situacao === a.valor ? 'bg-grafite border-grafite text-white' : 'bg-card'}`}
                        >
                            {a.rotulo}
                        </button>
                    ))}
                </div>
            </div>

            {lojas.data.length === 0 ? (
                <Vazio mensagem="Nenhuma loja encontrada." />
            ) : (
                <Tabela minimo={1000}>
                    <thead>
                        <tr>
                            <Th>Loja</Th>
                            <Th>Plano</Th>
                            <Th>Situação</Th>
                            <Th>Mensalidade</Th>
                            <Th direita>Usuários</Th>
                            <Th direita>Vendas (30 dias)</Th>
                            <Th>Último acesso</Th>
                        </tr>
                    </thead>
                    <tbody>
                        {lojas.data.map((l) => (
                            <tr key={l.id}>
                                <Td>
                                    <Link href={route('plataforma.lojas.show', l.id)} className="font-semibold hover:underline">
                                        {l.nome}
                                    </Link>
                                    <span className="text-muted-foreground block text-xs">
                                        {l.cnpj ?? 'sem CNPJ'} · desde {l.criadaEm}
                                    </span>
                                </Td>
                                <Td>{l.plano}</Td>
                                <Td>
                                    <span
                                        className={`rounded-full px-2.5 py-1 text-xs font-semibold ${l.ativa ? 'bg-[#e3efe5] text-[#22552f]' : 'bg-[#f6e1dc] text-[#8a2a1b]'}`}
                                    >
                                        {l.ativa ? 'Ativa' : 'Suspensa'}
                                    </span>
                                </Td>
                                <Td className={`whitespace-nowrap ${corCobranca[l.cobranca.tipo]}`}>{l.cobranca.rotulo}</Td>
                                <Td direita>{l.usuarios}</Td>
                                <Td direita className="font-mono">
                                    {l.vendas30} · {dinheiro(l.valor30)}
                                </Td>
                                <Td className="whitespace-nowrap">{l.ultimoAcesso ?? <span className="text-muted-foreground">nunca</span>}</Td>
                            </tr>
                        ))}
                    </tbody>
                </Tabela>
            )}
            <Paginacao pagina={lojas} />
        </PlataformaLayout>
    );
}
