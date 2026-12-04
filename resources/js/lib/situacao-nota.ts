// Fica fora das páginas: uma página importando outra quebra o manifest do Vite.
export type SituacaoNota = 'pendente' | 'confirmada' | 'descartada';

export const rotuloSituacao: Record<SituacaoNota, { texto: string; classe: string }> = {
    pendente: { texto: 'Aguardando conferência', classe: 'bg-[#fbefd9] text-[#7a4b06]' },
    confirmada: { texto: 'Entrada feita', classe: 'bg-[#e3efe5] text-[#22552f]' },
    descartada: { texto: 'Descartada', classe: 'bg-muted text-muted-foreground' },
};
