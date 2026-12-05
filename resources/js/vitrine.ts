import Alpine from 'alpinejs';

interface Variacao {
    id: number;
    tamanho: string | null;
    cor: string | null;
    disponivel: number;
}

interface Foto {
    id: number;
    cor: string | null;
    url: string;
    grande: string;
    miniatura: string;
}

/** Página do produto: escolha de cor e tamanho, fotos da cor escolhida. */
Alpine.data('produto', (variacoes: Variacao[], fotos: Foto[], cores: string[]) => ({
    variacoes,
    todasFotos: fotos,
    cor: cores.length === 1 ? cores[0] : (null as string | null),
    tamanho: null as string | null,
    fotoAtual: 0,

    get fotos(): Foto[] {
        if (!this.cor) return this.todasFotos;
        const daCor = this.todasFotos.filter((f) => f.cor === this.cor || f.cor === null);
        return daCor.length ? daCor : this.todasFotos;
    },

    escolherCor(cor: string) {
        this.cor = cor;
        this.fotoAtual = 0;
        if (this.tamanho && !this.temTamanho(this.tamanho)) this.tamanho = null;
    },

    temCor(cor: string): boolean {
        return this.variacoes.some((v) => v.cor === cor && v.disponivel > 0);
    },

    temTamanho(tamanho: string): boolean {
        return this.variacoes.some((v) => v.tamanho === tamanho && (!this.cor || v.cor === this.cor) && v.disponivel > 0);
    },

    get escolhida(): Variacao | null {
        return (
            this.variacoes.find(
                (v) => (this.tamanho === null || v.tamanho === this.tamanho) && (this.cor === null || v.cor === this.cor) && v.disponivel > 0,
            ) ?? null
        );
    },

    get pronta(): boolean {
        const precisaTamanho = this.variacoes.some((v) => v.tamanho);
        const precisaCor = this.variacoes.some((v) => v.cor);
        return (!precisaTamanho || this.tamanho !== null) && (!precisaCor || this.cor !== null) && this.escolhida !== null;
    },

    get ultimas(): number | null {
        const v = this.pronta ? this.escolhida : null;
        return v && v.disponivel <= 2 ? v.disponivel : null;
    },
}));

window.Alpine = Alpine;
Alpine.start();

declare global {
    interface Window {
        Alpine: typeof Alpine;
    }
}
