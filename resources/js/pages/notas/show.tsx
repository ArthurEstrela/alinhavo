import { type CategoriaTela, DialogoLigar, GrupoNovoProduto, type ItemNota, LeitorConferencia, useGrupos } from '@/components/conferencia';
import { AvisoSucesso, Cabecalho, Tabela, Td, Th } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { dinheiro, lerDinheiro, paraCampo, precoSugerido } from '@/lib/formato';
import { rotuloSituacao } from '@/lib/situacao-nota';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, LoaderCircle, Undo2 } from 'lucide-react';
import { type ReactNode, useMemo, useState } from 'react';

interface ProdutoNota {
    id: number;
    codigo: string;
    nome: string;
    precoVenda: number;
    precoCusto: number;
}

interface Nota {
    id: number;
    numero: string;
    serie: string | null;
    chave: string;
    emitidaEm: string | null;
    importadaEm: string;
    importadaPor: string;
    conferidaEm: string | null;
    conferidaPor: string | null;
    emitenteNome: string;
    emitenteCnpj: string;
    fornecedorCadastrado: boolean;
    cadastrarFornecedorUrl: string | null;
    valorTotal: number;
    situacao: 'pendente' | 'confirmada' | 'descartada';
    entradaId: number | null;
    itens: ItemNota[];
    produtos: ProdutoNota[];
}

const qtd = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 4 });
const visita = { preserveScroll: true, preserveState: true } as const;

function Secao({ titulo, n, ajuda, children }: { titulo: string; n?: number; ajuda?: ReactNode; children: ReactNode }) {
    return (
        <section className="flex flex-col gap-3">
            <div>
                <h2 className="font-serif text-2xl font-semibold">
                    {titulo}
                    {n !== undefined && <span className="text-muted-foreground ml-2 font-sans text-base font-normal">({n})</span>}
                </h2>
                {ajuda && <p className="text-muted-foreground text-sm">{ajuda}</p>}
            </div>
            {children}
        </section>
    );
}

function DescricaoItem({ item }: { item: ItemNota }) {
    return (
        <>
            <span className="font-medium">
                <span className="text-muted-foreground font-mono text-xs">{item.numero}.</span> {item.descricao}
            </span>
            <span className="text-muted-foreground block font-mono text-xs">
                {item.codigoFornecedor} · {item.ean ?? 'sem código de barras'} · {qtd.format(item.quantidade)} {item.unidade} ×{' '}
                {dinheiro(item.valorUnitario)}
                {item.lote && ` · lote ${item.lote}`}
                {item.validade && ` · val. ${item.validade}`}
            </span>
        </>
    );
}

export default function NotaShow({ nota, categorias, margemPadrao }: { nota: Nota; categorias: CategoriaTela[]; margemPadrao: number }) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const pendente = nota.situacao === 'pendente';
    const situacao = rotuloSituacao[nota.situacao];

    const [ligando, setLigando] = useState<ItemNota | null>(null);
    const [quantidades, setQuantidades] = useState<Record<number, string>>({});
    const [precos, setPrecos] = useState<Record<number, string>>({});
    const [contado, setContado] = useState<Record<number, number>>({});
    const [atualizarCusto, setAtualizarCusto] = useState(true);
    const [confirmando, setConfirmando] = useState(false);

    const grupos = useGrupos(nota.itens);
    const ligados = nota.itens.filter((i) => !i.ignorado && i.destinos.length > 0);
    const fora = nota.itens.filter((i) => i.ignorado);
    const faltam = grupos.reduce((s, g) => s + g.length, 0);
    const lendo = Object.keys(contado).length > 0;

    const qtdDestino = (id: number, original: number) => (quantidades[id] !== undefined ? Number(quantidades[id]) || 0 : original);
    const pecasEntrando = ligados.flatMap((i) => i.destinos).reduce((s, d) => s + qtdDestino(d.id, d.quantidade), 0);

    // Custo por peça de cada produto nesta nota, com as quantidades conferidas.
    const custoNota = useMemo(() => {
        const acc: Record<number, { valor: number; pecas: number }> = {};
        ligados.forEach((i) => {
            const pecas = i.destinos.reduce((s, d) => s + qtdDestino(d.id, d.quantidade), 0);
            if (pecas === 0) return;
            i.destinos.forEach((d) => {
                const q = qtdDestino(d.id, d.quantidade);
                acc[d.produtoId] ??= { valor: 0, pecas: 0 };
                acc[d.produtoId].valor += (i.valorTotal / pecas) * q;
                acc[d.produtoId].pecas += q;
            });
        });
        return Object.fromEntries(Object.entries(acc).map(([id, c]) => [id, c.pecas ? c.valor / c.pecas : 0]));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [nota.itens, quantidades]);

    const produtosEntrando = nota.produtos.filter((p) => custoNota[p.id] !== undefined);
    const precoDe = (p: ProdutoNota) => precos[p.id] ?? paraCampo(p.precoVenda > 0 ? p.precoVenda : precoSugerido(custoNota[p.id], margemPadrao));
    const semPreco = produtosEntrando.filter((p) => !(lerDinheiro(precoDe(p)) > 0));

    const ignorar = (item: ItemNota, valor: boolean) => router.patch(route('notas.itens.ignorar', [nota.id, item.id]), { ignorado: valor }, visita);

    const usarContagem = () => {
        if (!window.confirm('Trocar as quantidades pelas peças lidas? Tamanho sem nenhuma leitura fica com 0 e não entra.')) return;
        const novas: Record<number, string> = {};
        ligados.flatMap((i) => i.destinos).forEach((d) => (novas[d.id] = String(contado[d.id] ?? 0)));
        setQuantidades(novas);
    };

    const confirmar = () => {
        if (!window.confirm(`Dar entrada de ${pecasEntrando} peças no estoque? Depois disso a nota não pode mais ser alterada.`)) return;
        router.post(
            route('notas.confirmar', nota.id),
            {
                quantidades: ligados.flatMap((i) => i.destinos).map((d) => ({ destino_id: d.id, quantidade: qtdDestino(d.id, d.quantidade) })),
                precos: produtosEntrando.map((p) => ({ produto_id: p.id, preco_venda: precoDe(p) })),
                atualizar_custo: atualizarCusto,
            },
            { ...visita, onStart: () => setConfirmando(true), onFinish: () => setConfirmando(false) },
        );
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Notas de entrada', href: '/notas' },
                { title: `nº ${nota.numero}`, href: '#' },
            ]}
        >
            <Head title={`Nota nº ${nota.numero}`} />
            <div className="flex flex-1 flex-col gap-6 p-6 pb-28 md:p-8 md:pb-28">
                <Cabecalho
                    titulo={pendente ? `Conferir nota nº ${nota.numero}` : `Nota nº ${nota.numero}`}
                    subtitulo={nota.emitenteNome}
                    voltar={{ href: route('notas.index'), rotulo: 'Notas de entrada' }}
                >
                    <span className={`self-center rounded-full px-3 py-1.5 text-xs font-semibold ${situacao.classe}`}>{situacao.texto}</span>
                    {pendente && (
                        <Button
                            variant="outline"
                            onClick={() =>
                                window.confirm('Descartar esta nota? O estoque não muda e ela sai da lista de pendentes.') &&
                                router.post(route('notas.descartar', nota.id), {}, visita)
                            }
                        >
                            Descartar nota
                        </Button>
                    )}
                    {nota.situacao === 'descartada' && (
                        <Button variant="outline" onClick={() => router.post(route('notas.reabrir', nota.id), {}, visita)}>
                            <Undo2 /> Voltar para conferência
                        </Button>
                    )}
                </Cabecalho>

                <AvisoSucesso />
                {errors.conferencia && (
                    <p className="rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm font-medium text-[#8a2a1b]" role="alert">
                        {errors.conferencia}
                    </p>
                )}

                {nota.situacao === 'confirmada' && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-[#e3efe5] px-4 py-3 text-sm text-[#22552f]">
                        <span className="flex items-center gap-2 font-medium">
                            <CheckCircle2 className="size-4" /> Conferida em {nota.conferidaEm} por {nota.conferidaPor}. O estoque já entrou.
                        </span>
                        {nota.entradaId && (
                            <Link href={route('entradas.show', nota.entradaId)} className="font-semibold underline">
                                Ver a entrada
                            </Link>
                        )}
                    </div>
                )}

                {pendente && !nota.fornecedorCadastrado && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-[#fbefd9] px-4 py-3 text-sm text-[#7a4b06]">
                        <span className="flex items-center gap-2">
                            <AlertTriangle className="size-4 shrink-0" />
                            <span>
                                <b>{nota.emitenteNome}</b> ainda não está nos fornecedores. Ele é cadastrado sozinho ao confirmar.
                            </span>
                        </span>
                        {nota.cadastrarFornecedorUrl && (
                            <Link href={nota.cadastrarFornecedorUrl} className="font-semibold underline">
                                Cadastrar agora com telefone e e-mail
                            </Link>
                        )}
                    </div>
                )}

                <dl className="bg-card grid gap-x-8 gap-y-4 rounded-xl border p-5 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <dt className="text-muted-foreground text-xs">Fornecedor</dt>
                        <dd className="font-medium">{nota.emitenteNome}</dd>
                        <dd className="text-muted-foreground font-mono text-xs">{nota.emitenteCnpj}</dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground text-xs">Emissão</dt>
                        <dd className="font-medium">{nota.emitidaEm ?? '—'}</dd>
                        {nota.serie && <dd className="text-muted-foreground text-xs">Série {nota.serie}</dd>}
                    </div>
                    <div>
                        <dt className="text-muted-foreground text-xs">Valor da nota</dt>
                        <dd className="font-serif text-2xl font-semibold">{dinheiro(nota.valorTotal)}</dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground text-xs">Itens</dt>
                        <dd className="font-medium">
                            {nota.itens.length} itens · {qtd.format(nota.itens.reduce((s, i) => s + i.quantidade, 0))} peças
                        </dd>
                    </div>
                    <div className="sm:col-span-2 lg:col-span-4">
                        <dt className="text-muted-foreground text-xs">Chave de acesso</dt>
                        <dd className="font-mono text-xs break-all">{nota.chave}</dd>
                        <dd className="text-muted-foreground mt-1 text-xs">
                            Importada em {nota.importadaEm} por {nota.importadaPor}
                        </dd>
                    </div>
                </dl>

                {pendente ? (
                    <>
                        {grupos.length > 0 && (
                            <Secao
                                titulo="Produtos novos"
                                n={faltam}
                                ajuda="Itens que a loja ainda não tem. Os tamanhos e cores do mesmo modelo já vêm juntos; confira e cadastre, ou ligue a um produto que já existe."
                            >
                                {grupos.map((g) => (
                                    <GrupoNovoProduto
                                        key={g.map((i) => i.id).join('-')}
                                        notaId={nota.id}
                                        itens={g}
                                        categorias={categorias}
                                        margem={margemPadrao}
                                        aoLigar={setLigando}
                                    />
                                ))}
                            </Secao>
                        )}

                        {ligados.length > 0 && (
                            <Secao
                                titulo="Itens ligados"
                                n={ligados.length}
                                ajuda="Confira as quantidades: se chegou menos (ou mais) do que a nota diz, corrija aqui."
                            >
                                <LeitorConferencia itens={nota.itens} contado={contado} setContado={setContado} aoUsarContagem={usarContagem} />
                                <Tabela minimo={880}>
                                    <thead>
                                        <tr>
                                            <Th>Item na nota</Th>
                                            <Th>Vai para</Th>
                                            {lendo && <Th direita>Lidas</Th>}
                                            <Th direita>Quantidade</Th>
                                            <Th />
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {ligados.map((item) =>
                                            item.destinos.map((d, j) => {
                                                const q = qtdDestino(d.id, d.quantidade);
                                                const lidas = contado[d.id] ?? 0;
                                                return (
                                                    <tr key={d.id} className={j > 0 ? '' : 'border-t'}>
                                                        {j === 0 && (
                                                            <Td className="align-top" rowSpan={item.destinos.length}>
                                                                <DescricaoItem item={item} />
                                                            </Td>
                                                        )}
                                                        <Td>
                                                            <span className="font-medium">{d.produto}</span>
                                                            <span className="text-muted-foreground block text-xs">
                                                                <span className="font-mono">{d.codigo}</span> · {d.variacao}
                                                            </span>
                                                        </Td>
                                                        {lendo && (
                                                            <Td
                                                                direita
                                                                className={`font-mono font-semibold ${lidas === q ? 'text-[#22552f]' : lidas > q ? 'text-[#8a2a1b]' : 'text-[#7a4b06]'}`}
                                                            >
                                                                {lidas}
                                                            </Td>
                                                        )}
                                                        <Td direita>
                                                            <Input
                                                                type="number"
                                                                min={0}
                                                                aria-label={`Quantidade de ${d.produto} ${d.variacao}`}
                                                                className={`ml-auto h-9 w-20 bg-white text-center font-mono ${q !== d.quantidade ? 'border-dourado' : ''}`}
                                                                value={quantidades[d.id] ?? String(d.quantidade)}
                                                                onChange={(e) => setQuantidades((s) => ({ ...s, [d.id]: e.target.value }))}
                                                            />
                                                        </Td>
                                                        {j === 0 && (
                                                            <Td className="text-right align-top whitespace-nowrap" rowSpan={item.destinos.length}>
                                                                <button
                                                                    type="button"
                                                                    className="text-dourado-texto mr-3 text-xs font-semibold"
                                                                    onClick={() => setLigando(item)}
                                                                >
                                                                    Trocar
                                                                </button>
                                                                <button
                                                                    type="button"
                                                                    className="text-muted-foreground text-xs font-semibold"
                                                                    onClick={() => ignorar(item, true)}
                                                                >
                                                                    Tirar
                                                                </button>
                                                            </Td>
                                                        )}
                                                    </tr>
                                                );
                                            }),
                                        )}
                                    </tbody>
                                </Tabela>
                            </Secao>
                        )}

                        {fora.length > 0 && (
                            <Secao
                                titulo="Fora da entrada"
                                n={fora.length}
                                ajuda="Estes itens não vão para o estoque (brinde, peça que não veio, devolução)."
                            >
                                <ul className="bg-card divide-y rounded-xl border">
                                    {fora.map((item) => (
                                        <li key={item.id} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm opacity-70">
                                            <span>
                                                <DescricaoItem item={item} />
                                            </span>
                                            <Button size="sm" variant="outline" onClick={() => ignorar(item, false)}>
                                                <Undo2 /> Voltar para a entrada
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            </Secao>
                        )}

                        {grupos.length > 0 && (
                            <p className="text-muted-foreground text-sm">
                                Algum item novo não deve entrar?{' '}
                                {grupos.flat().map((i, k) => (
                                    <span key={i.id}>
                                        {k > 0 && ' · '}
                                        <button type="button" className="text-dourado-texto font-semibold" onClick={() => ignorar(i, true)}>
                                            tirar o item {i.numero}
                                        </button>
                                    </span>
                                ))}
                            </p>
                        )}

                        {produtosEntrando.length > 0 && (
                            <Secao
                                titulo="Preços de venda"
                                ajuda="O único campo obrigatório. A sugestão usa o custo desta nota e a margem padrão da loja."
                            >
                                <Tabela minimo={720}>
                                    <thead>
                                        <tr>
                                            <Th>Produto</Th>
                                            <Th direita>Custo atual</Th>
                                            <Th direita>Custo nesta nota</Th>
                                            <Th direita>Sugerido</Th>
                                            <Th direita>Preço de venda</Th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {produtosEntrando.map((p) => {
                                            const custo = custoNota[p.id];
                                            const sugerido = precoSugerido(custo, margemPadrao);
                                            const subiu = p.precoCusto > 0 && custo > p.precoCusto + 0.004;
                                            return (
                                                <tr key={p.id}>
                                                    <Td>
                                                        <span className="text-muted-foreground font-mono text-xs">{p.codigo}</span> {p.nome}
                                                    </Td>
                                                    <Td direita className="text-muted-foreground font-mono">
                                                        {dinheiro(p.precoCusto)}
                                                    </Td>
                                                    <Td direita className={`font-mono ${subiu ? 'font-semibold text-[#8a2a1b]' : ''}`}>
                                                        {dinheiro(custo)}
                                                        {subiu && <span className="block text-xs font-normal">custo subiu</span>}
                                                    </Td>
                                                    <Td direita>
                                                        <button
                                                            type="button"
                                                            className="text-dourado-texto font-mono font-semibold"
                                                            title="Usar a sugestão"
                                                            onClick={() => setPrecos((s) => ({ ...s, [p.id]: paraCampo(sugerido) }))}
                                                        >
                                                            {dinheiro(sugerido)}
                                                        </button>
                                                    </Td>
                                                    <Td direita>
                                                        <Input
                                                            inputMode="decimal"
                                                            aria-label={`Preço de venda de ${p.nome}`}
                                                            className={`ml-auto h-9 w-28 bg-white text-right font-mono ${lerDinheiro(precoDe(p)) > 0 ? '' : 'border-destructive'}`}
                                                            value={precoDe(p)}
                                                            onChange={(e) => setPrecos((s) => ({ ...s, [p.id]: e.target.value }))}
                                                        />
                                                    </Td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </Tabela>
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={atualizarCusto}
                                        onChange={(e) => setAtualizarCusto(e.target.checked)}
                                        className="size-4 accent-[#1c1b19]"
                                    />
                                    Atualizar o custo dos produtos com o valor desta nota
                                </label>
                            </Secao>
                        )}

                        <div className="bg-card fixed right-4 bottom-4 left-4 z-20 flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4 shadow-lg md:left-[calc(var(--sidebar-width)+1rem)]">
                            <p className="text-sm">
                                <b className="font-serif text-2xl">{pecasEntrando}</b> peças vão entrar
                                {faltam > 0 && (
                                    <span className="font-semibold text-[#7a4b06]">
                                        {' '}
                                        · {faltam === 1 ? 'falta 1 item' : `faltam ${faltam} itens`}
                                    </span>
                                )}
                                {faltam === 0 && semPreco.length > 0 && (
                                    <span className="font-semibold text-[#7a4b06]"> · falta preço em {semPreco.length}</span>
                                )}
                            </p>
                            <Button size="lg" onClick={confirmar} disabled={confirmando || faltam > 0 || semPreco.length > 0 || pecasEntrando === 0}>
                                {confirmando && <LoaderCircle className="animate-spin" />} Confirmar entrada no estoque
                            </Button>
                        </div>
                    </>
                ) : (
                    <Tabela minimo={820}>
                        <thead>
                            <tr>
                                <Th>Item na nota</Th>
                                <Th>Entrou como</Th>
                                <Th direita>Total</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {nota.itens.map((i) => (
                                <tr key={i.id} className={i.ignorado ? 'opacity-60' : ''}>
                                    <Td>
                                        <DescricaoItem item={i} />
                                    </Td>
                                    <Td>
                                        {i.ignorado ? (
                                            <span className="text-muted-foreground text-xs">Fora da entrada</span>
                                        ) : i.destinos.length === 0 ? (
                                            <span className="text-muted-foreground text-xs">—</span>
                                        ) : (
                                            i.destinos.map((d) => (
                                                <span key={d.id} className="block">
                                                    <Link href={route('estoque.show', d.produtoId)} className="font-medium hover:underline">
                                                        {d.produto}
                                                    </Link>{' '}
                                                    <span className="text-muted-foreground text-xs">
                                                        {d.variacao} · {d.quantidade} {d.quantidade === 1 ? 'peça' : 'peças'}
                                                    </span>
                                                </span>
                                            ))
                                        )}
                                    </Td>
                                    <Td direita className="font-mono">
                                        {dinheiro(i.valorTotal)}
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Tabela>
                )}

                <DialogoLigar notaId={nota.id} item={ligando} aoFechar={() => setLigando(null)} />
            </div>
        </AppLayout>
    );
}
