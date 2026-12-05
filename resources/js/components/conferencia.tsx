import { BuscaProduto, type ProdutoBusca } from '@/components/busca-produto';
import { Campo, classeCampo } from '@/components/campo';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { dinheiro, paraCampo, precoSugerido } from '@/lib/formato';
import { router, useForm } from '@inertiajs/react';
import { Barcode, LoaderCircle, Plus, ScanLine, Trash2 } from 'lucide-react';
import { type FormEventHandler, type KeyboardEvent, useMemo, useState } from 'react';

export interface Destino {
    id: number;
    variacaoId: number;
    produtoId: number;
    produto: string;
    codigo: string;
    variacao: string;
    quantidade: number;
    codigos: string[];
}

export interface ItemNota {
    id: number;
    numero: number;
    codigoFornecedor: string;
    ean: string | null;
    descricao: string;
    ncm: string | null;
    unidade: string | null;
    quantidade: number;
    valorUnitario: number;
    valorTotal: number;
    lote: string | null;
    validade: string | null;
    ignorado: boolean;
    sugestao: { nome: string; tamanho: string | null; cor: string | null };
    destinos: Destino[];
}

export interface CategoriaTela {
    id: number;
    nome: string;
    atributo1: string | null;
    atributo2: string | null;
    grade: string[];
}

export const pecasDoItem = (item: ItemNota) => Math.max(1, Math.round(item.quantidade));

const opcoesVisita = { preserveScroll: true, preserveState: true } as const;

const normalizar = (t: string) => t.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

/** Chuta a categoria pela primeira palavra do nome: "Camiseta…" → "Masculino › Camisetas". */
function categoriaProvavel(nome: string, categorias: CategoriaTela[]): number | '' {
    const palavra = normalizar(nome.split(' ')[0] ?? '');
    if (palavra.length < 4) return '';
    const raiz = palavra.slice(0, -1);
    return categorias.find((c) => normalizar(c.nome).includes(raiz))?.id ?? '';
}

/* -------------------------------------------------------------------------- */
/* Leitor                                                                     */
/* -------------------------------------------------------------------------- */

type Leitura = { tipo: 'ok' | 'aviso' | 'erro'; texto: string };

/**
 * Conferência física: cada peça passada no leitor soma 1 no tamanho/cor dela.
 * A contagem fica só na tela até a pessoa usar o botão "Usar a contagem".
 */
export function LeitorConferencia({
    itens,
    contado,
    setContado,
    aoUsarContagem,
}: {
    itens: ItemNota[];
    contado: Record<number, number>;
    setContado: (f: (c: Record<number, number>) => Record<number, number>) => void;
    aoUsarContagem: () => void;
}) {
    const [codigo, setCodigo] = useState('');
    const [ultima, setUltima] = useState<Leitura | null>(null);
    const destinos = itens.filter((i) => !i.ignorado).flatMap((i) => i.destinos);
    const total = Object.values(contado).reduce((s, n) => s + n, 0);

    const ler = (e: KeyboardEvent<HTMLInputElement>) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const lido = codigo.trim();
        setCodigo('');
        if (!lido) return;

        const destino = destinos.find((d) => d.codigos.includes(lido));
        if (destino) {
            const n = (contado[destino.id] ?? 0) + 1;
            setContado((c) => ({ ...c, [destino.id]: n }));
            setUltima(
                n > destino.quantidade
                    ? { tipo: 'aviso', texto: `${destino.produto} ${destino.variacao}: ${n} lidas, a nota tem ${destino.quantidade}` }
                    : { tipo: 'ok', texto: `${destino.produto} ${destino.variacao}: ${n} de ${destino.quantidade}` },
            );
            return;
        }
        const solto = itens.find((i) => i.ean === lido);
        setUltima(
            solto
                ? { tipo: 'aviso', texto: `É o item ${solto.numero} (${solto.descricao}), que ainda não foi ligado a um produto.` }
                : { tipo: 'erro', texto: `O código ${lido} não é de nenhum item desta nota.` },
        );
    };

    const cores = { ok: 'bg-[#e3efe5] text-[#22552f]', aviso: 'bg-[#fbefd9] text-[#7a4b06]', erro: 'bg-[#f6e1dc] text-[#8a2a1b]' };

    return (
        <section className="bg-card flex flex-col gap-3 rounded-xl border p-5">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 className="flex items-center gap-2 font-semibold">
                        <ScanLine className="text-dourado-texto size-5" /> Conferir com o leitor (opcional)
                    </h2>
                    <p className="text-muted-foreground text-sm">Passe cada peça que chegou. A contagem aparece ao lado de cada tamanho.</p>
                </div>
                {total > 0 && (
                    <div className="flex gap-2">
                        <Button type="button" variant="outline" size="sm" onClick={() => setContado(() => ({}))}>
                            Zerar
                        </Button>
                        <Button type="button" size="sm" onClick={aoUsarContagem}>
                            Usar a contagem nas quantidades
                        </Button>
                    </div>
                )}
            </div>
            <div className="flex flex-wrap items-center gap-3">
                <div className="flex h-12 min-w-64 flex-1 items-center gap-2 rounded-lg border bg-white px-3">
                    <Barcode className="text-muted-foreground size-5" />
                    <Input
                        aria-label="Código lido"
                        placeholder="Clique aqui e passe as peças no leitor"
                        value={codigo}
                        onChange={(e) => setCodigo(e.target.value)}
                        onKeyDown={ler}
                        className="h-auto border-0 bg-transparent p-0 font-mono shadow-none focus-visible:ring-0"
                    />
                </div>
                <span className="text-sm">
                    <b className="font-serif text-2xl">{total}</b> {total === 1 ? 'peça lida' : 'peças lidas'}
                </span>
            </div>
            {ultima && (
                <p className={`rounded-lg px-3 py-2 text-sm font-medium ${cores[ultima.tipo]}`} role="status">
                    {ultima.texto}
                </p>
            )}
        </section>
    );
}

/* -------------------------------------------------------------------------- */
/* Ligar a produto existente                                                  */
/* -------------------------------------------------------------------------- */

type LinhaNova = { valor1: string; valor2: string; quantidade: string };

export function DialogoLigar({ notaId, item, aoFechar }: { notaId: number; item: ItemNota | null; aoFechar: () => void }) {
    const [produto, setProduto] = useState<ProdutoBusca | null>(null);
    const [qtds, setQtds] = useState<Record<number, string>>({});
    const [novas, setNovas] = useState<LinhaNova[]>([]);
    const [enviando, setEnviando] = useState(false);
    const [erro, setErro] = useState<string | null>(null);

    const fechar = () => {
        setProduto(null);
        setQtds({});
        setNovas([]);
        setErro(null);
        aoFechar();
    };

    const escolher = (p: ProdutoBusca) => {
        if (!item) return;
        setProduto(p);
        const { tamanho, cor } = item.sugestao;
        const igual = (a: string | null, b: string | null) => normalizar(a ?? '') === normalizar(b ?? '');
        const alvo = p.variacoes.find((v) => igual(v.valor1, tamanho) && igual(v.valor2, cor)) ?? (p.variacoes.length === 1 ? p.variacoes[0] : null);
        if (alvo) {
            setQtds({ [alvo.id]: String(pecasDoItem(item)) });
            setNovas([]);
        } else {
            setQtds({});
            setNovas([{ valor1: tamanho ?? '', valor2: cor ?? '', quantidade: String(pecasDoItem(item)) }]);
        }
    };

    const soma = Object.values(qtds).reduce((s, q) => s + (Number(q) || 0), 0) + novas.reduce((s, n) => s + (Number(n.quantidade) || 0), 0);

    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        if (!item || !produto) return;
        const destinos = [
            ...Object.entries(qtds)
                .filter(([, q]) => Number(q) > 0)
                .map(([id, q]) => ({ variacao_id: Number(id), quantidade: Number(q) })),
            ...novas
                .filter((n) => Number(n.quantidade) > 0)
                .map((n) => ({ produto_id: produto.id, valor1: n.valor1 || null, valor2: n.valor2 || null, quantidade: Number(n.quantidade) })),
        ];
        if (destinos.length === 0) {
            setErro('Informe a quantidade de pelo menos um tamanho/cor.');
            return;
        }
        router.post(
            route('notas.itens.destinos', [notaId, item.id]),
            { destinos },
            {
                ...opcoesVisita,
                onStart: () => setEnviando(true),
                onFinish: () => setEnviando(false),
                onSuccess: (pagina) => {
                    const erros = pagina.props.errors as Record<string, string>;
                    if (Object.keys(erros).length === 0) fechar();
                    else setErro(Object.values(erros)[0]);
                },
            },
        );
    };

    return (
        <Dialog open={item !== null} onOpenChange={(aberto) => !aberto && fechar()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form onSubmit={salvar} className="flex flex-col gap-4">
                    <DialogHeader>
                        <DialogTitle>Ligar a um produto que já existe</DialogTitle>
                        <DialogDescription>
                            Item {item?.numero}: {item?.descricao} · {item ? pecasDoItem(item) : 0} peças
                        </DialogDescription>
                    </DialogHeader>

                    {!produto ? (
                        <BuscaProduto aoEscolher={escolher} autoFocus />
                    ) : (
                        <div className="flex flex-col gap-3">
                            <div className="flex items-center justify-between gap-3">
                                <p className="font-semibold">
                                    <span className="text-muted-foreground font-mono">{produto.codigo}</span> {produto.nome}
                                </p>
                                <button type="button" className="text-dourado-texto text-sm font-semibold" onClick={() => setProduto(null)}>
                                    Trocar produto
                                </button>
                            </div>
                            <p className="text-muted-foreground text-xs">
                                Se o item veio com tamanhos misturados, divida as peças entre eles. Pode criar um tamanho/cor que ainda não existe.
                            </p>
                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                {produto.variacoes.map((v) => (
                                    <label key={v.id} className="flex flex-col gap-1">
                                        <span className="truncate text-xs font-medium">{v.descricao}</span>
                                        <Input
                                            type="number"
                                            min={0}
                                            className="h-10 bg-white text-center font-mono"
                                            placeholder="0"
                                            value={qtds[v.id] ?? ''}
                                            onChange={(e) => setQtds((q) => ({ ...q, [v.id]: e.target.value }))}
                                        />
                                    </label>
                                ))}
                            </div>
                            {novas.map((n, i) => (
                                <div key={i} className="bg-dourado-claro/50 flex flex-wrap items-end gap-2 rounded-lg p-3">
                                    <span className="text-dourado-texto w-full text-xs font-semibold">Tamanho/cor novo</span>
                                    {(['valor1', 'valor2'] as const).map((campo) => (
                                        <Input
                                            key={campo}
                                            aria-label={campo === 'valor1' ? 'Tamanho' : 'Cor'}
                                            placeholder={campo === 'valor1' ? 'Tamanho' : 'Cor'}
                                            className="h-10 w-28 bg-white"
                                            value={n[campo]}
                                            onChange={(e) => setNovas((l) => l.map((x, j) => (j === i ? { ...x, [campo]: e.target.value } : x)))}
                                        />
                                    ))}
                                    <Input
                                        type="number"
                                        min={0}
                                        aria-label="Quantidade"
                                        className="h-10 w-20 bg-white text-center font-mono"
                                        value={n.quantidade}
                                        onChange={(e) => setNovas((l) => l.map((x, j) => (j === i ? { ...x, quantidade: e.target.value } : x)))}
                                    />
                                    <button
                                        type="button"
                                        aria-label="Tirar"
                                        className="text-muted-foreground p-2"
                                        onClick={() => setNovas((l) => l.filter((_, j) => j !== i))}
                                    >
                                        <Trash2 className="size-4" />
                                    </button>
                                </div>
                            ))}
                            <button
                                type="button"
                                className="text-dourado-texto flex items-center gap-1 self-start text-sm font-semibold"
                                onClick={() => setNovas((l) => [...l, { valor1: '', valor2: '', quantidade: '' }])}
                            >
                                <Plus className="size-4" /> Tamanho/cor que não existe
                            </button>
                            {item && (
                                <p className={`text-sm ${soma === pecasDoItem(item) ? 'text-muted-foreground' : 'font-semibold text-[#7a4b06]'}`}>
                                    {soma} de {pecasDoItem(item)} peças distribuídas
                                </p>
                            )}
                        </div>
                    )}

                    {erro && <p className="text-destructive text-sm">{erro}</p>}

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={fechar}>
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={!produto || enviando}>
                            {enviando && <LoaderCircle className="animate-spin" />} Ligar item
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/* -------------------------------------------------------------------------- */
/* Produto novo a partir de itens                                             */
/* -------------------------------------------------------------------------- */

type LinhaGrupo = { item_id: number; incluir: boolean; valor1: string; valor2: string };

export function GrupoNovoProduto({
    notaId,
    itens,
    categorias,
    margem,
    aoLigar,
}: {
    notaId: number;
    itens: ItemNota[];
    categorias: CategoriaTela[];
    margem: number;
    aoLigar: (item: ItemNota) => void;
}) {
    const primeiro = itens[0];
    const custo = primeiro.valorTotal / pecasDoItem(primeiro);
    const { data, setData, post, processing, errors, transform } = useForm({
        nome: primeiro.sugestao.nome,
        categoria_id: categoriaProvavel(primeiro.sugestao.nome, categorias) as number | '',
        ncm: primeiro.ncm ?? '',
        preco_venda: paraCampo(precoSugerido(custo, margem)),
        linhas: itens.map<LinhaGrupo>((i) => ({ item_id: i.id, incluir: true, valor1: i.sugestao.tamanho ?? '', valor2: i.sugestao.cor ?? '' })),
    });
    const categoria = categorias.find((c) => c.id === Number(data.categoria_id));
    const usa1 = categoria ? categoria.atributo1 !== null : true;
    const usa2 = categoria ? categoria.atributo2 !== null : true;
    const incluidos = data.linhas.filter((l) => l.incluir).length;

    transform((d) => ({
        nome: d.nome,
        categoria_id: d.categoria_id,
        ncm: d.ncm,
        preco_venda: d.preco_venda,
        itens: d.linhas
            .filter((l) => l.incluir)
            .map((l) => ({ item_id: l.item_id, valor1: usa1 ? l.valor1 || null : null, valor2: usa2 ? l.valor2 || null : null })),
    }));

    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('notas.produtos', notaId), opcoesVisita);
    };

    const mudarLinha = (i: number, mudanca: Partial<LinhaGrupo>) =>
        setData(
            'linhas',
            data.linhas.map((l, j) => (j === i ? { ...l, ...mudanca } : l)),
        );

    return (
        <form onSubmit={salvar} className="bg-card flex flex-col gap-4 rounded-xl border p-5">
            <div className="grid gap-4 md:grid-cols-[2fr_1.4fr_1fr_1fr]">
                <Campo id={`nome-${primeiro.id}`} rotulo="Nome do produto" erro={errors.nome}>
                    <Input
                        id={`nome-${primeiro.id}`}
                        className={classeCampo}
                        value={data.nome}
                        onChange={(e) => setData('nome', e.target.value)}
                        required
                    />
                </Campo>
                <Campo id={`categoria-${primeiro.id}`} rotulo="Categoria" erro={errors.categoria_id}>
                    <select
                        id={`categoria-${primeiro.id}`}
                        className={`${classeCampo} bg-card rounded-md border px-3`}
                        value={data.categoria_id}
                        onChange={(e) => setData('categoria_id', e.target.value ? Number(e.target.value) : '')}
                        required
                    >
                        <option value="">Escolha…</option>
                        {categorias.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.nome}
                            </option>
                        ))}
                    </select>
                </Campo>
                <Campo id={`ncm-${primeiro.id}`} rotulo="NCM" erro={errors.ncm}>
                    <Input
                        id={`ncm-${primeiro.id}`}
                        className={`${classeCampo} font-mono`}
                        value={data.ncm}
                        onChange={(e) => setData('ncm', e.target.value)}
                    />
                </Campo>
                <Campo
                    id={`preco-${primeiro.id}`}
                    rotulo="Preço de venda"
                    erro={errors.preco_venda}
                    ajuda={`Custo ${dinheiro(custo)} · margem ${margem}%`}
                >
                    <Input
                        id={`preco-${primeiro.id}`}
                        inputMode="decimal"
                        className={`${classeCampo} font-mono`}
                        value={data.preco_venda}
                        onChange={(e) => setData('preco_venda', e.target.value)}
                        required
                    />
                </Campo>
            </div>

            <div className="relative overflow-x-auto">
                <table className="w-full min-w-[560px] text-sm">
                    <thead>
                        <tr className="text-muted-foreground text-left text-xs">
                            <th className="w-8 pb-2" />
                            <th className="pb-2 font-semibold">Item na nota</th>
                            {usa1 && <th className="pb-2 font-semibold">{categoria?.atributo1 ?? 'Tamanho'}</th>}
                            {usa2 && <th className="pb-2 font-semibold">{categoria?.atributo2 ?? 'Cor'}</th>}
                            <th className="pb-2 text-right font-semibold">Peças</th>
                            <th className="pb-2" />
                        </tr>
                    </thead>
                    <tbody>
                        {data.linhas.map((l, i) => {
                            const item = itens[i];
                            return (
                                <tr key={l.item_id} className={`border-t ${l.incluir ? '' : 'opacity-50'}`}>
                                    <td className="py-2">
                                        <input
                                            type="checkbox"
                                            aria-label={`Incluir item ${item.numero}`}
                                            checked={l.incluir}
                                            onChange={(e) => mudarLinha(i, { incluir: e.target.checked })}
                                            className="size-4 accent-[#1c1b19]"
                                        />
                                    </td>
                                    <td className="py-2 pr-3">
                                        <span className="text-muted-foreground font-mono text-xs">{item.numero}.</span> {item.descricao}
                                        <span className="text-muted-foreground block font-mono text-xs">{item.ean ?? 'sem código de barras'}</span>
                                    </td>
                                    {usa1 && (
                                        <td className="py-2 pr-2">
                                            <Input
                                                aria-label={`${categoria?.atributo1 ?? 'Tamanho'} do item ${item.numero}`}
                                                className="h-9 w-24 bg-white"
                                                value={l.valor1}
                                                list={categoria?.grade.length ? `grade-${categoria.id}` : undefined}
                                                onChange={(e) => mudarLinha(i, { valor1: e.target.value })}
                                                disabled={!l.incluir}
                                            />
                                        </td>
                                    )}
                                    {usa2 && (
                                        <td className="py-2 pr-2">
                                            <Input
                                                aria-label={`${categoria?.atributo2 ?? 'Cor'} do item ${item.numero}`}
                                                className="h-9 w-36 bg-white"
                                                value={l.valor2}
                                                onChange={(e) => mudarLinha(i, { valor2: e.target.value })}
                                                disabled={!l.incluir}
                                            />
                                        </td>
                                    )}
                                    <td className="py-2 text-right font-mono">{pecasDoItem(item)}</td>
                                    <td className="py-2 pl-3 text-right">
                                        <button
                                            type="button"
                                            className="text-dourado-texto text-xs font-semibold whitespace-nowrap"
                                            onClick={() => aoLigar(item)}
                                        >
                                            Ligar a existente
                                        </button>
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
                {categoria?.grade.length ? (
                    <datalist id={`grade-${categoria.id}`}>
                        {categoria.grade.map((g) => (
                            <option key={g} value={g} />
                        ))}
                    </datalist>
                ) : null}
            </div>

            {Object.entries(errors)
                .filter(([k]) => k.startsWith('itens'))
                .map(([k, m]) => (
                    <p key={k} className="text-destructive text-sm">
                        {m}
                    </p>
                ))}

            <div className="flex flex-wrap items-center gap-3">
                <Button type="submit" disabled={processing || incluidos === 0}>
                    {processing && <LoaderCircle className="animate-spin" />}
                    Cadastrar produto {incluidos > 1 ? `com ${incluidos} variações` : ''}
                </Button>
                <span className="text-muted-foreground text-xs">O estoque só entra quando você confirmar a nota.</span>
            </div>
        </form>
    );
}

/* -------------------------------------------------------------------------- */
/* Agrupamento                                                                */
/* -------------------------------------------------------------------------- */

/** Itens sem produto agrupados pelo nome sugerido (os tamanhos/cores do mesmo modelo). */
export function useGrupos(itens: ItemNota[]) {
    return useMemo(() => {
        const grupos = new Map<string, ItemNota[]>();
        itens
            .filter((i) => !i.ignorado && i.destinos.length === 0)
            .forEach((i) => {
                const chave = normalizar(i.sugestao.nome);
                grupos.set(chave, [...(grupos.get(chave) ?? []), i]);
            });
        return [...grupos.values()];
    }, [itens]);
}
