const moeda = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

export function dinheiro(valor: number | string | null | undefined): string {
    const numero = typeof valor === 'string' ? Number(valor) : (valor ?? 0);
    return moeda.format(Number.isFinite(numero) ? numero : 0);
}

/** Aceita "1.234,56", "1234,56" ou "1234.56". Devolve NaN se não entender. */
export function lerDinheiro(texto: string): number {
    let t = texto.replace(/R\$|\s/g, '');
    if (t.includes(',')) t = t.replace(/\./g, '').replace(',', '.');
    return t === '' ? NaN : Number(t);
}

/** Mostra número com vírgula para editar: 49.9 → "49,90". */
export function paraCampo(valor: number | string | null | undefined): string {
    const numero = Number(valor);
    return Number.isFinite(numero) && valor !== null && valor !== '' ? numero.toFixed(2).replace('.', ',') : '';
}

/**
 * Mesma regra do servidor (App\Support\Dinheiro::precoSugerido):
 * custo × (1 + margem/100), arredondado para cima terminando em ,90.
 */
export function precoSugerido(custo: number, margem: number): number {
    if (!(custo > 0)) return 0;
    const preco = custo * (1 + margem / 100);
    const sugerido = Math.ceil(preco) - 0.1;
    return Math.round((sugerido < preco ? sugerido + 1 : sugerido) * 100) / 100;
}

export function mascaraCpf(valor: string): string {
    const d = valor.replace(/\D/g, '').slice(0, 11);
    return d
        .replace(/^(\d{3})(\d)/, '$1.$2')
        .replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3')
        .replace(/\.(\d{3})(\d)/, '.$1-$2');
}

/** CNPJ numérico ou alfanumérico: 12.ABC.345/01DE-35 */
export function mascaraCnpj(valor: string): string {
    const c = valor
        .toUpperCase()
        .replace(/[^0-9A-Z]/g, '')
        .slice(0, 14);
    let saida = c.slice(0, 2);
    if (c.length > 2) saida += '.' + c.slice(2, 5);
    if (c.length > 5) saida += '.' + c.slice(5, 8);
    if (c.length > 8) saida += '/' + c.slice(8, 12);
    if (c.length > 12) saida += '-' + c.slice(12, 14);
    return saida;
}

export function mascaraTelefone(valor: string): string {
    const d = valor.replace(/\D/g, '').slice(0, 11);
    if (d.length <= 10) return d.replace(/^(\d{2})(\d)/, '($1) $2').replace(/(\d{4})(\d)/, '$1-$2');
    return d.replace(/^(\d{2})(\d)/, '($1) $2').replace(/(\d{5})(\d)/, '$1-$2');
}
