import { Cabecalho } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { dinheiro } from '@/lib/formato';
import { type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle, Minus, Plus } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface Item {
    id: number;
    descricao: string;
    codigo: string;
    vendidas: number;
    resta: number;
    valor: number;
}

interface Props {
    venda: {
        id: number;
        numero: string;
        quando: string;
        dias: number;
        cliente: string | null;
        cancelada: boolean;
        site: boolean;
        itens: Item[];
    };
    prazo: number;
    validadeVale: number;
    motivos: { valor: string; rotulo: string }[];
}

export default function Troca({ venda, prazo, validadeVale, motivos }: Props) {
    const { auth } = usePage<SharedData>().props;
    const admin = auth.user.eAdministrador;
    const foraDoPrazo = venda.dias > prazo;
    const { data, setData, post, processing, errors } = useForm({
        itens: Object.fromEntries(venda.itens.map((i) => [i.id, 0])) as Record<number, number>,
        destino: 'vale',
        motivo: motivos[0]?.valor ?? '',
        observacao: '',
    });

    const total = venda.itens.reduce((s, i) => s + Math.round(i.valor * 100) * (data.itens[i.id] ?? 0), 0) / 100;
    const pecas = Object.values(data.itens).reduce((s, q) => s + q, 0);
    const mudar = (id: number, q: number, max: number) => setData('itens', { ...data.itens, [id]: Math.min(max, Math.max(0, q)) });

    const enviar: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('trocas.store', venda.id));
    };

    const bloqueada = venda.cancelada || venda.site || (foraDoPrazo && !admin);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Vendas', href: route('vendas.index') },
                { title: 'Troca', href: '#' },
            ]}
        >
            <Head title={`Troca da venda ${venda.numero}`} />
            <form onSubmit={enviar} className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo="Troca ou devolução"
                    subtitulo={`Venda nº ${venda.numero} · ${venda.quando}${venda.cliente ? ` · ${venda.cliente}` : ''}`}
                    voltar={{ href: route('vendas.show', venda.id), rotulo: 'Venda' }}
                />

                {venda.cancelada && <p className="rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm font-medium text-[#8a2a1b]">Esta venda foi cancelada.</p>}
                {venda.site && (
                    <p className="rounded-lg bg-[#fbefd9] px-4 py-3 text-sm font-medium text-[#7a4b06]">
                        Venda do site: a devolução é feita pelo pedido, que devolve o pagamento ao cliente.
                    </p>
                )}
                {foraDoPrazo && (
                    <p className="rounded-lg bg-[#fbefd9] px-4 py-3 text-sm font-medium text-[#7a4b06]">
                        A venda tem {venda.dias} dias e o prazo de troca da loja é de {prazo} dias.{' '}
                        {admin ? 'Como administrador, você pode registrar mesmo assim.' : 'Só o administrador pode registrar.'}
                    </p>
                )}
                {(errors as Record<string, string>).troca && (
                    <p className="rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm font-medium text-[#8a2a1b]" role="alert">
                        {(errors as Record<string, string>).troca}
                    </p>
                )}

                <section className="bg-card flex flex-col divide-y rounded-xl border">
                    <p className="text-muted-foreground px-4 py-3 text-sm">Quantas de cada peça voltam? Elas entram de novo no estoque.</p>
                    {venda.itens.map((i) => (
                        <div key={i.id} className="flex flex-wrap items-center gap-3 px-4 py-3">
                            <div className="min-w-0 flex-1">
                                <p className="font-medium">{i.descricao}</p>
                                <p className="text-muted-foreground text-xs">
                                    <span className="font-mono">{i.codigo}</span> · {dinheiro(i.valor)} cada · vendidas {i.vendidas}
                                    {i.resta < i.vendidas && ` · já devolvidas ${i.vendidas - i.resta}`}
                                </p>
                            </div>
                            {i.resta === 0 ? (
                                <span className="text-muted-foreground text-sm">Já devolvida</span>
                            ) : (
                                <div className="flex items-center gap-1">
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="outline"
                                        aria-label="Menos"
                                        onClick={() => mudar(i.id, data.itens[i.id] - 1, i.resta)}
                                        disabled={bloqueada}
                                    >
                                        <Minus />
                                    </Button>
                                    <span className="w-8 text-center font-mono text-lg">{data.itens[i.id]}</span>
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="outline"
                                        aria-label="Mais"
                                        onClick={() => mudar(i.id, data.itens[i.id] + 1, i.resta)}
                                        disabled={bloqueada}
                                    >
                                        <Plus />
                                    </Button>
                                </div>
                            )}
                        </div>
                    ))}
                </section>

                <section className="grid gap-4 md:grid-cols-2">
                    <div className="bg-card flex flex-col gap-3 rounded-xl border p-4 text-sm">
                        <span className="font-semibold">O cliente leva</span>
                        <label className="flex items-start gap-2">
                            <input type="radio" name="destino" checked={data.destino === 'vale'} onChange={() => setData('destino', 'vale')} />
                            <span>
                                <b>Vale-troca</b> de {dinheiro(total)}, válido por {validadeVale} dias. Usa no caixa como forma de pagamento.
                            </span>
                        </label>
                        <label className={`flex items-start gap-2 ${admin ? '' : 'opacity-50'}`}>
                            <input
                                type="radio"
                                name="destino"
                                checked={data.destino === 'dinheiro'}
                                onChange={() => setData('destino', 'dinheiro')}
                                disabled={!admin}
                            />
                            <span>
                                <b>Dinheiro de volta</b> ({dinheiro(total)}){' '}
                                {admin ? '— devolva pela mesma forma que ele pagou.' : '— só o administrador.'}
                            </span>
                        </label>
                    </div>
                    <div className="bg-card flex flex-col gap-3 rounded-xl border p-4 text-sm">
                        <label className="flex flex-col gap-1">
                            <span className="font-semibold">Motivo</span>
                            <select
                                className="h-10 rounded-md border bg-white px-2"
                                value={data.motivo}
                                onChange={(e) => setData('motivo', e.target.value)}
                            >
                                {motivos.map((m) => (
                                    <option key={m.valor} value={m.valor}>
                                        {m.rotulo}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <Input placeholder="Observação (opcional)" value={data.observacao} onChange={(e) => setData('observacao', e.target.value)} />
                    </div>
                </section>

                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-[#f6f4f0] p-4">
                    <p>
                        {pecas} {pecas === 1 ? 'peça' : 'peças'} · <b className="font-serif text-2xl">{dinheiro(total)}</b>
                    </p>
                    <Button type="submit" size="lg" disabled={processing || pecas === 0 || bloqueada}>
                        {processing && <LoaderCircle className="animate-spin" />}{' '}
                        {data.destino === 'vale' ? 'Gerar vale-troca' : 'Registrar devolução'}
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
