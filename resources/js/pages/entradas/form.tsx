import { BuscaProduto, type ProdutoBusca } from '@/components/busca-produto';
import { Campo, classeCampo } from '@/components/campo';
import { Cabecalho } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { dinheiro, lerDinheiro, paraCampo } from '@/lib/formato';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle, X } from 'lucide-react';
import { type FormEventHandler, useMemo, useState } from 'react';

interface Bloco {
    produto: ProdutoBusca;
    custo: string;
    quantidades: Record<number, string>;
}

function novoBloco(p: ProdutoBusca): Bloco {
    return { produto: p, custo: paraCampo(p.custo), quantidades: {} };
}

export default function EntradaForm({
    fornecedores,
    produtoInicial,
}: {
    fornecedores: { id: number; nome: string }[];
    produtoInicial: ProdutoBusca | null;
}) {
    const [blocos, setBlocos] = useState<Bloco[]>(produtoInicial ? [novoBloco(produtoInicial)] : []);
    const { data, setData, post, processing, errors, transform } = useForm({
        fornecedor_id: '' as string,
        observacao: '',
    });

    const adicionar = (p: ProdutoBusca) => setBlocos((atual) => (atual.some((b) => b.produto.id === p.id) ? atual : [...atual, novoBloco(p)]));
    const mudar = (id: number, f: (b: Bloco) => Bloco) => setBlocos((atual) => atual.map((b) => (b.produto.id === id ? f(b) : b)));

    const itens = useMemo(
        () =>
            blocos.flatMap((b) =>
                b.produto.variacoes
                    .filter((v) => Number(b.quantidades[v.id]) > 0)
                    .map((v) => ({ variacao_id: v.id, quantidade: Number(b.quantidades[v.id]), custo_unitario: b.custo || null })),
            ),
        [blocos],
    );
    const pecas = itens.reduce((s, i) => s + i.quantidade, 0);
    const valor = blocos.reduce(
        (s, b) => s + (lerDinheiro(b.custo) || 0) * b.produto.variacoes.reduce((t, v) => t + (Number(b.quantidades[v.id]) || 0), 0),
        0,
    );
    const erros = Object.entries(errors).filter(([k]) => k.startsWith('itens'));

    transform((d) => ({ ...d, fornecedor_id: d.fornecedor_id || null, itens }));

    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('entradas.store'));
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Entradas', href: '/entradas' },
                { title: 'Nova', href: '#' },
            ]}
        >
            <Head title="Entrada manual" />
            <form onSubmit={salvar} className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo="Entrada manual"
                    subtitulo="Para mercadoria sem XML da nota. Informe quantas peças chegaram de cada tamanho e cor."
                    voltar={{ href: route('entradas.index'), rotulo: 'Entradas' }}
                />

                <div className="bg-card grid max-w-4xl gap-5 rounded-xl border p-6 sm:grid-cols-2">
                    <Campo id="fornecedor_id" rotulo="Fornecedor (opcional)" erro={errors.fornecedor_id}>
                        <select
                            id="fornecedor_id"
                            className={`${classeCampo} bg-card rounded-md border px-3`}
                            value={data.fornecedor_id}
                            onChange={(e) => setData('fornecedor_id', e.target.value)}
                        >
                            <option value="">Sem fornecedor</option>
                            {fornecedores.map((f) => (
                                <option key={f.id} value={f.id}>
                                    {f.nome}
                                </option>
                            ))}
                        </select>
                    </Campo>
                    <Campo id="observacao" rotulo="Observação (opcional)" erro={errors.observacao}>
                        <Input
                            id="observacao"
                            className={classeCampo}
                            value={data.observacao}
                            onChange={(e) => setData('observacao', e.target.value)}
                            placeholder="Ex.: compra na feira de Goiânia"
                            maxLength={500}
                        />
                    </Campo>
                </div>

                <div className="flex max-w-4xl flex-col gap-4">
                    <BuscaProduto aoEscolher={adicionar} />

                    {blocos.length === 0 && (
                        <div className="text-muted-foreground rounded-xl border border-dashed p-8 text-center text-sm">
                            Busque os produtos que chegaram.
                        </div>
                    )}

                    {blocos.map((b) => (
                        <section key={b.produto.id} className="bg-card flex flex-col gap-4 rounded-xl border p-5">
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <p className="font-semibold">{b.produto.nome}</p>
                                    <p className="text-muted-foreground font-mono text-xs">{b.produto.codigo}</p>
                                </div>
                                <button
                                    type="button"
                                    aria-label={`Tirar ${b.produto.nome}`}
                                    className="text-muted-foreground hover:text-foreground"
                                    onClick={() => setBlocos((atual) => atual.filter((x) => x.produto.id !== b.produto.id))}
                                >
                                    <X className="size-5" />
                                </button>
                            </div>
                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 md:grid-cols-6">
                                {b.produto.variacoes.map((v) => (
                                    <label key={v.id} className="flex flex-col gap-1">
                                        <span className="truncate text-xs font-medium" title={v.descricao}>
                                            {v.descricao}
                                        </span>
                                        <Input
                                            type="number"
                                            min={0}
                                            inputMode="numeric"
                                            className="h-10 bg-white text-center font-mono"
                                            placeholder="0"
                                            value={b.quantidades[v.id] ?? ''}
                                            onChange={(e) =>
                                                mudar(b.produto.id, (x) => ({ ...x, quantidades: { ...x.quantidades, [v.id]: e.target.value } }))
                                            }
                                        />
                                        <span className="text-muted-foreground text-[11px]">tem {v.quantidade}</span>
                                    </label>
                                ))}
                            </div>
                            <div className="flex items-center gap-3">
                                <label htmlFor={`custo-${b.produto.id}`} className="text-sm font-medium">
                                    Custo por peça
                                </label>
                                <Input
                                    id={`custo-${b.produto.id}`}
                                    inputMode="decimal"
                                    className="h-10 w-32 bg-white font-mono"
                                    value={b.custo}
                                    onChange={(e) => mudar(b.produto.id, (x) => ({ ...x, custo: e.target.value }))}
                                    placeholder="0,00"
                                />
                            </div>
                        </section>
                    ))}

                    {erros.length > 0 && (
                        <ul className="text-destructive list-disc pl-5 text-sm">
                            {[...new Set(erros.map(([, m]) => m))].map((m) => (
                                <li key={m}>{m}</li>
                            ))}
                        </ul>
                    )}
                </div>

                <div className="bg-card sticky bottom-0 flex max-w-4xl flex-wrap items-center justify-between gap-4 rounded-xl border p-4 shadow-sm">
                    <p className="text-sm">
                        <b className="font-serif text-2xl">{pecas}</b> {pecas === 1 ? 'peça' : 'peças'}
                        {valor > 0 && <span className="text-muted-foreground"> · {dinheiro(valor)} em custo</span>}
                    </p>
                    <Button type="submit" size="lg" disabled={processing || pecas === 0}>
                        {processing && <LoaderCircle className="animate-spin" />} Dar entrada no estoque
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
