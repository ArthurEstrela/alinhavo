import { AvisoSucesso, Cabecalho, Paginacao, type Paginado, Tabela, Td, Th, Vazio } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { dinheiro } from '@/lib/formato';
import { rotuloSituacao } from '@/lib/situacao-nota';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Barcode, Clock, FileUp, LoaderCircle, RefreshCw, ScanBarcode, XCircle } from 'lucide-react';
import { useRef, useState } from 'react';

interface NotaLinha {
    id: number;
    numero: string;
    serie: string | null;
    emitidaEm: string | null;
    importadaEm: string;
    fornecedor: string;
    cnpj: string;
    valorTotal: number;
    itens: number;
    identificados: number;
    situacao: 'pendente' | 'confirmada' | 'descartada';
}

interface Consulta {
    id: number;
    chave: string;
    emitente: string;
    numero: string;
    situacao: 'aguardando' | 'erro';
    mensagem: string | null;
    tentativas: number;
    proximaTentativa: string | null;
    podeTentar: boolean;
    lidaEm: string;
}

interface SefazStatus {
    simulada: boolean;
    pronta: boolean;
    certificado: { validoAte: string; vencendo: boolean; vencido: boolean; diasParaVencer: number } | null;
}

/** RF21: leitor no código de barras do DANFE (44 números). Envia sozinho ao completar. */
function LerDanfe({ sefaz }: { sefaz: SefazStatus }) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [chave, setChave] = useState('');
    const [processing, setProcessing] = useState(false);

    const enviar = (valor: string) => {
        const digitos = valor.replace(/\D/g, '');
        if (digitos.length !== 44 || processing) return;
        router.post(
            route('sefaz.buscar'),
            { chave: digitos },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => {
                    setProcessing(false);
                    setChave('');
                },
            },
        );
    };

    const digitos = chave.replace(/\D/g, '').length;

    return (
        <div className="bg-card flex flex-col gap-3 rounded-xl border p-5">
            <div className="flex items-center gap-2">
                <ScanBarcode className="text-dourado-texto size-6" />
                <h2 className="font-semibold">Ler o código de barras do DANFE</h2>
            </div>
            {sefaz.pronta ? (
                <>
                    <p className="text-muted-foreground text-sm">
                        Passe o leitor no código de barras da nota impressa que veio com a mercadoria. O sistema baixa a nota na SEFAZ.
                        {sefaz.simulada && <b className="text-dourado-texto"> (SEFAZ simulada)</b>}
                    </p>
                    <div className="flex h-12 items-center gap-2 rounded-lg border bg-white px-3">
                        {processing ? (
                            <LoaderCircle className="text-dourado-texto size-5 animate-spin" />
                        ) : (
                            <Barcode className="text-muted-foreground size-5" />
                        )}
                        <Input
                            aria-label="Chave de acesso"
                            placeholder="Clique aqui e passe o leitor, ou digite os 44 números"
                            inputMode="numeric"
                            value={chave}
                            disabled={processing}
                            onChange={(e) => {
                                setChave(e.target.value);
                                if (e.target.value.replace(/\D/g, '').length === 44) enviar(e.target.value);
                            }}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    enviar(chave);
                                }
                            }}
                            className="h-auto border-0 bg-transparent p-0 font-mono shadow-none focus-visible:ring-0"
                        />
                        {digitos > 0 && digitos < 44 && <span className="text-muted-foreground text-xs whitespace-nowrap">{digitos}/44</span>}
                    </div>
                    {processing && <p className="text-dourado-texto text-sm font-medium">Consultando a SEFAZ…</p>}
                    {errors.chave && (
                        <p className="rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm font-medium text-[#8a2a1b]" role="alert">
                            {errors.chave}
                        </p>
                    )}
                    {sefaz.certificado?.vencendo && (
                        <p className="text-sm font-medium text-[#7a4b06]">
                            O certificado vence em {sefaz.certificado.diasParaVencer} dias ({sefaz.certificado.validoAte}).
                        </p>
                    )}
                </>
            ) : (
                <>
                    <p className="text-muted-foreground text-sm">
                        {sefaz.certificado?.vencido
                            ? `O certificado digital venceu em ${sefaz.certificado.validoAte}. Envie o renovado para voltar a buscar notas na SEFAZ.`
                            : 'Para baixar as notas na SEFAZ pelo código de barras, cadastre antes o certificado digital (e-CNPJ A1) da loja.'}
                    </p>
                    <Button asChild variant="outline" className="self-start">
                        <Link href={route('certificado.edit')}>Cadastrar certificado</Link>
                    </Button>
                </>
            )}
        </div>
    );
}

function ConsultasSefaz({ consultas }: { consultas: Consulta[] }) {
    if (consultas.length === 0) return null;

    return (
        <section className="flex flex-col gap-3">
            <h2 className="font-serif text-2xl font-semibold">Buscando na SEFAZ</h2>
            <ul className="bg-card divide-y rounded-xl border">
                {consultas.map((c) => (
                    <li key={c.id} className="flex flex-wrap items-start justify-between gap-3 px-4 py-3 text-sm">
                        <div className="flex min-w-0 items-start gap-3">
                            {c.situacao === 'erro' ? (
                                <XCircle className="mt-0.5 size-5 shrink-0 text-[#8a2a1b]" />
                            ) : (
                                <Clock className="text-dourado-texto mt-0.5 size-5 shrink-0" />
                            )}
                            <div className="min-w-0">
                                <p className="font-medium">
                                    Nota nº {c.numero} <span className="text-muted-foreground font-mono text-xs">· emitente {c.emitente}</span>
                                </p>
                                <p className="text-muted-foreground font-mono text-xs break-all">{c.chave}</p>
                                {c.mensagem && <p className={`mt-1 ${c.situacao === 'erro' ? 'text-[#8a2a1b]' : ''}`}>{c.mensagem}</p>}
                                <p className="text-muted-foreground mt-1 text-xs">
                                    Lida em {c.lidaEm} · {c.tentativas} {c.tentativas === 1 ? 'consulta' : 'consultas'}
                                    {c.situacao === 'aguardando' && c.proximaTentativa && ` · próxima ${c.proximaTentativa}`}
                                </p>
                            </div>
                        </div>
                        <div className="flex gap-2">
                            {c.podeTentar && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => router.post(route('sefaz.tentar', c.id), {}, { preserveScroll: true })}
                                >
                                    <RefreshCw /> Tentar agora
                                </Button>
                            )}
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() =>
                                    window.confirm('Parar de buscar esta nota?') &&
                                    router.delete(route('sefaz.destroy', c.id), { preserveScroll: true })
                                }
                            >
                                Remover
                            </Button>
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}

function EnviarXml() {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [processing, setProcessing] = useState(false);
    const [arrastando, setArrastando] = useState(false);
    const campo = useRef<HTMLInputElement>(null);

    const enviar = (arquivo: File | undefined) => {
        if (!arquivo) return;
        router.post(
            route('notas.store'),
            { arquivo },
            {
                forceFormData: true,
                onStart: () => setProcessing(true),
                onFinish: () => {
                    setProcessing(false);
                    if (campo.current) campo.current.value = '';
                },
            },
        );
    };

    return (
        <div className="flex flex-col gap-2">
            <label
                onDragOver={(e) => {
                    e.preventDefault();
                    setArrastando(true);
                }}
                onDragLeave={() => setArrastando(false)}
                onDrop={(e) => {
                    e.preventDefault();
                    setArrastando(false);
                    enviar(e.dataTransfer.files[0]);
                }}
                className={`flex cursor-pointer flex-col items-center gap-3 rounded-xl border-2 border-dashed px-6 py-10 text-center transition ${
                    arrastando ? 'border-dourado bg-dourado-claro' : 'bg-card hover:border-dourado'
                }`}
            >
                {processing ? <LoaderCircle className="text-dourado-texto size-8 animate-spin" /> : <FileUp className="text-dourado-texto size-8" />}
                <span className="font-semibold">{processing ? 'Lendo a nota…' : 'Arraste aqui o XML da nota do fornecedor'}</span>
                <span className="text-muted-foreground text-sm">
                    ou clique para escolher o arquivo .xml (o fornecedor manda junto com o boleto ou por e-mail)
                </span>
                <input
                    ref={campo}
                    type="file"
                    accept=".xml,text/xml,application/xml"
                    className="sr-only"
                    onChange={(e) => enviar(e.target.files?.[0])}
                    disabled={processing}
                />
            </label>
            {errors.arquivo && (
                <p className="rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm font-medium text-[#8a2a1b]" role="alert">
                    {errors.arquivo}
                </p>
            )}
        </div>
    );
}

export default function NotasIndex({
    notas,
    filtros,
    consultas,
    sefaz,
}: {
    notas: Paginado<NotaLinha>;
    filtros: { situacao: string | null };
    consultas: Consulta[];
    sefaz: SefazStatus;
}) {
    const abas = [
        { valor: null, rotulo: 'Todas' },
        { valor: 'pendente', rotulo: 'Aguardando conferência' },
        { valor: 'confirmada', rotulo: 'Entrada feita' },
    ];

    return (
        <AppLayout breadcrumbs={[{ title: 'Notas de entrada', href: '/notas' }]}>
            <Head title="Notas de entrada" />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo="Notas de entrada"
                    subtitulo="Leia o DANFE ou importe o XML: o sistema traz fornecedor, número, data e todos os itens."
                >
                    <Button asChild variant="outline">
                        <Link href={route('entradas.create')}>Entrada sem nota</Link>
                    </Button>
                </Cabecalho>

                <AvisoSucesso />
                <div className="grid items-start gap-4 lg:grid-cols-2">
                    <LerDanfe sefaz={sefaz} />
                    <EnviarXml />
                </div>
                <ConsultasSefaz consultas={consultas} />

                <div className="flex flex-wrap gap-2">
                    {abas.map((a) => (
                        <button
                            key={a.rotulo}
                            onClick={() =>
                                router.get(route('notas.index'), { situacao: a.valor ?? undefined }, { preserveState: true, replace: true })
                            }
                            className={`rounded-full border px-4 py-1.5 text-sm font-medium ${
                                filtros.situacao === a.valor ? 'bg-grafite border-grafite text-white' : 'bg-card'
                            }`}
                        >
                            {a.rotulo}
                        </button>
                    ))}
                </div>

                {notas.data.length === 0 ? (
                    <Vazio mensagem="Nenhuma nota importada ainda." />
                ) : (
                    <Tabela minimo={820}>
                        <thead>
                            <tr>
                                <Th>Nota</Th>
                                <Th>Fornecedor</Th>
                                <Th>Emissão</Th>
                                <Th direita>Valor</Th>
                                <Th>Itens reconhecidos</Th>
                                <Th>Situação</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {notas.data.map((n) => (
                                <tr key={n.id} className="hover:bg-muted/50">
                                    <Td>
                                        <Link href={route('notas.show', n.id)} className="text-dourado-texto font-semibold">
                                            nº {n.numero}
                                        </Link>
                                        {n.serie && <span className="text-muted-foreground text-xs"> · série {n.serie}</span>}
                                    </Td>
                                    <Td>
                                        {n.fornecedor}
                                        <span className="text-muted-foreground block font-mono text-xs">{n.cnpj}</span>
                                    </Td>
                                    <Td className="whitespace-nowrap">{n.emitidaEm ?? '—'}</Td>
                                    <Td direita className="font-mono">
                                        {dinheiro(n.valorTotal)}
                                    </Td>
                                    <Td>
                                        <span className="font-mono">
                                            {n.identificados}/{n.itens}
                                        </span>
                                    </Td>
                                    <Td>
                                        <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${rotuloSituacao[n.situacao].classe}`}>
                                            {rotuloSituacao[n.situacao].texto}
                                        </span>
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Tabela>
                )}
                <Paginacao pagina={notas} />
            </div>
        </AppLayout>
    );
}
