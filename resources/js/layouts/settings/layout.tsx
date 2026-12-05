import { Cabecalho } from '@/components/pagina';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';

const abas = [
    { titulo: 'Perfil', url: '/settings/profile' },
    { titulo: 'Senha', url: '/settings/password' },
];

export default function SettingsLayout({ children }: { children: React.ReactNode }) {
    const atual = window.location.pathname;

    return (
        <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
            <Cabecalho titulo="Minha conta" subtitulo="Seus dados de acesso." />

            <nav className="flex gap-1 border-b" aria-label="Seções da conta">
                {abas.map((aba) => (
                    <Link
                        key={aba.url}
                        href={aba.url}
                        prefetch
                        aria-current={atual === aba.url ? 'page' : undefined}
                        className={cn(
                            '-mb-px border-b-2 px-4 py-2.5 text-sm font-medium transition-colors',
                            atual === aba.url ? 'text-foreground border-[#c6a15b]' : 'text-muted-foreground hover:text-foreground border-transparent',
                        )}
                    >
                        {aba.titulo}
                    </Link>
                ))}
            </nav>

            <section className="bg-card max-w-2xl rounded-xl border p-6 [&_input]:h-11">{children}</section>
        </div>
    );
}
