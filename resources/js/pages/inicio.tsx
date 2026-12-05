import { AvisoSucesso } from '@/components/pagina';
import AppLayout from '@/layouts/app-layout';
import { dinheiro } from '@/lib/formato';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    BarChart3,
    CheckCircle2,
    ChevronRight,
    Circle,
    Clock,
    FileText,
    ShieldAlert,
    ShoppingBag,
    Tag,
    UserRound,
} from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Início', href: '/inicio' }];

interface InicioProps {
    hoje: { vendas: number; total: number; pecas: number; somenteMinhas: boolean };
    resumo: {
        usuariosAtivos: number;
        produtosAtivos: number;
        clientes: number;
        produtosEstoqueBaixo: number;
        notasPendentes: number;
        notasNaSefaz: number;
    };
    certificado: { validoAte: string; diasParaVencer: number; vencendo: boolean; vencido: boolean } | null;
    primeirosPassos: { titulo: string; rota: string; feito: boolean }[] | null;
}

function saudacao(): string {
    const hora = new Date().getHours();
    if (hora < 12) return 'Bom dia';
    if (hora < 18) return 'Boa tarde';
    return 'Boa noite';
}

export default function Inicio({ hoje: dia, resumo, certificado, primeirosPassos }: InicioProps) {
    const { auth } = usePage<SharedData>().props;
    const primeiroNome = auth.user.name.split(' ')[0];
    const hoje = new Intl.DateTimeFormat('pt-BR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(new Date());

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Início" />

            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <header className="flex flex-col gap-1">
                    <span className="text-muted-foreground text-sm first-letter:uppercase">{hoje}</span>
                    <h1 className="font-serif text-4xl font-semibold">
                        {saudacao()}, {primeiroNome}
                    </h1>
                </header>

                <AvisoSucesso />

                {primeirosPassos && (
                    <section className="bg-card flex flex-col gap-3 rounded-xl border p-6">
                        <h2 className="text-base font-semibold">
                            Primeiros passos{' '}
                            <span className="text-muted-foreground text-sm font-normal">
                                · {primeirosPassos.filter((p) => p.feito).length} de {primeirosPassos.length}
                            </span>
                        </h2>
                        <ol className="flex flex-col gap-1">
                            {primeirosPassos.map((p) => (
                                <li key={p.rota}>
                                    <Link
                                        href={route(p.rota)}
                                        className={`flex items-center gap-3 rounded-md px-2 py-2 text-sm hover:bg-[#f1ece2] ${p.feito ? 'text-muted-foreground line-through' : 'font-medium'}`}
                                    >
                                        {p.feito ? (
                                            <CheckCircle2 className="size-4 shrink-0 text-[#22552f]" />
                                        ) : (
                                            <Circle className="text-dourado-texto size-4 shrink-0" />
                                        )}
                                        {p.titulo}
                                        {!p.feito && <ChevronRight className="ml-auto size-4" />}
                                    </Link>
                                </li>
                            ))}
                        </ol>
                    </section>
                )}

                {auth.user.eAdministrador && certificado && (certificado.vencido || certificado.vencendo) && (
                    <Link
                        href={route('certificado.edit')}
                        className={`flex items-center gap-2 rounded-lg px-4 py-3 text-sm font-medium hover:brightness-95 ${
                            certificado.vencido ? 'bg-[#f6e1dc] text-[#8a2a1b]' : 'bg-[#fbefd9] text-[#7a4b06]'
                        }`}
                    >
                        <ShieldAlert className="size-4" />
                        {certificado.vencido
                            ? `O certificado digital venceu em ${certificado.validoAte}: a busca de notas na SEFAZ parou. Envie o renovado.`
                            : `O certificado digital vence em ${certificado.diasParaVencer} dias (${certificado.validoAte}). Providencie a renovação.`}
                        <ChevronRight className="size-4" />
                    </Link>
                )}

                {(resumo.produtosEstoqueBaixo > 0 || (auth.user.eAdministrador && resumo.notasPendentes + resumo.notasNaSefaz > 0)) && (
                    <section className="flex flex-wrap gap-3">
                        {resumo.produtosEstoqueBaixo > 0 && (
                            <Link
                                href={route('estoque.index', { filtro: 'baixo' })}
                                className="flex items-center gap-2 rounded-lg bg-[#fbefd9] px-4 py-3 text-sm font-medium text-[#7a4b06] hover:brightness-95"
                            >
                                <AlertTriangle className="size-4" />
                                {resumo.produtosEstoqueBaixo === 1 ? '1 produto' : `${resumo.produtosEstoqueBaixo} produtos`} com tamanho abaixo do
                                mínimo
                                <ChevronRight className="size-4" />
                            </Link>
                        )}
                        {auth.user.eAdministrador && resumo.notasPendentes > 0 && (
                            <Link
                                href={route('notas.index', { situacao: 'pendente' })}
                                className="bg-dourado-claro text-dourado-texto flex items-center gap-2 rounded-lg px-4 py-3 text-sm font-medium hover:brightness-95"
                            >
                                <FileText className="size-4" />
                                {resumo.notasPendentes === 1
                                    ? '1 nota aguardando conferência'
                                    : `${resumo.notasPendentes} notas aguardando conferência`}
                                <ChevronRight className="size-4" />
                            </Link>
                        )}
                        {auth.user.eAdministrador && resumo.notasNaSefaz > 0 && (
                            <Link
                                href={route('notas.index')}
                                className="bg-card flex items-center gap-2 rounded-lg border px-4 py-3 text-sm font-medium hover:brightness-95"
                            >
                                <Clock className="text-dourado-texto size-4" />
                                {resumo.notasNaSefaz === 1 ? '1 nota sendo buscada na SEFAZ' : `${resumo.notasNaSefaz} notas sendo buscadas na SEFAZ`}
                                <ChevronRight className="size-4" />
                            </Link>
                        )}
                    </section>
                )}

                <section className="grid gap-4 lg:grid-cols-[1.4fr_1fr_1fr]">
                    <Link href={route('vendas.index')} className="bg-grafite flex flex-col gap-1 rounded-xl p-6 text-white hover:opacity-95">
                        <span className="text-sm text-[#d8d1c3]">{dia.somenteMinhas ? 'Você vendeu hoje' : 'Vendido hoje'}</span>
                        <span className="font-serif text-5xl font-semibold">{dinheiro(dia.total)}</span>
                        <span className="text-sm text-[#d8d1c3]">
                            {dia.vendas} {dia.vendas === 1 ? 'venda' : 'vendas'} · {dia.pecas} {dia.pecas === 1 ? 'peça' : 'peças'}
                            {dia.vendas > 0 && ` · ticket médio ${dinheiro(dia.total / dia.vendas)}`}
                        </span>
                    </Link>
                    <Link
                        href={route('vendas.create')}
                        className="bg-dourado text-grafite flex flex-col justify-between gap-3 rounded-xl p-6 font-semibold hover:brightness-105"
                    >
                        <ShoppingBag className="size-7" />
                        <span className="flex items-center justify-between text-xl">
                            Nova venda <ChevronRight className="size-5" />
                        </span>
                    </Link>
                    {auth.user.eAdministrador ? (
                        <Link
                            href={route('relatorios')}
                            className="bg-card flex flex-col justify-between gap-3 rounded-xl border p-6 font-semibold hover:bg-white"
                        >
                            <BarChart3 className="text-dourado-texto size-7" />
                            <span className="flex items-center justify-between text-xl">
                                Relatórios <ChevronRight className="text-muted-foreground size-5" />
                            </span>
                        </Link>
                    ) : (
                        <Link
                            href={route('clientes.create')}
                            className="bg-card flex flex-col justify-between gap-3 rounded-xl border p-6 font-semibold hover:bg-white"
                        >
                            <UserRound className="text-dourado-texto size-7" />
                            <span className="flex items-center justify-between text-xl">
                                Cadastrar cliente <ChevronRight className="text-muted-foreground size-5" />
                            </span>
                        </Link>
                    )}
                </section>

                <section className="text-muted-foreground flex flex-wrap gap-x-6 gap-y-2 text-sm">
                    <Link href="/produtos" className="hover:text-foreground flex items-center gap-1.5">
                        <Tag className="size-4" /> {resumo.produtosAtivos} produtos ativos
                    </Link>
                    <Link href="/clientes" className="hover:text-foreground flex items-center gap-1.5">
                        <UserRound className="size-4" /> {resumo.clientes} clientes
                    </Link>
                    <span>
                        {auth.loja.nome} · você entrou como {auth.user.eAdministrador ? 'administrador' : 'vendedor'}
                    </span>
                </section>
            </div>
        </AppLayout>
    );
}
