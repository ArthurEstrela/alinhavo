import { Link } from '@inertiajs/react';

/** Topo das páginas públicas (vendas e cadastro). */
export function TopoSite({ cadastroAberto }: { cadastroAberto: boolean }) {
    return (
        <header className="bg-grafite sticky top-0 z-20 border-b border-[#2b2a27]">
            <div className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-6 py-4">
                <Link href={route('home')} className="text-dourado font-serif text-2xl font-semibold">
                    Alinhavo
                </Link>
                <nav className="flex items-center gap-2 text-sm sm:gap-5">
                    <a href="#recursos" className="hidden text-[#ede7db] hover:text-white sm:inline">
                        Recursos
                    </a>
                    <a href="#precos" className="hidden text-[#ede7db] hover:text-white sm:inline">
                        Preços
                    </a>
                    <Link href={route('login')} className="rounded-md px-3 py-2 font-medium text-[#ede7db] hover:text-white">
                        Entrar
                    </Link>
                    {cadastroAberto && (
                        <Link href={route('cadastro')} className="bg-dourado text-grafite rounded-md px-4 py-2 font-semibold hover:brightness-105">
                            Testar grátis
                        </Link>
                    )}
                </nav>
            </div>
        </header>
    );
}

export function RodapeSite({ email, whatsapp }: { email: string | null; whatsapp: string | null }) {
    return (
        <footer className="bg-grafite text-[#b9b0a0]">
            <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-6 py-8 text-sm">
                <span>
                    <span className="text-dourado font-serif text-lg font-semibold">Alinhavo</span> · gestão para lojas de moda
                </span>
                <nav className="flex flex-wrap gap-5">
                    {whatsapp && (
                        <a href={`https://wa.me/${whatsapp}`} target="_blank" rel="noopener noreferrer" className="hover:text-white">
                            WhatsApp
                        </a>
                    )}
                    {email && (
                        <a href={`mailto:${email}`} className="hover:text-white">
                            {email}
                        </a>
                    )}
                    <Link href={route('termos')} className="hover:text-white">
                        Termos de Uso
                    </Link>
                    <Link href={route('privacidade')} className="hover:text-white">
                        Privacidade
                    </Link>
                </nav>
            </div>
        </footer>
    );
}
