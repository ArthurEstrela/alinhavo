import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

/**
 * Topo do menu: nome da loja em destaque e a marca Alinhavo discreta.
 */
export default function AppLogo() {
    const { auth } = usePage<SharedData>().props;
    const nome = auth.loja?.nome ?? 'Alinhavo';
    const inicial = nome.charAt(0).toUpperCase();

    return (
        <>
            <div className="bg-sidebar-primary text-sidebar-primary-foreground flex aspect-square size-8 items-center justify-center rounded-md font-serif text-lg font-semibold">
                {inicial}
            </div>
            <div className="ml-1 grid flex-1 text-left leading-tight">
                <span className="text-sidebar-accent-foreground truncate font-serif text-lg font-semibold">{nome}</span>
                <span className="truncate text-[11px] tracking-[0.15em] text-[#9c9384]">ALINHAVO</span>
            </div>
        </>
    );
}
