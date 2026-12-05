import { Campo, classeCampo } from '@/components/campo';
import { FotosProduto, type FotoTela } from '@/components/fotos-produto';
import InputError from '@/components/input-error';
import { Cabecalho } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { dinheiro, lerDinheiro, paraCampo, precoSugerido } from '@/lib/formato';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle, Plus, Sparkles, Trash2, X } from 'lucide-react';
import { type FormEventHandler, useMemo, useState } from 'react';
import { type Categoria } from '../categorias/index';

interface VariacaoExistente {
    id: number;
    valor1: string | null;
    valor2: string | null;
    ean: string | null;
    codigoInterno: string | null;
}

interface ProdutoEdicao {
    id: number;
    codigo: string;
    nome: string;
    categoriaId: number;
    fornecedorId: number | null;
    descricao: string | null;
    ncm: string | null;
    precoCusto: string;
    precoVenda: string;
    exibirNoSite: boolean;
    destaque: boolean;
    pesoGramas: number | null;
    fotos: FotoTela[];
    cores: string[];
    urlSite: string | null;
    estoqueMinimo: number | null;
    ativo: boolean;
    variacoes: VariacaoExistente[];
}

interface Props {
    produto: ProdutoEdicao | null;
    categorias: Categoria[];
    fornecedores: { id: number; nome: string }[];
    margemPadrao: number;
    estoqueMinimoPadrao: number;
}

const chave = (v1: string | null, v2: string | null) => `${(v1 ?? '').toLowerCase()}|${(v2 ?? '').toLowerCase()}`;
const unicos = (lista: (string | null)[]) => {
    const vistos = new Set<string>();
    return lista.filter((v): v is string => {
        if (!v || vistos.has(v.toLowerCase())) return false;
        vistos.add(v.toLowerCase());
        return true;
    });
};

/** Lista de valores livres (ex.: cores), digitados e confirmados com Enter. */
function ValoresLivres({ rotulo, valores, onChange }: { rotulo: string; valores: string[]; onChange: (v: string[]) => void }) {
    const [texto, setTexto] = useState('');
    const adicionar = () => {
        const novos = texto
            .split(',')
            .map((t) => t.trim())
            .filter(Boolean);
        if (novos.length) onChange(unicos([...valores, ...novos]));
        setTexto('');
    };

    return (
        <div className="flex min-h-11 flex-wrap items-center gap-2 rounded-lg border bg-white p-2">
            {valores.map((v) => (
                <span key={v} className="bg-grafite flex items-center gap-1 rounded-md py-1 pr-1 pl-2.5 text-sm font-semibold text-white">
                    {v}
                    <button
                        type="button"
                        aria-label={`Remover ${v}`}
                        onClick={() => onChange(valores.filter((x) => x !== v))}
                        className="rounded p-0.5 hover:bg-white/20"
                    >
                        <X className="size-3.5" />
                    </button>
                </span>
            ))}
            <input
                aria-label={`Adicionar ${rotulo.toLowerCase()}`}
                value={texto}
                onChange={(e) => setTexto(e.target.value)}
                onKeyDown={(e) => {
                    if (e.key === 'Enter' || e.key === ',') {
                        e.preventDefault();
                        adicionar();
                    }
                }}
                onBlur={adicionar}
                placeholder={valores.length ? 'Adicionar…' : `Digite ${rotulo.toLowerCase()} e tecle Enter`}
                className="min-w-44 flex-1 bg-transparent px-1 text-sm outline-none"
            />
        </div>
    );
}

export default function ProdutoForm({ produto, categorias, fornecedores, margemPadrao, estoqueMinimoPadrao }: Props) {
    const editando = produto !== null;

    const form = useForm({
        nome: produto?.nome ?? '',
        categoria_id: produto?.categoriaId ?? categorias[0]?.id ?? 0,
        fornecedor_id: produto?.fornecedorId ?? (null as number | null),
        descricao: produto?.descricao ?? '',
        ncm: produto?.ncm ?? '',
        preco_custo: paraCampo(produto?.precoCusto),
        preco_venda: paraCampo(produto?.precoVenda),
        exibir_no_site: produto?.exibirNoSite ?? true,
        destaque: produto?.destaque ?? false,
        peso_gramas: produto?.pesoGramas ? String(produto.pesoGramas) : '',
        estoque_minimo: produto?.estoqueMinimo != null ? String(produto.estoqueMinimo) : '',
    });
    const { data, setData, processing, errors } = form;
    const errosVariacoes = errors as Record<string, string>;

    const categoria = categorias.find((c) => c.id === Number(data.categoria_id));

    // Grade de variações ---------------------------------------------------------
    const existentes = produto?.variacoes ?? [];
    const [valores1, setValores1] = useState<string[]>(unicos(existentes.map((v) => v.valor1)));
    const [valores2, setValores2] = useState<string[]>(unicos(existentes.map((v) => v.valor2)));
    const [removidas, setRemovidas] = useState<Set<string>>(() => {
        const atuais = new Set(existentes.map((v) => chave(v.valor1, v.valor2)));
        const fora = new Set<string>();
        unicos(existentes.map((v) => v.valor1)).forEach((a) =>
            unicos(existentes.map((v) => v.valor2)).forEach((b) => !atuais.has(chave(a, b)) && fora.add(chave(a, b))),
        );
        return fora;
    });
    const [eans, setEans] = useState<Record<string, string>>(() =>
        Object.fromEntries(existentes.map((v) => [chave(v.valor1, v.valor2), v.ean ?? ''])),
    );

    const linhas = useMemo(() => {
        const lista1: (string | null)[] = categoria?.atributo1 && valores1.length ? valores1 : [null];
        const lista2: (string | null)[] = categoria?.atributo2 && valores2.length ? valores2 : [null];
        return lista1
            .flatMap((a) => lista2.map((b) => ({ valor1: a, valor2: b, chave: chave(a, b) })))
            .filter((l) => !removidas.has(l.chave))
            .map((l) => {
                const anterior = existentes.find((v) => chave(v.valor1, v.valor2) === l.chave);
                return { ...l, id: anterior?.id ?? null, codigoInterno: anterior?.codigoInterno ?? null };
            });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [categoria, valores1, valores2, removidas]);

    const alternarGrade = (valor: string) => {
        const ordem = categoria?.grade ?? [];
        setValores1((atual) =>
            atual.includes(valor) ? atual.filter((v) => v !== valor) : [...atual, valor].sort((a, b) => ordem.indexOf(a) - ordem.indexOf(b)),
        );
    };

    // Preço ----------------------------------------------------------------------
    const custo = lerDinheiro(data.preco_custo);
    const venda = lerDinheiro(data.preco_venda);
    const sugerido = precoSugerido(custo, margemPadrao);
    const margemReal = custo > 0 && venda > 0 ? Math.round(((venda - custo) / custo) * 100) : null;

    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            variacoes: linhas.map((l) => ({ id: l.id, valor1: l.valor1, valor2: l.valor2, ean: eans[l.chave] || null })),
        }));
        if (editando) form.put(route('produtos.update', produto.id));
        else form.post(route('produtos.store'));
    };

    const classeSelect = 'h-11 w-full rounded-md border bg-white px-3 text-sm';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Produtos', href: '/produtos' },
                { title: editando ? produto.codigo : 'Novo', href: '#' },
            ]}
        >
            <Head title={editando ? `Editar ${produto.nome}` : 'Novo produto'} />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo={editando ? 'Editar produto' : 'Novo produto'}
                    subtitulo={editando ? `Código interno ${produto.codigo}` : 'O código interno é gerado ao salvar.'}
                    voltar={{ href: route('produtos.index'), rotulo: 'Produtos' }}
                />

                {categorias.length === 0 ? (
                    <div className="bg-card rounded-xl border p-6 text-sm">
                        Cadastre uma categoria antes do primeiro produto.{' '}
                        <Link href={route('categorias.create')} className="text-dourado-texto font-semibold underline">
                            Criar categoria
                        </Link>
                    </div>
                ) : (
                    <form onSubmit={salvar} className="flex max-w-5xl flex-col gap-6">
                        <section className="bg-card grid gap-5 rounded-xl border p-6 md:grid-cols-2">
                            <h2 className="text-base font-semibold md:col-span-2">Dados do produto</h2>
                            <Campo id="nome" rotulo="Nome" erro={errors.nome} className="md:col-span-2">
                                <Input
                                    id="nome"
                                    className={classeCampo}
                                    value={data.nome}
                                    onChange={(e) => setData('nome', e.target.value)}
                                    placeholder="Ex.: Camiseta básica algodão"
                                    required
                                    autoFocus
                                />
                            </Campo>
                            <Campo id="categoria_id" rotulo="Categoria" erro={errors.categoria_id}>
                                <select
                                    id="categoria_id"
                                    className={classeSelect}
                                    value={data.categoria_id}
                                    onChange={(e) => setData('categoria_id', Number(e.target.value))}
                                >
                                    {categorias.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.nome}
                                        </option>
                                    ))}
                                </select>
                            </Campo>
                            <Campo id="fornecedor_id" rotulo="Fornecedor" erro={errors.fornecedor_id}>
                                <select
                                    id="fornecedor_id"
                                    className={classeSelect}
                                    value={data.fornecedor_id ?? ''}
                                    onChange={(e) => setData('fornecedor_id', e.target.value ? Number(e.target.value) : null)}
                                >
                                    <option value="">Sem fornecedor</option>
                                    {fornecedores.map((f) => (
                                        <option key={f.id} value={f.id}>
                                            {f.nome}
                                        </option>
                                    ))}
                                </select>
                            </Campo>
                            <Campo id="ncm" rotulo="NCM" erro={errors.ncm} ajuda="8 dígitos. Vem da nota do fornecedor; usado na NFC-e.">
                                <Input
                                    id="ncm"
                                    className={`${classeCampo} font-mono`}
                                    value={data.ncm}
                                    onChange={(e) => setData('ncm', e.target.value.replace(/[^\d.]/g, '').slice(0, 10))}
                                    inputMode="numeric"
                                    placeholder="6109.10.00"
                                />
                            </Campo>
                            <Campo id="descricao" rotulo="Descrição (opcional)" erro={errors.descricao}>
                                <textarea
                                    id="descricao"
                                    rows={2}
                                    className="rounded-md border bg-white px-3 py-2 text-sm"
                                    value={data.descricao}
                                    onChange={(e) => setData('descricao', e.target.value)}
                                />
                            </Campo>
                        </section>

                        <section className="bg-card grid gap-5 rounded-xl border p-6 md:grid-cols-3">
                            <h2 className="text-base font-semibold md:col-span-3">Preço</h2>
                            <Campo id="preco_custo" rotulo="Preço de custo" erro={errors.preco_custo}>
                                <Input
                                    id="preco_custo"
                                    className={`${classeCampo} text-right`}
                                    value={data.preco_custo}
                                    onChange={(e) => setData('preco_custo', e.target.value)}
                                    inputMode="decimal"
                                    placeholder="0,00"
                                />
                            </Campo>
                            <Campo
                                id="preco_venda"
                                rotulo="Preço de venda"
                                erro={errors.preco_venda}
                                ajuda={margemReal !== null ? `Margem sobre o custo: ${margemReal}%` : undefined}
                            >
                                <Input
                                    id="preco_venda"
                                    className={`${classeCampo} text-right text-base font-semibold`}
                                    value={data.preco_venda}
                                    onChange={(e) => setData('preco_venda', e.target.value)}
                                    inputMode="decimal"
                                    placeholder="0,00"
                                    required
                                />
                            </Campo>
                            <div className="grid content-start gap-2">
                                <span className="text-sm font-medium">Sugestão (margem {margemPadrao}%)</span>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="h-11 justify-start"
                                    disabled={!(sugerido > 0)}
                                    onClick={() => setData('preco_venda', paraCampo(sugerido))}
                                >
                                    <Sparkles className="text-dourado-texto" /> {sugerido > 0 ? `Usar ${dinheiro(sugerido)}` : 'Informe o custo'}
                                </Button>
                            </div>
                        </section>

                        <section className="bg-card flex flex-col gap-5 rounded-xl border p-6">
                            <div className="flex flex-col gap-1">
                                <h2 className="text-base font-semibold">Variações e códigos de barras</h2>
                                <p className="text-muted-foreground text-sm">
                                    {categoria?.atributo1 || categoria?.atributo2
                                        ? `Marque ${[categoria?.atributo1, categoria?.atributo2].filter(Boolean).join(' e ').toLowerCase()}. Cada combinação vira uma variação com estoque e etiqueta próprios.`
                                        : 'Esta categoria não tem variações: o produto terá uma variação única.'}
                                </p>
                            </div>

                            {categoria?.atributo1 && (
                                <div className="grid gap-2">
                                    <span className="text-sm font-medium">{categoria.atributo1}</span>
                                    {categoria.grade.length ? (
                                        <div className="flex flex-wrap gap-2" role="group" aria-label={categoria.atributo1}>
                                            {categoria.grade.map((g) => {
                                                const marcado = valores1.includes(g);
                                                return (
                                                    <button
                                                        key={g}
                                                        type="button"
                                                        aria-pressed={marcado}
                                                        onClick={() => alternarGrade(g)}
                                                        className={`h-11 min-w-12 rounded-lg border px-3 text-sm font-semibold ${marcado ? 'bg-grafite border-grafite text-white' : 'bg-white'}`}
                                                    >
                                                        {g}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    ) : (
                                        <ValoresLivres rotulo={categoria.atributo1} valores={valores1} onChange={setValores1} />
                                    )}
                                </div>
                            )}

                            {categoria?.atributo2 && (
                                <div className="grid gap-2">
                                    <span className="text-sm font-medium">{categoria.atributo2}</span>
                                    <ValoresLivres rotulo={categoria.atributo2} valores={valores2} onChange={setValores2} />
                                </div>
                            )}

                            <InputError message={errosVariacoes.variacoes} />

                            <div className="relative overflow-x-auto rounded-lg border">
                                <table className="w-full min-w-[560px] text-sm">
                                    <thead>
                                        <tr className="text-muted-foreground border-b text-left text-xs">
                                            <th className="px-3 py-2 font-semibold">Variação</th>
                                            <th className="px-3 py-2 font-semibold">Código de barras do fabricante (EAN)</th>
                                            <th className="px-3 py-2 font-semibold">Código interno</th>
                                            <th className="px-3 py-2">
                                                <span className="sr-only">Remover</span>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {linhas.map((l, i) => (
                                            <tr key={l.chave} className="border-b last:border-0">
                                                <td className="px-3 py-2 font-semibold">
                                                    {[l.valor1, l.valor2].filter(Boolean).join(' · ') || 'Única'}
                                                </td>
                                                <td className="px-3 py-2">
                                                    <Input
                                                        aria-label={`Código de barras de ${[l.valor1, l.valor2].filter(Boolean).join(' ') || 'variação única'}`}
                                                        className="h-9 bg-white font-mono"
                                                        value={eans[l.chave] ?? ''}
                                                        onChange={(e) =>
                                                            setEans({ ...eans, [l.chave]: e.target.value.replace(/\D/g, '').slice(0, 14) })
                                                        }
                                                        inputMode="numeric"
                                                        placeholder="Leia com o leitor ou deixe em branco"
                                                    />
                                                    <InputError message={errosVariacoes[`variacoes.${i}.ean`]} />
                                                </td>
                                                <td className="text-muted-foreground px-3 py-2 font-mono text-xs">
                                                    {l.codigoInterno ?? 'gerado ao salvar'}
                                                </td>
                                                <td className="px-3 py-2 text-right">
                                                    {linhas.length > 1 && (
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            aria-label="Remover variação"
                                                            onClick={() => setRemovidas(new Set([...removidas, l.chave]))}
                                                        >
                                                            <Trash2 className="text-destructive" />
                                                        </Button>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            {removidas.size > 0 && (
                                <button
                                    type="button"
                                    onClick={() => setRemovidas(new Set())}
                                    className="text-dourado-texto flex items-center gap-1 self-start text-sm font-semibold"
                                >
                                    <Plus className="size-4" /> Mostrar as {removidas.size} combinações removidas
                                </button>
                            )}
                        </section>

                        <div className="bg-card flex flex-wrap items-center gap-3 rounded-xl border p-4 text-sm">
                            <label htmlFor="estoque_minimo" className="font-semibold">
                                Estoque mínimo por variação
                            </label>
                            <Input
                                id="estoque_minimo"
                                type="number"
                                min={0}
                                inputMode="numeric"
                                className="h-10 w-24 bg-white text-center font-mono"
                                value={data.estoque_minimo}
                                placeholder={String(estoqueMinimoPadrao)}
                                onChange={(e) => setData('estoque_minimo', e.target.value)}
                            />
                            <span className="text-muted-foreground">
                                Em branco usa o padrão da loja ({estoqueMinimoPadrao}). Abaixo disso o tamanho aparece em alerta.
                            </span>
                            {errors.estoque_minimo && <p className="text-destructive w-full text-sm">{errors.estoque_minimo}</p>}
                        </div>

                        <label className="bg-card flex items-center gap-3 rounded-xl border p-4 text-sm">
                            <input
                                type="checkbox"
                                checked={data.exibir_no_site}
                                onChange={(e) => setData('exibir_no_site', e.target.checked)}
                                className="size-4 accent-[#1c1b19]"
                            />
                            <span>
                                <b>Exibir no site</b> <span className="text-muted-foreground">(quando a loja virtual estiver no ar)</span>
                            </span>
                        </label>
                        {data.exibir_no_site && (
                            <label className="bg-card -mt-3 flex items-center gap-3 rounded-xl border p-4 text-sm">
                                <input
                                    type="checkbox"
                                    checked={data.destaque}
                                    onChange={(e) => setData('destaque', e.target.checked)}
                                    className="size-4 accent-[#1c1b19]"
                                />
                                <span>
                                    <b>Destaque</b> <span className="text-muted-foreground">(aparece primeiro na página inicial do site)</span>
                                </span>
                            </label>
                        )}
                        {data.exibir_no_site && (
                            <div className="bg-card -mt-3 flex flex-wrap items-center gap-3 rounded-xl border p-4 text-sm">
                                <label htmlFor="peso_gramas" className="font-semibold">
                                    Peso para o frete (g)
                                </label>
                                <Input
                                    id="peso_gramas"
                                    type="number"
                                    min={1}
                                    className="h-10 w-28 bg-white"
                                    value={data.peso_gramas}
                                    placeholder="padrão"
                                    onChange={(e) => setData('peso_gramas', e.target.value)}
                                />
                                <span className="text-muted-foreground">Em branco usa o peso padrão da loja (Site › Pagamento e entrega).</span>
                                {errors.peso_gramas && <p className="text-destructive w-full text-sm">{errors.peso_gramas}</p>}
                            </div>
                        )}

                        <div className="flex gap-3">
                            <Button type="submit" className="h-11" disabled={processing}>
                                {processing && <LoaderCircle className="animate-spin" />}
                                {editando ? 'Salvar alterações' : 'Cadastrar produto'}
                            </Button>
                            <Button asChild variant="outline" className="h-11">
                                <Link href={route('produtos.index')}>Cancelar</Link>
                            </Button>
                        </div>
                    </form>
                )}
                {produto && (
                    <>
                        <FotosProduto produtoId={produto.id} fotos={produto.fotos} cores={produto.cores} />
                        {produto.urlSite && (
                            <a href={produto.urlSite} target="_blank" rel="noopener" className="text-dourado-texto text-sm font-semibold">
                                Ver no site →
                            </a>
                        )}
                    </>
                )}
            </div>
        </AppLayout>
    );
}
