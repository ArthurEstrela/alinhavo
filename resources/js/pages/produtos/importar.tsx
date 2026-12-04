import { Cabecalho, Tabela, Td, Th } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { dinheiro } from '@/lib/formato';
import { type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Download, FileSpreadsheet, LoaderCircle } from 'lucide-react';
import { useState } from 'react';

interface Linha {
    linha: number;
    nome: string;
    categoria: string;
    tamanho: string | null;
    cor: string | null;
    ean: string;
    custo: string | null;
    preco: string;
    quantidade: number;
}

interface Conferencia {
    erros: string[];
    resumo: { linhas: number; produtos: number; variacoes: number; pecas: number; categoriasNovas: number };
    categoriasNovas: string[];
    amostra: Linha[];
}

const explicacao: Record<string, string> = {
    nome: 'Nome do produto (igual em todas as linhas do mesmo modelo)',
    categoria: 'Ex.: Feminino › Calças. Se não existir, é criada',
    tamanho: 'P, M, 38… (vazio se não tiver)',
    cor: 'Preta, Azul… (vazio se não tiver)',
    codigo_barras: 'EAN da etiqueta do fabricante (opcional)',
    custo: 'Quanto a loja pagou (opcional)',
    preco_venda: 'Obrigatório',
    quantidade: 'Quantas peças tem hoje (contagem)',
    ncm: '8 dígitos (opcional)',
    fornecedor_cnpj: 'Opcional',
};

export default function Importar({
    arquivo,
    nomeArquivo,
    conferencia,
    colunas,
}: {
    arquivo: string | null;
    nomeArquivo: string | null;
    conferencia: Conferencia | null;
    colunas: string[];
}) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [enviando, setEnviando] = useState(false);

    const enviar = (f: File | undefined) => {
        if (!f) return;
        router.post(
            route('importacao.conferir'),
            { planilha: f },
            { forceFormData: true, onStart: () => setEnviando(true), onFinish: () => setEnviando(false) },
        );
    };

    const importar = () =>
        router.post(route('importacao.importar'), { arquivo }, { onStart: () => setEnviando(true), onFinish: () => setEnviando(false) });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Produtos', href: '/produtos' },
                { title: 'Importar planilha', href: '#' },
            ]}
        >
            <Head title="Importar planilha" />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo="Importar planilha"
                    subtitulo="Para a implantação: cadastra os produtos, tamanhos e cores e já dá entrada no estoque contado."
                    voltar={{ href: route('produtos.index'), rotulo: 'Produtos' }}
                >
                    <Button asChild variant="outline">
                        <a href={route('importacao.modelo')}>
                            <Download /> Baixar modelo
                        </a>
                    </Button>
                </Cabecalho>

                {errors.planilha && <p className="rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm font-medium text-[#8a2a1b]">{errors.planilha}</p>}

                <div className="grid items-start gap-6 lg:grid-cols-[1fr_380px]">
                    <label className="bg-card hover:border-dourado flex cursor-pointer flex-col items-center gap-3 rounded-xl border-2 border-dashed px-6 py-10 text-center">
                        {enviando ? (
                            <LoaderCircle className="text-dourado-texto size-8 animate-spin" />
                        ) : (
                            <FileSpreadsheet className="text-dourado-texto size-8" />
                        )}
                        <span className="font-semibold">
                            {nomeArquivo ? `Enviar outra planilha (atual: ${nomeArquivo})` : 'Escolha a planilha (.csv)'}
                        </span>
                        <span className="text-muted-foreground text-sm">
                            No Excel: Arquivo › Salvar como › CSV (separado por ponto e vírgula). Uma linha por tamanho/cor.
                        </span>
                        <input
                            type="file"
                            accept=".csv,text/csv"
                            className="sr-only"
                            onChange={(e) => enviar(e.target.files?.[0])}
                            disabled={enviando}
                        />
                    </label>
                    <div className="bg-card rounded-xl border p-5 text-sm">
                        <p className="mb-2 font-semibold">Colunas</p>
                        <ul className="flex flex-col gap-1">
                            {colunas.map((c) => (
                                <li key={c}>
                                    <code className="font-mono text-xs">{c}</code> <span className="text-muted-foreground">— {explicacao[c]}</span>
                                </li>
                            ))}
                        </ul>
                    </div>
                </div>

                {conferencia && (
                    <section className="flex flex-col gap-4">
                        <h2 className="font-serif text-2xl font-semibold">Conferência</h2>
                        {conferencia.erros.length > 0 ? (
                            <div className="flex flex-col gap-2 rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm text-[#8a2a1b]">
                                <p className="flex items-center gap-2 font-semibold">
                                    <AlertTriangle className="size-4" /> {conferencia.erros.length}{' '}
                                    {conferencia.erros.length === 1 ? 'problema' : 'problemas'}. Corrija na planilha e envie de novo; nada foi
                                    gravado.
                                </p>
                                <ul className="list-disc pl-5">
                                    {conferencia.erros.slice(0, 30).map((e) => (
                                        <li key={e}>{e}</li>
                                    ))}
                                </ul>
                                {conferencia.erros.length > 30 && <p>… e mais {conferencia.erros.length - 30}.</p>}
                            </div>
                        ) : (
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-[#e3efe5] px-4 py-3 text-sm text-[#22552f]">
                                <span className="flex items-center gap-2 font-medium">
                                    <CheckCircle2 className="size-4" /> Tudo certo: {conferencia.resumo.produtos} produtos,{' '}
                                    {conferencia.resumo.variacoes} tamanhos/cores e {conferencia.resumo.pecas} peças.
                                    {conferencia.categoriasNovas.length > 0 && ` Categorias novas: ${conferencia.categoriasNovas.join(', ')}.`}
                                </span>
                                <Button onClick={importar} disabled={enviando}>
                                    {enviando && <LoaderCircle className="animate-spin" />} Importar
                                </Button>
                            </div>
                        )}

                        {conferencia.amostra.length > 0 && (
                            <>
                                <p className="text-muted-foreground text-sm">Primeiras linhas, como o sistema entendeu:</p>
                                <Tabela minimo={820}>
                                    <thead>
                                        <tr>
                                            <Th>Linha</Th>
                                            <Th>Produto</Th>
                                            <Th>Categoria</Th>
                                            <Th>Tamanho · cor</Th>
                                            <Th>Código</Th>
                                            <Th direita>Custo</Th>
                                            <Th direita>Venda</Th>
                                            <Th direita>Qtd.</Th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {conferencia.amostra.map((l) => (
                                            <tr key={l.linha}>
                                                <Td className="text-muted-foreground font-mono">{l.linha}</Td>
                                                <Td>{l.nome}</Td>
                                                <Td>{l.categoria}</Td>
                                                <Td>{[l.tamanho, l.cor].filter(Boolean).join(' · ') || '—'}</Td>
                                                <Td className="font-mono text-xs">{l.ean || '—'}</Td>
                                                <Td direita className="font-mono">
                                                    {l.custo !== null ? dinheiro(l.custo) : '—'}
                                                </Td>
                                                <Td direita className="font-mono">
                                                    {dinheiro(l.preco)}
                                                </Td>
                                                <Td direita className="font-mono">
                                                    {l.quantidade}
                                                </Td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </Tabela>
                            </>
                        )}
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
