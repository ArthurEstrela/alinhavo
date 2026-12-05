import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { LogOut } from 'lucide-react';
import { type ReactNode } from 'react';

/** Moldura do painel da plataforma: faixa grafite no topo, conteúdo centralizado. */
export default function PlataformaLayout({ titulo, children }: { titulo: string; children: ReactNode }) {
    const { operador } = usePage<SharedData & { operador: { nome: string; email: string } | null }>().props;

    return (
        <div className="bg-background min-h-svh">
            <Head title={`${titulo} · Plataforma`} />
            <header className="bg-grafite text-[#ede7db]">
                <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-6 py-4">
                    <div className="flex items-center gap-6">
                        <Link href={route('plataforma.lojas.index')} className="flex items-baseline gap-2">
                            <span className="text-dourado font-serif text-2xl font-semibold">Alinhavo</span>
                            <span className="text-xs tracking-[0.2em] text-[#b9b0a0]">PLATAFORMA</span>
                        </Link>
                        <nav className="text-sm">
                            <Link href={route('plataforma.lojas.index')} className="font-medium text-[#ede7db] hover:text-white">
                                Lojas
                            </Link>
                        </nav>
                    </div>
                    {operador && (
                        <div className="flex items-center gap-3 text-sm">
                            <span className="text-[#b9b0a0]">{operador.nome}</span>
                            <button
                                onClick={() => router.post(route('plataforma.sair'))}
                                className="flex items-center gap-1.5 rounded-md border border-[#3a3833] px-3 py-1.5 hover:bg-[#2b2a27]"
                            >
                                <LogOut className="size-4" /> Sair
                            </button>
                        </div>
                    )}
                </div>
            </header>
            <main className="mx-auto flex max-w-6xl flex-col gap-6 px-6 py-8">{children}</main>
        </div>
    );
}
