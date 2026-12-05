import { Head, Link } from '@inertiajs/react';

/** Página pública dos Termos de Uso e da Política de Privacidade. */
export default function Documento({ titulo, html, rascunho }: { titulo: string; html: string; rascunho: boolean }) {
    return (
        <div className="bg-background min-h-svh">
            <Head title={titulo} />
            <header className="bg-grafite">
                <div className="mx-auto flex max-w-3xl items-center justify-between px-6 py-4">
                    <Link href={route('home')} className="text-dourado font-serif text-2xl font-semibold">
                        Alinhavo
                    </Link>
                    <nav className="flex gap-4 text-sm text-[#ede7db]">
                        <Link href={route('termos')}>Termos de Uso</Link>
                        <Link href={route('privacidade')}>Privacidade</Link>
                    </nav>
                </div>
            </header>
            <main className="mx-auto max-w-3xl px-6 py-10">
                {rascunho && (
                    <p className="bg-dourado-claro text-dourado-texto mb-6 rounded-lg px-4 py-3 text-sm">
                        Rascunho: faltam os dados da empresa no <code>.env</code> (ALINHAVO_EMPRESA_*). Revise o texto com um advogado antes de
                        publicar.
                    </p>
                )}
                <article className="texto-legal" dangerouslySetInnerHTML={{ __html: html }} />
            </main>
        </div>
    );
}
