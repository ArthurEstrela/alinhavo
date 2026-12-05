import { Input } from '@/components/ui/input';
import { type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { CheckCircle2, Search } from 'lucide-react';
import { type ReactNode, useEffect, useRef, useState } from 'react';

/** Título da tela (serifado, como no protótipo) com ações à direita. */
export function Cabecalho({
    titulo,
    subtitulo,
    voltar,
    children,
}: {
    titulo: string;
    subtitulo?: ReactNode;
    voltar?: { href: string; rotulo: string };
    children?: ReactNode;
}) {
    return (
        <header className="flex flex-wrap items-end justify-between gap-4">
            <div className="flex flex-col gap-1">
                {voltar && (
                    <Link href={voltar.href} className="text-dourado-texto text-sm font-semibold">
                        ← {voltar.rotulo}
                    </Link>
                )}
                <h1 className="font-serif text-4xl font-semibold">{titulo}</h1>
                {subtitulo && <p className="text-muted-foreground text-sm">{subtitulo}</p>}
            </div>
            {children && <div className="flex flex-wrap gap-2">{children}</div>}
        </header>
    );
}

/** Mensagem verde de "salvo" que vem do servidor. */
export function AvisoSucesso() {
    const { flash } = usePage<SharedData>().props;
    if (!flash?.sucesso) return null;

    return (
        <div className="flex items-center gap-2 rounded-lg bg-[#e3efe5] px-4 py-3 text-sm font-medium text-[#22552f]" role="status">
            <CheckCircle2 className="size-4" /> {flash.sucesso}
        </div>
    );
}

/** Campo de busca que atualiza a lista enquanto a pessoa digita. */
export function CampoBusca({
    valor,
    placeholder,
    rota,
    extras = {},
}: {
    valor: string;
    placeholder: string;
    rota: string;
    extras?: Record<string, unknown>;
}) {
    const [texto, setTexto] = useState(valor);
    const primeiro = useRef(true);

    useEffect(() => {
        if (primeiro.current) {
            primeiro.current = false;
            return;
        }
        const id = setTimeout(() => {
            router.get(rota, { ...extras, busca: texto || undefined }, { preserveState: true, preserveScroll: true, replace: true });
        }, 300);
        return () => clearTimeout(id);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [texto]);

    return (
        <div className="bg-card flex h-11 max-h-11 min-w-60 flex-1 items-center gap-2 rounded-lg border px-3">
            <Search className="text-muted-foreground size-4 shrink-0" />
            <Input
                type="search"
                aria-label={placeholder}
                placeholder={placeholder}
                value={texto}
                onChange={(e) => setTexto(e.target.value)}
                className="h-auto border-0 bg-transparent p-0 shadow-none focus-visible:ring-0"
            />
        </div>
    );
}

export interface Paginado<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}

export function Paginacao({ pagina }: { pagina: Paginado<unknown> }) {
    if (pagina.last_page <= 1) {
        return <p className="text-muted-foreground text-xs">{pagina.total === 1 ? '1 registro' : `${pagina.total} registros`}</p>;
    }

    return (
        <nav className="flex items-center justify-between gap-4 text-sm" aria-label="Paginação">
            <span className="text-muted-foreground text-xs">
                Página {pagina.current_page} de {pagina.last_page} · {pagina.total} registros
            </span>
            <div className="flex gap-2">
                {pagina.prev_page_url ? (
                    <Link href={pagina.prev_page_url} preserveScroll className="bg-card rounded-md border px-3 py-1.5 font-medium">
                        Anterior
                    </Link>
                ) : (
                    <span className="text-muted-foreground rounded-md border px-3 py-1.5">Anterior</span>
                )}
                {pagina.next_page_url ? (
                    <Link href={pagina.next_page_url} preserveScroll className="bg-card rounded-md border px-3 py-1.5 font-medium">
                        Próxima
                    </Link>
                ) : (
                    <span className="text-muted-foreground rounded-md border px-3 py-1.5">Próxima</span>
                )}
            </div>
        </nav>
    );
}

/** Selo de situação (ativo/inativo). */
export function Situacao({ ativo, feminino = false }: { ativo: boolean; feminino?: boolean }) {
    return ativo ? (
        <span className="font-semibold text-[#22552f]">{feminino ? 'Ativa' : 'Ativo'}</span>
    ) : (
        <span className="text-muted-foreground font-semibold">{feminino ? 'Inativa' : 'Inativo'}</span>
    );
}

/** Tabela com rolagem horizontal no celular. */
export function Tabela({ children, minimo = 640 }: { children: ReactNode; minimo?: number }) {
    return (
        <div className="bg-card relative overflow-x-auto rounded-xl border">
            <table className="w-full border-collapse text-sm" style={{ minWidth: minimo }}>
                {children}
            </table>
        </div>
    );
}

export function Th({ children, direita = false }: { children?: ReactNode; direita?: boolean }) {
    return <th className={`text-muted-foreground border-b px-4 py-3 text-xs font-semibold ${direita ? 'text-right' : 'text-left'}`}>{children}</th>;
}

export function Td({
    children,
    direita = false,
    className = '',
    rowSpan,
}: {
    children?: ReactNode;
    direita?: boolean;
    className?: string;
    rowSpan?: number;
}) {
    return (
        <td rowSpan={rowSpan} className={`border-b px-4 py-3 align-middle ${direita ? 'text-right' : ''} ${className}`}>
            {children}
        </td>
    );
}

/** Lista vazia com mensagem e ação. */
export function Vazio({ mensagem, children }: { mensagem: string; children?: ReactNode }) {
    return (
        <div className="bg-card text-muted-foreground flex flex-col items-center gap-3 rounded-xl border px-6 py-12 text-center text-sm">
            {mensagem}
            {children}
        </div>
    );
}
