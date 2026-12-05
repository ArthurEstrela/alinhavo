export interface FormaCaixa {
    forma: string;
    rotulo: string;
    vendas: number | null;
    qtd: number;
    confere: boolean;
    esperado: number | null;
    contado: number | null;
}

export interface MovimentoCaixa {
    id: number;
    tipo: 'sangria' | 'suprimento' | 'devolucao';
    rotulo: string;
    valor: number;
    motivo: string;
    quem: string;
    hora: string;
}

export interface CaixaDetalhe {
    id: number;
    numero: string;
    loja: string;
    aberto: boolean;
    abertura: string;
    abertoPor: string;
    fechamento: string | null;
    fechadoPor: string | null;
    observacaoAbertura: string | null;
    observacaoFechamento: string | null;
    troco: number;
    vendido: number | null;
    qtdVendas: number;
    suprimentos: number;
    sangrias: number;
    devolucoes: number;
    cego: boolean;
    formas: FormaCaixa[];
    diferenca: number | null;
    movimentos: MovimentoCaixa[];
}

/** Sobra (+), falta (−) ou confere. */
export function rotuloDiferenca(d: number): string {
    if (Math.abs(d) < 0.005) return 'Confere';
    return d > 0 ? 'Sobra' : 'Falta';
}

export function corDiferenca(d: number): string {
    if (Math.abs(d) < 0.005) return 'text-[#22552f]';
    return d > 0 ? 'text-[#7a4b06]' : 'text-[#8a2a1b]';
}
