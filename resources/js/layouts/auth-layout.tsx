import { Link } from '@inertiajs/react';

interface AuthLayoutProps {
    children: React.ReactNode;
    title: string;
    description: string;
}

/**
 * Tela de entrada: painel grafite com a marca à esquerda, formulário à direita.
 */
export default function AuthLayout({ children, title, description }: AuthLayoutProps) {
    return (
        <div className="bg-background flex min-h-svh flex-wrap">
            <section className="bg-grafite flex flex-[1_1_380px] flex-col justify-between gap-12 p-10 text-[#ede7db] md:p-14">
                <span className="text-xs tracking-[0.2em] text-[#b9b0a0]">GESTÃO PARA LOJAS DE MODA</span>
                <div className="flex flex-col gap-4">
                    <Link href={route('home')} className="text-dourado font-serif text-6xl font-semibold md:text-7xl">
                        Alinhavo
                    </Link>
                    <p className="max-w-md font-serif text-2xl leading-snug text-[#ede7db]">
                        Loja física e site no mesmo estoque. A nota do fornecedor entra pelo código de barras.
                    </p>
                </div>
                <span className="text-xs text-[#8f877a]">© {new Date().getFullYear()} Alinhavo</span>
            </section>

            <main className="flex min-w-0 flex-[999_1_480px] items-center justify-center px-6 py-14">
                <div className="flex w-full max-w-sm flex-col gap-8">
                    <div className="flex flex-col gap-2">
                        <h1 className="font-serif text-4xl leading-tight font-semibold">{title}</h1>
                        <p className="text-muted-foreground text-sm">{description}</p>
                    </div>
                    {children}
                </div>
            </main>
        </div>
    );
}
