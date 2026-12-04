/** Data local em AAAA-MM-DD (sem passar por UTC). */
export function isoLocal(d: Date): string {
    const p = (n: number) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
}

export function atalhosDePeriodo(): { rotulo: string; de: string; ate: string }[] {
    const hoje = new Date();
    const dia = (delta: number) => {
        const d = new Date(hoje);
        d.setDate(d.getDate() + delta);
        return isoLocal(d);
    };
    const inicioMes = isoLocal(new Date(hoje.getFullYear(), hoje.getMonth(), 1));
    const inicioMesPassado = isoLocal(new Date(hoje.getFullYear(), hoje.getMonth() - 1, 1));
    const fimMesPassado = isoLocal(new Date(hoje.getFullYear(), hoje.getMonth(), 0));

    return [
        { rotulo: 'Hoje', de: dia(0), ate: dia(0) },
        { rotulo: 'Ontem', de: dia(-1), ate: dia(-1) },
        { rotulo: '7 dias', de: dia(-6), ate: dia(0) },
        { rotulo: 'Este mês', de: inicioMes, ate: dia(0) },
        { rotulo: 'Mês passado', de: inicioMesPassado, ate: fimMesPassado },
    ];
}

export const formatarData = (iso: string) => iso.split('-').reverse().join('/');
