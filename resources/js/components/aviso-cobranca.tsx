import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { AlertTriangle, CalendarClock } from 'lucide-react';

/** Faixa no topo para o administrador quando a mensalidade está vencendo ou vencida. */
export function AvisoCobranca() {
    const { avisoCobranca } = usePage<SharedData & { avisoCobranca: { tipo: 'aviso' | 'atraso'; mensagem: string } | null }>().props;
    if (!avisoCobranca) return null;

    const atraso = avisoCobranca.tipo === 'atraso';

    return (
        <div
            role="status"
            className={`flex flex-wrap items-center gap-x-3 gap-y-1 px-6 py-2.5 text-sm md:px-8 ${atraso ? 'bg-[#f6e1dc] text-[#8a2a1b]' : 'bg-dourado-claro text-dourado-texto'}`}
        >
            {atraso ? <AlertTriangle className="size-4 shrink-0" /> : <CalendarClock className="size-4 shrink-0" />}
            <span>{avisoCobranca.mensagem}</span>
            <Link href={route('assinatura')} className="font-semibold underline">
                Ver fatura
            </Link>
        </div>
    );
}
