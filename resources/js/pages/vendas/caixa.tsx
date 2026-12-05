import { Campo, classeCampo } from '@/components/campo';
import { AbrirCaixa, BarraCaixa, type CaixaAberto } from '@/components/controle-caixa';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { dinheiro, lerDinheiro, mascaraCpf, mascaraTelefone, paraCampo } from '@/lib/formato';
import { type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { Banknote, Barcode, CreditCard, LoaderCircle, Minus, Plus, QrCode, Search, Ticket, Trash2, UserRound, Wallet, X } from 'lucide-react';
import { type FormEventHandler, useCallback, useEffect, useMemo, useRef, useState } from 'react';

interface Peca {
    variacaoId: number;
    produtoId: number;
    codigo: string;
    produto: string;
    variacao: string;
    preco: number;
    estoque: number;
}

interface Linha extends Peca {
    quantidade: number;
}

interface Cliente {
    id: number;
    nome: string;
    cpf: string;
    telefone?: string;
}

type Forma = 'dinheiro' | 'pix' | 'debito' | 'credito' | 'vale';

interface Pagamento {
    forma: Forma;
    valor: string;
    recebido: string;
    parcelas: number;
    vale?: string;
    infoVale?: string;
}

interface Props {
    formas: { valor: Forma; rotulo: string }[];
    vendedores: { id: number; nome: string }[];
    descontoMaximo: number;
    parcelasMaximas: number;
    /** false: loja sem controle de caixa; null: caixa fechado. */
    caixa: CaixaAberto | null | false;
}

const GUARDADO = 'alinhavo-caixa';
const icones: Record<Forma, typeof Banknote> = { dinheiro: Banknote, pix: QrCode, debito: Wallet, credito: CreditCard, vale: Ticket };
const centavos = (v: number) => Math.round(v * 100);

function lerGuardado(): { linhas: Linha[]; cliente: Cliente | null } {
    try {
        const bruto = sessionStorage.getItem(GUARDADO);
        return bruto ? JSON.parse(bruto) : { linhas: [], cliente: null };
    } catch {
        return { linhas: [], cliente: null };
    }
}

/* -------------------------------------------------------------------------- */

function ClienteVenda({ cliente, setCliente }: { cliente: Cliente | null; setCliente: (c: Cliente | null) => void }) {
    const { flash } = usePage<SharedData & { flash: { clienteCriado?: Cliente } }>().props;
    const [busca, setBusca] = useState('');
    const [lista, setLista] = useState<Cliente[]>([]);
    const [novo, setNovo] = useState(false);

    useEffect(() => {
        if (flash?.clienteCriado) {
            setCliente(flash.clienteCriado);
            setNovo(false);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [flash?.clienteCriado]);

    useEffect(() => {
        if (busca.trim().length < 2) {
            setLista([]);
            return;
        }
        const controle = new AbortController();
        const id = setTimeout(() => {
            fetch(route('vendas.clientes', { busca: busca.trim() }), { signal: controle.signal, headers: { Accept: 'application/json' } })
                .then((r) => r.json())
                .then(setLista)
                .catch(() => {});
        }, 250);
        return () => {
            clearTimeout(id);
            controle.abort();
        };
    }, [busca]);

    if (cliente) {
        return (
            <div className="flex items-center justify-between gap-2 rounded-lg border bg-white px-3 py-2">
                <span className="flex min-w-0 items-center gap-2 text-sm">
                    <UserRound className="text-dourado-texto size-4 shrink-0" />
                    <span className="truncate">
                        <b>{cliente.nome}</b> <span className="text-muted-foreground font-mono text-xs">{cliente.cpf}</span>
                    </span>
                </span>
                <button type="button" aria-label="Tirar cliente" onClick={() => setCliente(null)} className="text-muted-foreground">
                    <X className="size-4" />
                </button>
            </div>
        );
    }

    return (
        <div className="relative flex flex-col gap-1">
            <div className="flex gap-2">
                <div className="flex h-10 min-w-0 flex-1 items-center gap-2 rounded-lg border bg-white px-3">
                    <Search className="text-muted-foreground size-4 shrink-0" />
                    <Input
                        aria-label="Buscar cliente"
                        placeholder="Cliente: nome ou CPF (opcional)"
                        value={busca}
                        onChange={(e) => setBusca(e.target.value)}
                        className="h-auto border-0 bg-transparent p-0 shadow-none focus-visible:ring-0"
                    />
                </div>
                <Button type="button" variant="outline" className="h-10" onClick={() => setNovo(true)}>
                    <Plus /> Novo
                </Button>
            </div>
            {lista.length > 0 && (
                <ul className="bg-card absolute top-11 z-20 w-full overflow-hidden rounded-lg border shadow-lg">
                    {lista.map((c) => (
                        <li key={c.id}>
                            <button
                                type="button"
                                className="hover:bg-muted flex w-full justify-between gap-2 px-3 py-2 text-left text-sm"
                                onClick={() => {
                                    setCliente(c);
                                    setBusca('');
                                    setLista([]);
                                }}
                            >
                                <span>{c.nome}</span>
                                <span className="text-muted-foreground font-mono text-xs">{c.cpf}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <NovoCliente
                aberto={novo}
                fechar={() => setNovo(false)}
                nomeInicial={/\d/.test(busca) ? '' : busca}
                cpfInicial={/\d/.test(busca) ? busca : ''}
            />
        </div>
    );
}

function NovoCliente({ aberto, fechar, nomeInicial, cpfInicial }: { aberto: boolean; fechar: () => void; nomeInicial: string; cpfInicial: string }) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [dados, setDados] = useState({ nome: '', cpf: '', telefone: '', email: '' });
    const [enviando, setEnviando] = useState(false);

    useEffect(() => {
        if (aberto) setDados({ nome: nomeInicial, cpf: mascaraCpf(cpfInicial), telefone: '', email: '' });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [aberto]);

    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        router.post(
            route('clientes.store'),
            { ...dados, caixa: true },
            {
                preserveState: true,
                preserveScroll: true,
                onStart: () => setEnviando(true),
                onFinish: () => setEnviando(false),
            },
        );
    };

    return (
        <Dialog open={aberto} onOpenChange={(a) => !a && fechar()}>
            <DialogContent>
                <form onSubmit={salvar} className="flex flex-col gap-4">
                    <DialogHeader>
                        <DialogTitle>Cadastrar cliente</DialogTitle>
                        <DialogDescription>O cadastro serve para a loja e para o site.</DialogDescription>
                    </DialogHeader>
                    <Campo id="novo-nome" rotulo="Nome" erro={errors.nome}>
                        <Input
                            id="novo-nome"
                            className={classeCampo}
                            value={dados.nome}
                            onChange={(e) => setDados({ ...dados, nome: e.target.value })}
                            required
                            autoFocus
                        />
                    </Campo>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Campo id="novo-cpf" rotulo="CPF" erro={errors.cpf}>
                            <Input
                                id="novo-cpf"
                                className={`${classeCampo} font-mono`}
                                value={dados.cpf}
                                onChange={(e) => setDados({ ...dados, cpf: mascaraCpf(e.target.value) })}
                                required
                            />
                        </Campo>
                        <Campo id="novo-telefone" rotulo="Telefone (WhatsApp)" erro={errors.telefone}>
                            <Input
                                id="novo-telefone"
                                className={classeCampo}
                                value={dados.telefone}
                                onChange={(e) => setDados({ ...dados, telefone: mascaraTelefone(e.target.value) })}
                                required
                            />
                        </Campo>
                    </div>
                    <Campo id="novo-email" rotulo="E-mail (opcional)" erro={errors.email}>
                        <Input
                            id="novo-email"
                            type="email"
                            className={classeCampo}
                            value={dados.email}
                            onChange={(e) => setDados({ ...dados, email: e.target.value })}
                        />
                    </Campo>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={fechar}>
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={enviando}>
                            {enviando && <LoaderCircle className="animate-spin" />} Cadastrar e usar na venda
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/* -------------------------------------------------------------------------- */

function Receber({
    aberto,
    fechar,
    total,
    formas,
    parcelasMaximas,
    finalizar,
    enviando,
    erro,
}: {
    aberto: boolean;
    fechar: () => void;
    total: number;
    formas: Props['formas'];
    parcelasMaximas: number;
    finalizar: (p: Pagamento[]) => void;
    enviando: boolean;
    erro?: string;
}) {
    const [pagamentos, setPagamentos] = useState<Pagamento[]>([]);

    useEffect(() => {
        if (aberto) setPagamentos([]);
    }, [aberto]);

    const pago = pagamentos.reduce((s, p) => s + centavos(lerDinheiro(p.valor) || 0), 0);
    const falta = centavos(total) - pago;
    const troco = pagamentos
        .filter((p) => p.forma === 'dinheiro')
        .reduce((s, p) => s + Math.max(0, centavos(lerDinheiro(p.recebido) || 0) - centavos(lerDinheiro(p.valor) || 0)), 0);
    const recebidoCurto = pagamentos.some((p) => p.forma === 'dinheiro' && p.recebido !== '' && lerDinheiro(p.recebido) < lerDinheiro(p.valor));

    const adicionar = (forma: Forma) =>
        setPagamentos((l) => [...l, { forma, valor: forma === 'vale' ? '' : paraCampo(Math.max(0, falta) / 100), recebido: '', parcelas: 1 }]);
    const mudar = (i: number, m: Partial<Pagamento>) => setPagamentos((l) => l.map((p, j) => (j === i ? { ...p, ...m } : p)));

    // Vale-troca: confere o código e já usa o que der (até o que falta pagar).
    const conferirVale = async (i: number) => {
        const p = pagamentos[i];
        const r = await fetch(route('vendas.vale', { codigo: p.vale ?? '' }), { headers: { Accept: 'application/json' } });
        const v = await r.json();
        if (!r.ok) return mudar(i, { infoVale: v.erro ?? 'Vale não encontrado.' });
        if (v.situacao !== 'ativo') return mudar(i, { infoVale: `Vale ${v.situacao === 'usado' ? 'sem saldo' : v.situacao}.` });
        const outros = pagamentos.reduce((s, q, j) => (j === i ? s : s + centavos(lerDinheiro(q.valor) || 0)), 0);
        const usar = Math.min(centavos(v.saldo), Math.max(0, centavos(total) - outros));
        mudar(i, {
            vale: v.codigo,
            valor: paraCampo(usar / 100),
            infoVale: `Saldo ${dinheiro(v.saldo)} · vale até ${v.validade}${v.cliente ? ` · ${v.cliente}` : ''}`,
        });
    };

    return (
        <Dialog open={aberto} onOpenChange={(a) => !a && fechar()}>
            <DialogContent className="sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Receber {dinheiro(total)}</DialogTitle>
                    <DialogDescription>Escolha a forma. Dá para dividir em mais de uma (ex.: parte no Pix, parte no cartão).</DialogDescription>
                </DialogHeader>

                <div className="grid grid-cols-3 gap-2 sm:grid-cols-5">
                    {formas.map((f) => {
                        const Icone = icones[f.valor];
                        return (
                            <Button
                                key={f.valor}
                                type="button"
                                variant="outline"
                                className="h-16 flex-col gap-1"
                                onClick={() => adicionar(f.valor)}
                                disabled={falta <= 0}
                            >
                                <Icone className="size-5" />
                                <span className="text-xs">{f.rotulo.replace('Cartão de ', '')}</span>
                            </Button>
                        );
                    })}
                </div>

                {pagamentos.map((p, i) => (
                    <div key={i} className="bg-muted/60 flex flex-wrap items-end gap-3 rounded-lg p-3">
                        <span className="w-full text-sm font-semibold">{formas.find((f) => f.valor === p.forma)?.rotulo}</span>
                        {p.forma === 'vale' && (
                            <label className="flex flex-col gap-1 text-xs">
                                Código do vale
                                <span className="flex gap-1">
                                    <Input
                                        className="h-10 w-32 bg-white font-mono uppercase"
                                        value={p.vale ?? ''}
                                        autoFocus
                                        onChange={(e) => mudar(i, { vale: e.target.value.toUpperCase(), infoVale: undefined })}
                                        onKeyDown={(e) => {
                                            if (e.key === 'Enter') {
                                                e.preventDefault();
                                                conferirVale(i);
                                            }
                                        }}
                                    />
                                    <Button type="button" variant="outline" className="h-10" onClick={() => conferirVale(i)}>
                                        Conferir
                                    </Button>
                                </span>
                            </label>
                        )}
                        <label className="flex flex-col gap-1 text-xs">
                            Valor
                            <Input
                                inputMode="decimal"
                                className="h-10 w-28 bg-white font-mono"
                                value={p.valor}
                                onChange={(e) => mudar(i, { valor: e.target.value })}
                                autoFocus={p.forma !== 'dinheiro' && p.forma !== 'vale'}
                            />
                        </label>
                        {p.infoVale && <span className="w-full text-xs">{p.infoVale}</span>}
                        {p.forma === 'dinheiro' && (
                            <label className="flex flex-col gap-1 text-xs">
                                Recebido
                                <Input
                                    inputMode="decimal"
                                    className="h-10 w-28 bg-white font-mono"
                                    placeholder={p.valor}
                                    value={p.recebido}
                                    onChange={(e) => mudar(i, { recebido: e.target.value })}
                                    autoFocus
                                />
                            </label>
                        )}
                        {p.forma === 'credito' && (
                            <label className="flex flex-col gap-1 text-xs">
                                Parcelas
                                <select
                                    className="h-10 rounded-md border bg-white px-2"
                                    value={p.parcelas}
                                    onChange={(e) => mudar(i, { parcelas: Number(e.target.value) })}
                                >
                                    {Array.from({ length: parcelasMaximas }, (_, k) => k + 1).map((n) => (
                                        <option key={n} value={n}>
                                            {n}x {n > 1 ? `de ${dinheiro(lerDinheiro(p.valor) / n || 0)}` : 'à vista'}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        <button
                            type="button"
                            aria-label="Tirar pagamento"
                            className="text-muted-foreground ml-auto p-2"
                            onClick={() => setPagamentos((l) => l.filter((_, j) => j !== i))}
                        >
                            <Trash2 className="size-4" />
                        </button>
                    </div>
                ))}

                <div className="flex flex-col gap-1 rounded-lg border p-3 text-sm">
                    <div className="flex justify-between">
                        <span>Total</span> <b className="font-mono">{dinheiro(total)}</b>
                    </div>
                    <div className="flex justify-between">
                        <span>Pago</span> <span className="font-mono">{dinheiro(pago / 100)}</span>
                    </div>
                    {falta > 0 && (
                        <div className="flex justify-between font-semibold text-[#7a4b06]">
                            <span>Falta</span> <span className="font-mono">{dinheiro(falta / 100)}</span>
                        </div>
                    )}
                    {falta < 0 && (
                        <div className="flex justify-between font-semibold text-[#8a2a1b]">
                            <span>Passou do total</span> <span className="font-mono">{dinheiro(-falta / 100)}</span>
                        </div>
                    )}
                    {troco > 0 && (
                        <div className="flex items-baseline justify-between text-[#22552f]">
                            <span className="font-semibold">Troco</span> <b className="font-serif text-3xl">{dinheiro(troco / 100)}</b>
                        </div>
                    )}
                </div>

                {erro && (
                    <p className="rounded-lg bg-[#f6e1dc] px-3 py-2 text-sm font-medium text-[#8a2a1b]" role="alert">
                        {erro}
                    </p>
                )}

                <DialogFooter>
                    <Button type="button" variant="outline" onClick={fechar}>
                        Voltar
                    </Button>
                    <Button
                        type="button"
                        size="lg"
                        disabled={enviando || recebidoCurto || (falta !== 0 && total > 0)}
                        onClick={() => finalizar(pagamentos)}
                    >
                        {enviando && <LoaderCircle className="animate-spin" />} Finalizar venda
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/* -------------------------------------------------------------------------- */

export default function PaginaCaixa(props: Props) {
    if (props.caixa === null) {
        return (
            <AppLayout breadcrumbs={[{ title: 'Caixa', href: '/caixa' }]}>
                <Head title="Abrir o caixa" />
                <AbrirCaixa />
            </AppLayout>
        );
    }
    return <Caixa {...props} />;
}

function Caixa({ formas, vendedores, descontoMaximo, parcelasMaximas, caixa }: Props) {
    const { auth, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const inicial = useMemo(lerGuardado, []);
    const [linhas, setLinhas] = useState<Linha[]>(inicial.linhas);
    const [cliente, setCliente] = useState<Cliente | null>(inicial.cliente);
    const [vendedor, setVendedor] = useState(auth.user.id);
    const [termo, setTermo] = useState('');
    const [resultados, setResultados] = useState<Peca[]>([]);
    const [aviso, setAviso] = useState<string | null>(null);
    const [buscando, setBuscando] = useState(false);
    const [desconto, setDesconto] = useState('');
    const [tipoDesconto, setTipoDesconto] = useState<'reais' | 'porcento'>('reais');
    const [recebendo, setRecebendo] = useState(false);
    const [enviando, setEnviando] = useState(false);
    const leitor = useRef<HTMLInputElement>(null);

    const focar = useCallback(() => setTimeout(() => leitor.current?.focus(), 0), []);

    useEffect(() => {
        try {
            sessionStorage.setItem(GUARDADO, JSON.stringify({ linhas, cliente }));
        } catch {
            /* sem armazenamento: a venda só não sobrevive a um recarregar */
        }
    }, [linhas, cliente]);

    const subtotal = linhas.reduce((s, l) => s + centavos(l.preco) * l.quantidade, 0);
    const valorDesconto = (() => {
        const n = lerDinheiro(desconto);
        if (!(n > 0)) return 0;
        return tipoDesconto === 'porcento' ? Math.round((subtotal * Math.min(n, 100)) / 100) : Math.min(centavos(n), subtotal);
    })();
    const limite = Math.floor((subtotal * descontoMaximo) / 100);
    const passouLimite = valorDesconto > limite;
    const total = (subtotal - valorDesconto) / 100;
    const pecas = linhas.reduce((s, l) => s + l.quantidade, 0);

    const adicionar = (p: Peca) => {
        const atual = linhas.find((l) => l.variacaoId === p.variacaoId)?.quantidade ?? 0;
        if (atual + 1 > p.estoque) {
            setAviso(
                p.estoque === 0 ? `${p.produto} ${p.variacao} está sem estoque.` : `Só há ${p.estoque} de ${p.produto} ${p.variacao} no estoque.`,
            );
            return;
        }
        setAviso(null);
        setLinhas((l) =>
            atual > 0
                ? l.map((x) => (x.variacaoId === p.variacaoId ? { ...x, quantidade: x.quantidade + 1, estoque: p.estoque } : x))
                : [...l, { ...p, quantidade: 1 }],
        );
        setTermo('');
        setResultados([]);
        focar();
    };

    const ler = async () => {
        const t = termo.trim();
        if (!t) return;
        setBuscando(true);
        try {
            const r = await fetch(route('vendas.buscar', { termo: t }), { headers: { Accept: 'application/json' } });
            const dados: { exato: Peca | null; lista: Peca[] } = await r.json();
            if (dados.exato) adicionar(dados.exato);
            else if (dados.lista.length === 0) {
                setAviso(`Nada encontrado para "${t}".`);
                setTermo('');
            } else setResultados(dados.lista);
        } finally {
            setBuscando(false);
        }
    };

    const mudarQuantidade = (l: Linha, q: number) => {
        if (q < 1) return;
        if (q > l.estoque) {
            setAviso(`Só há ${l.estoque} de ${l.produto} ${l.variacao} no estoque.`);
            return;
        }
        setAviso(null);
        setLinhas((ls) => ls.map((x) => (x.variacaoId === l.variacaoId ? { ...x, quantidade: q } : x)));
    };

    const limpar = () => {
        if (linhas.length && !window.confirm('Apagar esta venda e começar outra?')) return;
        setLinhas([]);
        setCliente(null);
        setDesconto('');
        setAviso(null);
        focar();
    };

    const finalizar = (pagamentos: Pagamento[]) => {
        router.post(
            route('vendas.store'),
            {
                itens: linhas.map((l) => ({ variacao_id: l.variacaoId, quantidade: l.quantidade })),
                pagamentos: pagamentos
                    .filter((p) => lerDinheiro(p.valor) > 0)
                    .map((p) => ({
                        forma: p.forma,
                        valor: lerDinheiro(p.valor).toFixed(2),
                        recebido: p.forma === 'dinheiro' && p.recebido !== '' ? lerDinheiro(p.recebido).toFixed(2) : null,
                        parcelas: p.parcelas,
                        vale: p.forma === 'vale' ? (p.vale ?? '') : null,
                    })),
                desconto: (valorDesconto / 100).toFixed(2),
                cliente_id: cliente?.id ?? null,
                vendedor_id: vendedor,
            },
            {
                preserveState: true,
                onStart: () => setEnviando(true),
                onFinish: () => setEnviando(false),
                onSuccess: (pagina) => {
                    if (Object.keys(pagina.props.errors ?? {}).length === 0) sessionStorage.removeItem(GUARDADO);
                },
            },
        );
    };

    // Atalho: F2 abre o recebimento.
    useEffect(() => {
        const tecla = (e: KeyboardEvent) => {
            if (e.key === 'F2' && linhas.length > 0 && !passouLimite) {
                e.preventDefault();
                setRecebendo(true);
            }
        };
        window.addEventListener('keydown', tecla);
        return () => window.removeEventListener('keydown', tecla);
    }, [linhas.length, passouLimite]);

    return (
        <AppLayout breadcrumbs={[{ title: 'Caixa', href: '/caixa' }]}>
            <Head title="Caixa" />
            {caixa && <BarraCaixa caixa={caixa} />}
            <div className="grid flex-1 items-start gap-6 p-4 md:p-6 lg:grid-cols-[1fr_360px]">
                <section className="flex min-w-0 flex-col gap-4">
                    <div className="relative">
                        <div className="bg-card focus-within:border-dourado flex h-14 items-center gap-3 rounded-xl border-2 px-4">
                            {buscando ? (
                                <LoaderCircle className="text-dourado-texto size-6 animate-spin" />
                            ) : (
                                <Barcode className="text-dourado-texto size-6" />
                            )}
                            <Input
                                ref={leitor}
                                aria-label="Ler peça"
                                placeholder="Passe a etiqueta no leitor ou busque pelo nome"
                                value={termo}
                                onChange={(e) => setTermo(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') {
                                        e.preventDefault();
                                        ler();
                                    }
                                    if (e.key === 'Escape') setResultados([]);
                                }}
                                className="h-auto border-0 bg-transparent p-0 text-lg shadow-none focus-visible:ring-0"
                                autoFocus
                            />
                        </div>
                        {resultados.length > 0 && (
                            <ul className="bg-card absolute top-16 z-20 max-h-96 w-full overflow-y-auto rounded-xl border shadow-lg">
                                {resultados.map((p) => (
                                    <li key={p.variacaoId}>
                                        <button
                                            type="button"
                                            disabled={p.estoque === 0}
                                            className="hover:bg-muted flex w-full items-center justify-between gap-3 px-4 py-2.5 text-left text-sm disabled:opacity-50"
                                            onClick={() => adicionar(p)}
                                        >
                                            <span>
                                                <span className="text-muted-foreground font-mono text-xs">{p.codigo}</span> {p.produto}{' '}
                                                <b className="font-semibold">{p.variacao}</b>
                                            </span>
                                            <span className="flex items-center gap-4 whitespace-nowrap">
                                                <span className={`text-xs ${p.estoque === 0 ? 'text-[#8a2a1b]' : 'text-muted-foreground'}`}>
                                                    {p.estoque === 0 ? 'sem estoque' : `${p.estoque} em estoque`}
                                                </span>
                                                <span className="font-mono font-semibold">{dinheiro(p.preco)}</span>
                                            </span>
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    {aviso && (
                        <p className="rounded-lg bg-[#fbefd9] px-4 py-2 text-sm font-medium text-[#7a4b06]" role="status">
                            {aviso}
                        </p>
                    )}
                    {errors.venda && !recebendo && (
                        <p className="rounded-lg bg-[#f6e1dc] px-4 py-2 text-sm font-medium text-[#8a2a1b]" role="alert">
                            {errors.venda}
                        </p>
                    )}

                    <div className="bg-card relative overflow-x-auto rounded-xl border">
                        {linhas.length === 0 ? (
                            <p className="text-muted-foreground px-6 py-16 text-center text-sm">Nenhuma peça ainda. Passe as etiquetas no leitor.</p>
                        ) : (
                            <table className="w-full min-w-[560px] text-sm">
                                <thead>
                                    <tr className="text-muted-foreground border-b text-left text-xs">
                                        <th className="px-4 py-3 font-semibold">Peça</th>
                                        <th className="px-4 py-3 text-center font-semibold">Qtd.</th>
                                        <th className="px-4 py-3 text-right font-semibold">Preço</th>
                                        <th className="px-4 py-3 text-right font-semibold">Total</th>
                                        <th className="w-10" />
                                    </tr>
                                </thead>
                                <tbody>
                                    {linhas.map((l) => (
                                        <tr key={l.variacaoId} className="border-b last:border-0">
                                            <td className="px-4 py-3">
                                                <span className="font-medium">{l.produto}</span>
                                                <span className="text-muted-foreground block text-xs">
                                                    <span className="font-mono">{l.codigo}</span> · {l.variacao}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="flex items-center justify-center gap-1">
                                                    <button
                                                        type="button"
                                                        aria-label="Menos uma"
                                                        className="hover:bg-muted rounded-md border p-1"
                                                        onClick={() => mudarQuantidade(l, l.quantidade - 1)}
                                                    >
                                                        <Minus className="size-3.5" />
                                                    </button>
                                                    <span className="w-8 text-center font-mono font-semibold">{l.quantidade}</span>
                                                    <button
                                                        type="button"
                                                        aria-label="Mais uma"
                                                        className="hover:bg-muted rounded-md border p-1"
                                                        onClick={() => mudarQuantidade(l, l.quantidade + 1)}
                                                    >
                                                        <Plus className="size-3.5" />
                                                    </button>
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 text-right font-mono">{dinheiro(l.preco)}</td>
                                            <td className="px-4 py-3 text-right font-mono font-semibold">{dinheiro(l.preco * l.quantidade)}</td>
                                            <td className="pr-3">
                                                <button
                                                    type="button"
                                                    aria-label={`Tirar ${l.produto}`}
                                                    className="text-muted-foreground hover:text-destructive p-1"
                                                    onClick={() => {
                                                        setLinhas((ls) => ls.filter((x) => x.variacaoId !== l.variacaoId));
                                                        focar();
                                                    }}
                                                >
                                                    <Trash2 className="size-4" />
                                                </button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </div>
                </section>

                <aside className="bg-card flex flex-col gap-4 rounded-xl border p-5 lg:sticky lg:top-4">
                    <ClienteVenda cliente={cliente} setCliente={setCliente} />

                    <label className="flex items-center justify-between gap-3 text-sm">
                        <span className="text-muted-foreground">Vendedor</span>
                        <select
                            className="h-9 min-w-0 rounded-md border bg-white px-2"
                            value={vendedor}
                            onChange={(e) => setVendedor(Number(e.target.value))}
                        >
                            {vendedores.map((v) => (
                                <option key={v.id} value={v.id}>
                                    {v.nome}
                                </option>
                            ))}
                        </select>
                    </label>

                    <div className="flex flex-col gap-2 border-t pt-4 text-sm">
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">
                                {pecas} {pecas === 1 ? 'peça' : 'peças'}
                            </span>
                            <span className="font-mono">{dinheiro(subtotal / 100)}</span>
                        </div>
                        <div className="flex items-center justify-between gap-2">
                            <span className="text-muted-foreground">Desconto</span>
                            <div className="flex items-center gap-1">
                                <Input
                                    aria-label="Desconto"
                                    inputMode="decimal"
                                    className={`h-9 w-24 bg-white text-right font-mono ${passouLimite ? 'border-destructive' : ''}`}
                                    placeholder="0"
                                    value={desconto}
                                    onChange={(e) => setDesconto(e.target.value)}
                                />
                                <select
                                    aria-label="Tipo de desconto"
                                    className="h-9 rounded-md border bg-white px-1.5"
                                    value={tipoDesconto}
                                    onChange={(e) => setTipoDesconto(e.target.value as 'reais' | 'porcento')}
                                >
                                    <option value="reais">R$</option>
                                    <option value="porcento">%</option>
                                </select>
                            </div>
                        </div>
                        {valorDesconto > 0 && (
                            <div
                                className={`flex justify-between text-xs ${passouLimite ? 'font-semibold text-[#8a2a1b]' : 'text-muted-foreground'}`}
                            >
                                <span>{passouLimite ? `Seu limite é ${descontoMaximo}% (${dinheiro(limite / 100)})` : 'Desconto'}</span>
                                <span className="font-mono">− {dinheiro(valorDesconto / 100)}</span>
                            </div>
                        )}
                        <div className="flex items-baseline justify-between border-t pt-3">
                            <span className="font-semibold">Total</span>
                            <span className="font-serif text-4xl font-semibold">{dinheiro(total)}</span>
                        </div>
                    </div>

                    <Button size="lg" className="h-14 text-base" disabled={linhas.length === 0 || passouLimite} onClick={() => setRecebendo(true)}>
                        Receber <kbd className="ml-1 rounded bg-white/15 px-1.5 text-xs">F2</kbd>
                    </Button>
                    <Button variant="ghost" size="sm" onClick={limpar} disabled={linhas.length === 0 && !cliente}>
                        Cancelar esta venda
                    </Button>
                </aside>
            </div>

            <Receber
                aberto={recebendo}
                fechar={() => {
                    setRecebendo(false);
                    focar();
                }}
                total={total}
                formas={formas}
                parcelasMaximas={parcelasMaximas}
                finalizar={finalizar}
                enviando={enviando}
                erro={errors.venda}
            />
        </AppLayout>
    );
}
