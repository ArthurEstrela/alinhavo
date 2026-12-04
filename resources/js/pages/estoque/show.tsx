import { Campo, classeCampo } from '@/components/campo';
import { GradeEstoque, LegendaGrade, type VariacaoEstoque } from '@/components/grade-estoque';
import { AvisoSucesso, Cabecalho, Paginacao, type Paginado, Tabela, Td, Th, Vazio } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle, PackagePlus } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';
import { type ProdutoEstoque } from './index';

interface Movimento {
    id: number;
    quando: string;
    variacao: string;
    tipo: string;
    quantidade: number;
    saldo: number;
    motivo: string | null;
    usuario: string | null;
    entradaId: number | null;
}

function Ajuste({
    produto,
    variacao,
    motivos,
}: {
    produto: ProdutoEstoque;
    variacao: VariacaoEstoque | null;
    motivos: { valor: string; rotulo: string }[];
}) {
    const { data, setData, post, processing, errors, reset } = useForm({
        variacao_id: variacao?.id ?? null,
        quantidade: variacao ? String(variacao.quantidade) : '',
        motivo: 'contagem',
        observacao: '',
    });

    if (!variacao) {
        return (
            <div className="text-muted-foreground bg-card rounded-xl border border-dashed p-6 text-sm">
                Toque num tamanho da grade para ajustar a quantidade.
            </div>
        );
    }

    const contado = Number(data.quantidade);
    const diferenca = data.quantidade !== '' && Number.isInteger(contado) ? contado - variacao.quantidade : 0;

    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('estoque.ajustar', produto.id), { preserveScroll: true, onSuccess: () => reset('observacao') });
    };

    return (
        <form onSubmit={salvar} className="bg-card flex flex-col gap-4 rounded-xl border p-5">
            <div>
                <p className="text-dourado-texto text-xs font-semibold tracking-wider uppercase">Ajustar estoque</p>
                <p className="mt-1 text-lg font-semibold">{variacao.descricao}</p>
                <p className="text-muted-foreground text-sm">No sistema: {variacao.quantidade}</p>
            </div>

            <Campo id="quantidade" rotulo="Quantidade que tem de fato" erro={errors.quantidade}>
                <Input
                    id="quantidade"
                    type="number"
                    min={0}
                    inputMode="numeric"
                    className={`${classeCampo} font-mono text-lg`}
                    value={data.quantidade}
                    onChange={(e) => setData('quantidade', e.target.value)}
                    required
                    autoFocus
                />
            </Campo>

            {diferenca !== 0 && (
                <p className={`text-sm font-semibold ${diferenca > 0 ? 'text-[#22552f]' : 'text-[#8a2a1b]'}`}>
                    {diferenca > 0 ? `Vai somar ${diferenca}` : `Vai tirar ${-diferenca}`} {Math.abs(diferenca) === 1 ? 'peça' : 'peças'}
                </p>
            )}

            <Campo id="motivo" rotulo="Motivo" erro={errors.motivo}>
                <select
                    id="motivo"
                    className={`${classeCampo} bg-card rounded-md border px-3`}
                    value={data.motivo}
                    onChange={(e) => setData('motivo', e.target.value)}
                >
                    {motivos.map((m) => (
                        <option key={m.valor} value={m.valor}>
                            {m.rotulo}
                        </option>
                    ))}
                </select>
            </Campo>

            <Campo id="observacao" rotulo={data.motivo === 'outro' ? 'Explique o motivo' : 'Observação (opcional)'} erro={errors.observacao}>
                <Input
                    id="observacao"
                    className={classeCampo}
                    value={data.observacao}
                    onChange={(e) => setData('observacao', e.target.value)}
                    maxLength={200}
                    required={data.motivo === 'outro'}
                />
            </Campo>

            {errors.variacao_id && <p className="text-destructive text-sm">{errors.variacao_id}</p>}

            <Button type="submit" disabled={processing || diferenca === 0}>
                {processing && <LoaderCircle className="animate-spin" />} Salvar ajuste
            </Button>
        </form>
    );
}

export default function EstoqueShow({
    produto,
    movimentacoes,
    motivos,
}: {
    produto: ProdutoEstoque;
    movimentacoes: Paginado<Movimento>;
    motivos: { valor: string; rotulo: string }[];
}) {
    const { auth } = usePage<SharedData>().props;
    const admin = auth.user.eAdministrador;
    const [escolhida, setEscolhida] = useState<number | null>(null);
    const variacao = produto.variacoes.find((v) => v.id === escolhida) ?? null;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Estoque', href: '/estoque' },
                { title: produto.nome, href: '#' },
            ]}
        >
            <Head title={`Estoque · ${produto.nome}`} />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo={produto.nome}
                    subtitulo={
                        <>
                            <span className="font-mono">{produto.codigo}</span> · {produto.categoria} · {produto.total} peças · mínimo{' '}
                            {produto.minimo} por variação
                        </>
                    }
                    voltar={{ href: route('estoque.index'), rotulo: 'Estoque' }}
                >
                    {admin && (
                        <Button asChild variant="outline">
                            <Link href={route('entradas.create', { produto: produto.id })}>
                                <PackagePlus /> Dar entrada
                            </Link>
                        </Button>
                    )}
                </Cabecalho>

                <AvisoSucesso />

                <div className={`grid items-start gap-6 ${admin ? 'lg:grid-cols-[1fr_320px]' : ''}`}>
                    <section className="bg-card flex min-w-0 flex-col gap-4 rounded-xl border p-5">
                        <GradeEstoque
                            variacoes={produto.variacoes}
                            atributo1={produto.atributo1}
                            atributo2={produto.atributo2}
                            selecionada={escolhida}
                            aoEscolher={admin ? (v) => setEscolhida(v.id) : undefined}
                        />
                        <LegendaGrade />
                    </section>
                    {admin && <Ajuste key={`${variacao?.id}-${variacao?.quantidade}`} produto={produto} variacao={variacao} motivos={motivos} />}
                </div>

                <section className="flex flex-col gap-3">
                    <h2 className="font-serif text-2xl font-semibold">Histórico</h2>
                    {movimentacoes.data.length === 0 ? (
                        <Vazio mensagem="Nenhuma movimentação ainda. O histórico começa na primeira entrada." />
                    ) : (
                        <Tabela minimo={760}>
                            <thead>
                                <tr>
                                    <Th>Quando</Th>
                                    <Th>Variação</Th>
                                    <Th>Movimento</Th>
                                    <Th direita>Qtd.</Th>
                                    <Th direita>Saldo</Th>
                                    <Th>Por</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {movimentacoes.data.map((m) => (
                                    <tr key={m.id}>
                                        <Td className="text-muted-foreground whitespace-nowrap">{m.quando}</Td>
                                        <Td>{m.variacao}</Td>
                                        <Td>
                                            {m.entradaId && admin ? (
                                                <Link
                                                    href={route('entradas.show', m.entradaId)}
                                                    className="text-dourado-texto font-medium underline-offset-2 hover:underline"
                                                >
                                                    {m.tipo}
                                                </Link>
                                            ) : (
                                                <span className="font-medium">{m.tipo}</span>
                                            )}
                                            {m.motivo && <span className="text-muted-foreground block text-xs">{m.motivo}</span>}
                                        </Td>
                                        <Td direita className={`font-mono font-semibold ${m.quantidade > 0 ? 'text-[#22552f]' : 'text-[#8a2a1b]'}`}>
                                            {m.quantidade > 0 ? `+${m.quantidade}` : m.quantidade}
                                        </Td>
                                        <Td direita className="font-mono">
                                            {m.saldo}
                                        </Td>
                                        <Td className="text-muted-foreground">{m.usuario ?? '—'}</Td>
                                    </tr>
                                ))}
                            </tbody>
                        </Tabela>
                    )}
                    <Paginacao pagina={movimentacoes} />
                </section>
            </div>
        </AppLayout>
    );
}
