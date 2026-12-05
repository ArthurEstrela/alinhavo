import { AvisoSucesso } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { lerDinheiro } from '@/lib/formato';
import { type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { ArrowDownToLine, ArrowUpFromLine, Coins, LoaderCircle, Lock } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

export interface CaixaAberto {
    id: number;
    numero: string;
    abertoPor: string;
    abertura: string;
    deOutroDia: boolean;
}

function Erro() {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    if (!errors.caixa) return null;
    return (
        <p className="rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm font-medium text-[#8a2a1b]" role="alert">
            {errors.caixa}
        </p>
    );
}

/** Caixa fechado: abre com o troco que está na gaveta. */
export function AbrirCaixa() {
    const [troco, setTroco] = useState('');
    const [observacao, setObservacao] = useState('');
    const [enviando, setEnviando] = useState(false);

    const abrir: FormEventHandler = (e) => {
        e.preventDefault();
        router.post(
            route('caixa.abrir'),
            { troco: (lerDinheiro(troco) || 0).toFixed(2), observacao },
            { onStart: () => setEnviando(true), onFinish: () => setEnviando(false) },
        );
    };

    return (
        <div className="flex flex-1 items-start justify-center p-6 md:p-10">
            <form onSubmit={abrir} className="bg-card flex w-full max-w-md flex-col gap-5 rounded-2xl border p-8">
                <div className="flex flex-col items-center gap-2 text-center">
                    <span className="bg-dourado/15 text-dourado-texto flex size-14 items-center justify-center rounded-full">
                        <Coins className="size-7" />
                    </span>
                    <h1 className="font-serif text-3xl font-semibold">Abrir o caixa</h1>
                    <p className="text-muted-foreground text-sm">
                        Conte o dinheiro que está na gaveta para o troco. No fim do dia, o fechamento confere tudo.
                    </p>
                </div>
                <Erro />
                <label className="flex flex-col gap-1 text-sm font-medium">
                    Troco na gaveta (R$)
                    <Input
                        inputMode="decimal"
                        className="h-14 text-center font-mono text-2xl"
                        placeholder="0,00"
                        value={troco}
                        onChange={(e) => setTroco(e.target.value)}
                        autoFocus
                    />
                </label>
                <Input placeholder="Observação (opcional)" value={observacao} onChange={(e) => setObservacao(e.target.value)} />
                <Button type="submit" size="lg" className="h-12" disabled={enviando}>
                    {enviando && <LoaderCircle className="animate-spin" />} Abrir o caixa
                </Button>
            </form>
        </div>
    );
}

function Movimento({ tipo, aberto, fechar }: { tipo: 'sangria' | 'suprimento'; aberto: boolean; fechar: () => void }) {
    const [valor, setValor] = useState('');
    const [motivo, setMotivo] = useState('');
    const [enviando, setEnviando] = useState(false);
    const sangria = tipo === 'sangria';

    const enviar: FormEventHandler = (e) => {
        e.preventDefault();
        router.post(
            route('caixa.movimento'),
            { tipo, valor: (lerDinheiro(valor) || 0).toFixed(2), motivo },
            {
                preserveState: true,
                preserveScroll: true,
                onStart: () => setEnviando(true),
                onFinish: () => setEnviando(false),
                onSuccess: (p) => {
                    if (Object.keys(p.props.errors ?? {}).length === 0) {
                        setValor('');
                        setMotivo('');
                        fechar();
                    }
                },
            },
        );
    };

    return (
        <Dialog open={aberto} onOpenChange={(o) => !o && fechar()}>
            <DialogContent>
                <form onSubmit={enviar} className="flex flex-col gap-4">
                    <DialogHeader>
                        <DialogTitle>{sangria ? 'Sangria' : 'Suprimento'}</DialogTitle>
                        <DialogDescription>
                            {sangria
                                ? 'Dinheiro que sai da gaveta: depósito no banco, pagamento de uma conta, excesso guardado no cofre.'
                                : 'Dinheiro que entra na gaveta sem ser venda: mais troco, por exemplo.'}
                        </DialogDescription>
                    </DialogHeader>
                    <Erro />
                    <label className="flex flex-col gap-1 text-sm font-medium">
                        Valor (R$)
                        <Input
                            inputMode="decimal"
                            className="h-12 font-mono text-xl"
                            value={valor}
                            onChange={(e) => setValor(e.target.value)}
                            autoFocus
                            required
                        />
                    </label>
                    <label className="flex flex-col gap-1 text-sm font-medium">
                        Motivo
                        <Input
                            value={motivo}
                            onChange={(e) => setMotivo(e.target.value)}
                            placeholder={sangria ? 'Ex.: depósito no banco' : 'Ex.: troco em moedas'}
                            required
                        />
                    </label>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={fechar}>
                            Voltar
                        </Button>
                        <Button type="submit" disabled={enviando}>
                            {enviando && <LoaderCircle className="animate-spin" />} Registrar {sangria ? 'sangria' : 'suprimento'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Faixa no topo do caixa: quem abriu, sangria, suprimento, fechar. */
export function BarraCaixa({ caixa }: { caixa: CaixaAberto }) {
    const [dialogo, setDialogo] = useState<'sangria' | 'suprimento' | null>(null);

    return (
        <div className="flex flex-col gap-2 px-4 pt-4 md:px-6">
            <div
                className={`flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl border px-4 py-2 text-sm ${caixa.deOutroDia ? 'border-[#e8c98f] bg-[#fbefd9] text-[#7a4b06]' : 'bg-card'}`}
            >
                <span className="flex items-center gap-2">
                    <Coins className="size-4" />
                    <span>
                        Caixa nº <b>{caixa.numero}</b> aberto {caixa.deOutroDia ? 'desde' : 'às'} {caixa.abertura} por {caixa.abertoPor}
                        {caixa.deOutroDia && ' — feche o caixa do outro dia e abra um novo'}
                    </span>
                </span>
                <span className="ml-auto flex flex-wrap gap-2">
                    <Button size="sm" variant="outline" onClick={() => setDialogo('sangria')}>
                        <ArrowUpFromLine /> Sangria
                    </Button>
                    <Button size="sm" variant="outline" onClick={() => setDialogo('suprimento')}>
                        <ArrowDownToLine /> Suprimento
                    </Button>
                    <Button size="sm" variant={caixa.deOutroDia ? 'default' : 'outline'} asChild>
                        <Link href={route('caixas.fechamento', caixa.id)}>
                            <Lock /> Fechar caixa
                        </Link>
                    </Button>
                </span>
            </div>
            <AvisoSucesso />
            <Movimento tipo="sangria" aberto={dialogo === 'sangria'} fechar={() => setDialogo(null)} />
            <Movimento tipo="suprimento" aberto={dialogo === 'suprimento'} fechar={() => setDialogo(null)} />
        </div>
    );
}
