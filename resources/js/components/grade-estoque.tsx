export interface VariacaoEstoque {
    id: number;
    valor1: string | null;
    valor2: string | null;
    descricao: string;
    quantidade: number;
    baixo: boolean;
}

/** Ordem natural de tamanhos: PP, P, M, G, GG, XG… e números em ordem. */
const ORDEM = ['RN', 'PP', 'P', 'M', 'G', 'GG', 'XG', 'XGG', 'EG', 'EGG', 'G1', 'G2', 'G3', 'G4', 'U', 'ÚNICO'];
function ordenar(a: string, b: string) {
    const ia = ORDEM.indexOf(a.toUpperCase());
    const ib = ORDEM.indexOf(b.toUpperCase());
    if (ia >= 0 && ib >= 0) return ia - ib;
    const na = Number(a.replace(',', '.'));
    const nb = Number(b.replace(',', '.'));
    if (Number.isFinite(na) && Number.isFinite(nb)) return na - nb;
    if (ia >= 0) return -1;
    if (ib >= 0) return 1;
    return a.localeCompare(b, 'pt-BR');
}

/**
 * Grade de estoque: cada linha é um valor do 2º atributo (cor), cada coluna um
 * do 1º (tamanho). Células em vermelho estão abaixo do mínimo.
 */
export function GradeEstoque({
    variacoes,
    atributo1,
    atributo2,
    compacta = false,
    selecionada,
    aoEscolher,
}: {
    variacoes: VariacaoEstoque[];
    atributo1: string;
    atributo2: string;
    compacta?: boolean;
    selecionada?: number | null;
    aoEscolher?: (v: VariacaoEstoque) => void;
}) {
    const colunas = [...new Set(variacoes.map((v) => v.valor1 ?? ''))].sort(ordenar);
    const linhas = [...new Set(variacoes.map((v) => v.valor2 ?? ''))].sort((a, b) => a.localeCompare(b, 'pt-BR'));
    const achar = (l: string, c: string) => variacoes.find((v) => (v.valor1 ?? '') === c && (v.valor2 ?? '') === l);

    const tamCelula = compacta ? 'min-w-9 px-1.5 py-1 text-xs' : 'min-w-14 px-2 py-2 text-sm';

    return (
        <div className="relative overflow-x-auto">
            <table className="border-separate border-spacing-1">
                <thead>
                    <tr>
                        <th className="sr-only">{atributo2}</th>
                        {colunas.map((c) => (
                            <th key={c} className={`text-muted-foreground text-center font-semibold ${compacta ? 'text-[11px]' : 'text-xs'}`}>
                                {c || atributo1}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {linhas.map((l) => (
                        <tr key={l}>
                            <th scope="row" className={`pr-2 text-left font-medium whitespace-nowrap ${compacta ? 'text-xs' : 'text-sm'}`}>
                                {l || '—'}
                            </th>
                            {colunas.map((c) => {
                                const v = achar(l, c);
                                if (!v)
                                    return (
                                        <td key={c} className={`${tamCelula} text-muted-foreground/40 text-center`}>
                                            ·
                                        </td>
                                    );
                                const cor =
                                    v.quantidade === 0
                                        ? 'bg-[#f6e1dc] text-[#8a2a1b]'
                                        : v.baixo
                                          ? 'bg-[#fbefd9] text-[#7a4b06]'
                                          : 'bg-muted text-foreground';
                                const ativa = selecionada === v.id;
                                const conteudo = <span className="font-mono font-semibold tabular-nums">{v.quantidade}</span>;
                                return (
                                    <td key={c} className="p-0">
                                        {aoEscolher ? (
                                            <button
                                                type="button"
                                                onClick={() => aoEscolher(v)}
                                                title={`${v.descricao}: ${v.quantidade}`}
                                                className={`${tamCelula} ${cor} w-full rounded-md text-center transition ${ativa ? 'ring-grafite ring-2' : 'hover:ring-dourado hover:ring-1'}`}
                                            >
                                                {conteudo}
                                            </button>
                                        ) : (
                                            <div title={`${v.descricao}: ${v.quantidade}`} className={`${tamCelula} ${cor} rounded-md text-center`}>
                                                {conteudo}
                                            </div>
                                        )}
                                    </td>
                                );
                            })}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export function LegendaGrade() {
    return (
        <div className="text-muted-foreground flex flex-wrap items-center gap-4 text-xs">
            <span className="flex items-center gap-1.5">
                <span className="inline-block size-3 rounded-sm border border-[#d8d2c6] bg-[#ece8e0]" /> Em estoque
            </span>
            <span className="flex items-center gap-1.5">
                <span className="inline-block size-3 rounded-sm border border-[#e3c98f] bg-[#fbefd9]" /> Abaixo do mínimo
            </span>
            <span className="flex items-center gap-1.5">
                <span className="inline-block size-3 rounded-sm border border-[#e2b3a8] bg-[#f6e1dc]" /> Zerado
            </span>
        </div>
    );
}
