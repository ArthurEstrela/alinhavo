import { Cabecalho } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type CaixaDetalhe, corDiferenca, rotuloDiferenca } from '@/lib/caixa';
import { dinheiro, lerDinheiro } from '@/lib/formato';
import { type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { LoaderCircle, Lock } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

export default function FecharCaixa({ caixa }: { caixa: CaixaDetalhe }) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const conferidas = caixa.formas.filter((f) => f.confere);
    const [contado, setContado] = useState<Record<string, string>>(Object.fromEntries(conferidas.map((f) => [f.forma, ''])));
    const [observacao, setObservacao] = useState('');
    const [enviando, setEnviando] = useState(false);
    const vale = caixa.formas.find((f) => f.forma === 'vale');

    const fechar: FormEventHandler = (e) => {
        e.preventDefault();
        if (!confirm('Fechar o caixa? Depois de fechado, ele não reabre.')) return;
        router.post(
            route('caixas.fechar', caixa.id),
            {
                contado: Object.fromEntries(
                    conferidas.map((f) => [f.forma, contado[f.forma] === '' ? null : (lerDinheiro(contado[f.forma]) || 0).toFixed(2)]),
                ),
                observacao,
            },
            { onStart: () => setEnviando(true), onFinish: () => setEnviando(false) },
        );
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Caixa', href: route('vendas.create') },
                { title: 'Fechar', href: '#' },
            ]}
        >
            <Head title={`Fechar o caixa ${caixa.numero}`} />
            <form onSubmit={fechar} className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo={`Fechar o caixa nº ${caixa.numero}`}
                    subtitulo={`Aberto em ${caixa.abertura} por ${caixa.abertoPor} · ${caixa.qtdVendas} ${caixa.qtdVendas === 1 ? 'venda' : 'vendas'}`}
                    voltar={{ href: route('vendas.create'), rotulo: 'Caixa' }}
                />
                {errors.caixa && (
                    <p className="rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm font-medium text-[#8a2a1b]" role="alert">
                        {errors.caixa}
                    </p>
                )}

                <section className="bg-card flex max-w-3xl flex-col divide-y rounded-xl border">
                    <p className="text-muted-foreground px-4 py-3 text-sm">
                        {caixa.cego
                            ? 'Conte o dinheiro da gaveta e informe. Pix e cartões: some pelo relatório da maquininha e pelo extrato (opcional). O sistema compara depois.'
                            : 'Conte o dinheiro da gaveta. Pix e cartões são opcionais: confira com o relatório da maquininha e o extrato.'}
                    </p>
                    {conferidas.map((f) => {
                        const valor = contado[f.forma];
                        const dif = f.esperado !== null && valor !== '' ? (lerDinheiro(valor) || 0) - f.esperado : null;
                        return (
                            <div key={f.forma} className="flex flex-wrap items-center gap-4 px-4 py-3">
                                <div className="min-w-40 flex-1">
                                    <p className="font-medium">
                                        {f.rotulo}
                                        {f.forma === 'dinheiro' && <span className="text-[#8a2a1b]"> *</span>}
                                    </p>
                                    {f.esperado !== null && (
                                        <p className="text-muted-foreground text-xs">
                                            Esperado {dinheiro(f.esperado)}
                                            {f.forma === 'dinheiro' &&
                                                ` (troco ${dinheiro(caixa.troco)} + vendas ${dinheiro(f.vendas ?? 0)} + suprimentos ${dinheiro(caixa.suprimentos)} − sangrias ${dinheiro(caixa.sangrias)} − devoluções ${dinheiro(caixa.devolucoes)})`}
                                        </p>
                                    )}
                                </div>
                                {dif !== null && (
                                    <span className={`text-sm font-semibold ${corDiferenca(dif)}`}>
                                        {rotuloDiferenca(dif)} {Math.abs(dif) >= 0.005 && dinheiro(Math.abs(dif))}
                                    </span>
                                )}
                                <Input
                                    inputMode="decimal"
                                    aria-label={`${f.rotulo} contado`}
                                    className="h-11 w-36 bg-white text-right font-mono text-lg"
                                    placeholder={f.forma === 'dinheiro' ? '0,00' : 'não conferido'}
                                    value={valor}
                                    onChange={(e) => setContado({ ...contado, [f.forma]: e.target.value })}
                                    required={f.forma === 'dinheiro'}
                                    autoFocus={f.forma === 'dinheiro'}
                                />
                            </div>
                        );
                    })}
                    {vale && vale.qtd > 0 && (
                        <p className="text-muted-foreground px-4 py-3 text-sm">
                            Vale-troca: {vale.qtd} {vale.qtd === 1 ? 'pagamento' : 'pagamentos'}
                            {vale.vendas !== null && ` (${dinheiro(vale.vendas)})`} — não entra na conferência.
                        </p>
                    )}
                </section>

                <div className="flex max-w-3xl flex-col gap-3">
                    <Input
                        placeholder="Observação (ex.: falta de R$ 2 em moedas)"
                        value={observacao}
                        onChange={(e) => setObservacao(e.target.value)}
                    />
                    <Button type="submit" size="lg" className="h-12 self-start" disabled={enviando || contado.dinheiro === ''}>
                        {enviando ? <LoaderCircle className="animate-spin" /> : <Lock />} Fechar o caixa
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
