export interface FaturaTela {
    id: number;
    referencia: string;
    valor: number;
    vencimento: string;
    situacao: 'aberta' | 'vencida' | 'paga' | 'cancelada';
    diasDeAtraso: number;
    pagaEm: string | null;
    forma: string | null;
    link: string | null;
    observacao: string | null;
}

export const corFatura: Record<FaturaTela['situacao'], string> = {
    aberta: 'bg-dourado-claro text-dourado-texto',
    vencida: 'bg-[#f6e1dc] text-[#8a2a1b]',
    paga: 'bg-[#e3efe5] text-[#22552f]',
    cancelada: 'bg-muted text-muted-foreground',
};

export function rotuloFatura(f: FaturaTela): string {
    if (f.situacao === 'vencida') return f.diasDeAtraso === 1 ? 'Vencida há 1 dia' : `Vencida há ${f.diasDeAtraso} dias`;
    if (f.situacao === 'paga') return f.pagaEm ? `Paga em ${f.pagaEm}` : 'Paga';
    if (f.situacao === 'cancelada') return 'Cancelada';
    return 'Em aberto';
}
