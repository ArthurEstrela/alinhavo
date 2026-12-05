import { Campo, classeCampo } from '@/components/campo';
import { Tabela, Td, Th } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { corFatura, type FaturaTela, rotuloFatura } from '@/lib/fatura';
import { dinheiro, lerDinheiro, paraCampo } from '@/lib/formato';
import { router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, ExternalLink, LoaderCircle, RefreshCw, XCircle } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

export interface AssinaturaPlataforma {
    valorMensal: number;
    diaVencimento: number;
    inicioCobranca: string;
    situacao: 'ativa' | 'cancelada';
    gratisAte: string | null;
}

const hoje = () => new Date().toLocaleDateString('sv-SE');

function MarcarPaga({ fatura }: { fatura: FaturaTela }) {
    const [aberto, setAberto] = useState(false);
    const { data, setData, post, processing, errors } = useForm({ pago_em: hoje(), forma: 'Pix' });
    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('plataforma.faturas.pagar', fatura.id), { preserveScroll: true, onSuccess: () => setAberto(false) });
    };

    if (!aberto) {
        return (
            <Button size="sm" variant="outline" onClick={() => setAberto(true)}>
                <CheckCircle2 /> Paga
            </Button>
        );
    }

    return (
        <form onSubmit={salvar} className="flex flex-wrap items-start justify-end gap-2">
            <Input
                type="date"
                aria-label="Data do pagamento"
                className="h-9 w-40 bg-white"
                value={data.pago_em}
                onChange={(e) => setData('pago_em', e.target.value)}
            />
            <select
                aria-label="Forma"
                className="h-9 rounded-md border bg-white px-2 text-sm"
                value={data.forma}
                onChange={(e) => setData('forma', e.target.value)}
            >
                {['Pix', 'Boleto', 'Transferência', 'Cartão', 'Dinheiro'].map((f) => (
                    <option key={f}>{f}</option>
                ))}
            </select>
            <Button size="sm" disabled={processing}>
                Confirmar
            </Button>
            <Button size="sm" type="button" variant="ghost" onClick={() => setAberto(false)}>
                Voltar
            </Button>
            {(errors.pago_em || errors.forma) && <p className="text-destructive w-full text-right text-xs">{errors.pago_em ?? errors.forma}</p>}
        </form>
    );
}

export function CobrancaDaLoja({
    loja,
    assinatura,
    faturas,
    cobranca,
}: {
    loja: number;
    assinatura: AssinaturaPlataforma | null;
    faturas: FaturaTela[];
    cobranca: { gateway: string; carencia: number; precoPlano: number; suspensaPorCobranca: boolean };
}) {
    const { errors: errosPagina } = usePage<{ errors: Record<string, string> }>().props;
    const { data, setData, put, processing, errors, transform } = useForm({
        valor_mensal: paraCampo(assinatura?.valorMensal ?? cobranca.precoPlano),
        dia_vencimento: String(assinatura?.diaVencimento ?? 10),
        inicio_cobranca: assinatura?.inicioCobranca ?? hoje(),
        situacao: assinatura?.situacao ?? 'ativa',
    });
    const [gerando, setGerando] = useState(false);

    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        transform((d) => ({ ...d, valor_mensal: String(lerDinheiro(d.valor_mensal)) }));
        put(route('plataforma.lojas.assinatura', loja), { preserveScroll: true });
    };

    return (
        <section className="flex flex-col gap-4">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <h2 className="text-base font-semibold">
                    Mensalidade{' '}
                    <span className="text-muted-foreground text-xs font-normal">
                        · cobrança {cobranca.gateway === 'asaas' ? 'pelo Asaas' : 'manual (Pix)'} · suspende com {cobranca.carencia} dias de atraso
                    </span>
                </h2>
                {assinatura?.situacao === 'ativa' && (
                    <Button
                        size="sm"
                        variant="outline"
                        disabled={gerando}
                        onClick={() =>
                            router.post(
                                route('plataforma.lojas.faturas.gerar', loja),
                                {},
                                { preserveScroll: true, onStart: () => setGerando(true), onFinish: () => setGerando(false) },
                            )
                        }
                    >
                        {gerando && <LoaderCircle className="animate-spin" />} Gerar faturas agora
                    </Button>
                )}
            </div>

            {cobranca.suspensaPorCobranca && (
                <p className="rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm text-[#8a2a1b]">
                    Suspensa por falta de pagamento: volta sozinha quando a fatura atrasada for paga (ou cancelada).
                </p>
            )}
            {errosPagina.fatura && <p className="rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm text-[#8a2a1b]">{errosPagina.fatura}</p>}

            <form onSubmit={salvar} className="bg-card grid gap-4 rounded-xl border p-5 sm:grid-cols-5">
                <Campo id="valor_mensal" rotulo="Mensalidade (R$)" erro={errors.valor_mensal}>
                    <Input
                        id="valor_mensal"
                        inputMode="decimal"
                        className={`${classeCampo} font-mono`}
                        value={data.valor_mensal}
                        onChange={(e) => setData('valor_mensal', e.target.value)}
                    />
                </Campo>
                <Campo id="dia_vencimento" rotulo="Dia do vencimento" erro={errors.dia_vencimento}>
                    <Input
                        id="dia_vencimento"
                        type="number"
                        min={1}
                        max={28}
                        className={classeCampo}
                        value={data.dia_vencimento}
                        onChange={(e) => setData('dia_vencimento', e.target.value)}
                    />
                </Campo>
                <Campo
                    id="inicio_cobranca"
                    rotulo="Cobrar a partir de"
                    erro={errors.inicio_cobranca}
                    ajuda={assinatura?.gratisAte ? `Grátis até ${assinatura.gratisAte}` : undefined}
                >
                    <Input
                        id="inicio_cobranca"
                        type="date"
                        className={classeCampo}
                        value={data.inicio_cobranca}
                        onChange={(e) => setData('inicio_cobranca', e.target.value)}
                    />
                </Campo>
                <Campo id="situacao" rotulo="Situação" erro={errors.situacao}>
                    <select
                        id="situacao"
                        className={`${classeCampo} w-full rounded-md border px-3 text-sm`}
                        value={data.situacao}
                        onChange={(e) => setData('situacao', e.target.value as 'ativa' | 'cancelada')}
                    >
                        <option value="ativa">Ativa</option>
                        <option value="cancelada">Cancelada (não gera faturas)</option>
                    </select>
                </Campo>
                <Button className="h-11 self-end" disabled={processing}>
                    {processing && <LoaderCircle className="animate-spin" />} {assinatura ? 'Salvar' : 'Criar mensalidade'}
                </Button>
            </form>

            {faturas.length > 0 && (
                <Tabela minimo={820}>
                    <thead>
                        <tr>
                            <Th>Mês</Th>
                            <Th>Vencimento</Th>
                            <Th direita>Valor</Th>
                            <Th>Situação</Th>
                            <Th></Th>
                        </tr>
                    </thead>
                    <tbody>
                        {faturas.map((f) => {
                            const emAberto = f.situacao === 'aberta' || f.situacao === 'vencida';
                            return (
                                <tr key={f.id}>
                                    <Td className="font-medium">
                                        {f.referencia}
                                        {f.observacao && <span className="block max-w-xs text-xs text-[#8a2a1b]">{f.observacao}</span>}
                                    </Td>
                                    <Td>{f.vencimento}</Td>
                                    <Td direita className="font-mono">
                                        {dinheiro(f.valor)}
                                    </Td>
                                    <Td>
                                        <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${corFatura[f.situacao]}`}>
                                            {rotuloFatura(f)}
                                        </span>
                                        {f.forma && <span className="text-muted-foreground ml-2 text-xs">{f.forma}</span>}
                                    </Td>
                                    <Td direita>
                                        {emAberto && (
                                            <div className="flex flex-wrap justify-end gap-2">
                                                {f.link && (
                                                    <Button asChild size="sm" variant="ghost">
                                                        <a href={f.link} target="_blank" rel="noopener noreferrer" aria-label="Abrir cobrança">
                                                            <ExternalLink />
                                                        </a>
                                                    </Button>
                                                )}
                                                {!f.link && cobranca.gateway !== 'manual' && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            router.post(route('plataforma.faturas.reemitir', f.id), {}, { preserveScroll: true })
                                                        }
                                                    >
                                                        <RefreshCw /> Cobrar de novo
                                                    </Button>
                                                )}
                                                <MarcarPaga fatura={f} />
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        confirm(`Cancelar a fatura de ${f.referencia}?`) &&
                                                        router.post(route('plataforma.faturas.cancelar', f.id), {}, { preserveScroll: true })
                                                    }
                                                >
                                                    <XCircle /> Cancelar
                                                </Button>
                                            </div>
                                        )}
                                    </Td>
                                </tr>
                            );
                        })}
                    </tbody>
                </Tabela>
            )}
        </section>
    );
}
