// Mesmas contas de App\Site\Tema, para a prévia da aparência mudar na hora.

const rgb = (cor: string): [number, number, number] => {
    const c = cor.replace('#', '');
    return [parseInt(c.slice(0, 2), 16), parseInt(c.slice(2, 4), 16), parseInt(c.slice(4, 6), 16)];
};

export function luminancia(cor: string): number {
    const canal = (v: number) => {
        const c = v / 255;
        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    };
    const [r, g, b] = rgb(cor);
    return 0.2126 * canal(r) + 0.7152 * canal(g) + 0.0722 * canal(b);
}

export function contraste(a: string, b: string): number {
    const [la, lb] = [luminancia(a), luminancia(b)];
    return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
}

export function misturar(a: string, b: string, peso: number): string {
    const [ca, cb] = [rgb(a), rgb(b)];
    return (
        '#' +
        [0, 1, 2]
            .map((i) =>
                Math.round(ca[i] * peso + cb[i] * (1 - peso))
                    .toString(16)
                    .padStart(2, '0'),
            )
            .join('')
    );
}

export function textoSobre(cor: string): string {
    return contraste(cor, '#ffffff') >= contraste(cor, '#1a1a1a') ? '#ffffff' : '#1a1a1a';
}

export function comContraste(cor: string, fundo: string, minimo = 4.5): string {
    const alvo = luminancia(fundo) > 0.5 ? '#000000' : '#ffffff';
    let c = cor;
    for (let i = 0; i <= 20 && contraste(c, fundo) < minimo; i++) c = misturar(alvo, c, 0.12);
    return c;
}

export const corValida = (c: string) => /^#[0-9a-fA-F]{6}$/.test(c);
