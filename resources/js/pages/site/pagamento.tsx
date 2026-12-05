import { Campo, classeCampo } from '@/components/campo';
import { AvisoSucesso, Cabecalho } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { lerDinheiro, paraCampo } from '@/lib/formato';
import { Head, router, useForm } from '@inertiajs/react';
import { LoaderCircle, PlugZap } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface Config {
    mpPublicKey: string | null;
    temMpToken: boolean;
    temMeToken: boolean;
    meSandbox: boolean;
    cepOrigem: string | null;
    pesoGramas: number;
    altura: number;
    largura: number;
    comprimento: number;
    prazoManuseio: number;
    retirada: boolean;
    retiradaTexto: string | null;
    gratisAcima: number | null;
    parcelasMaximas: number;
    webhook: string;
}

const mascaraCep = (v: string) =>
    v
        .replace(/\D/g, '')
        .slice(0, 8)
        .replace(/^(\d{5})(\d)/, '$1-$2');

export default function PagamentoEntrega({ config, simulada }: { config: Config; simulada: boolean }) {
    const { data, setData, put, processing, errors, transform } = useForm({
        mp_access_token: '',
        mp_public_key: config.mpPublicKey ?? '',
        me_token: '',
        me_sandbox: config.meSandbox,
        cep_origem: mascaraCep(config.cepOrigem ?? ''),
        peso_gramas: String(config.pesoGramas),
        altura: String(config.altura),
        largura: String(config.largura),
        comprimento: String(config.comprimento),
        prazo_manuseio: String(config.prazoManuseio),
        retirada: config.retirada,
        retirada_texto: config.retiradaTexto ?? '',
        gratis_acima: config.gratisAcima !== null ? paraCampo(config.gratisAcima) : '',
    });
    const [testando, setTestando] = useState(false);

    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        transform((d) => ({ ...d, gratis_acima: d.gratis_acima === '' ? null : String(lerDinheiro(d.gratis_acima)) }));
        put(route('site.pagamento.update'), { preserveScroll: true, onSuccess: () => setData((d) => ({ ...d, mp_access_token: '', me_token: '' })) });
    };

    const numero = (campo: 'peso_gramas' | 'altura' | 'largura' | 'comprimento' | 'prazo_manuseio', rotulo: string, ajuda?: string) => (
        <Campo id={campo} rotulo={rotulo} erro={errors[campo]} ajuda={ajuda}>
            <Input id={campo} type="number" min={0} className={classeCampo} value={data[campo]} onChange={(e) => setData(campo, e.target.value)} />
        </Campo>
    );

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Site', href: '/site' },
                { title: 'Pagamento e entrega', href: '#' },
            ]}
        >
            <Head title="Pagamento e entrega" />
            <form onSubmit={salvar} className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo="Pagamento e entrega"
                    subtitulo="As contas são da loja: o dinheiro das vendas e as etiquetas ficam com ela."
                    voltar={{ href: route('site.edit'), rotulo: 'Site' }}
                >
                    <Button
                        type="button"
                        variant="outline"
                        disabled={testando}
                        onClick={() =>
                            router.post(
                                route('site.pagamento.testar'),
                                {},
                                { preserveScroll: true, onStart: () => setTestando(true), onFinish: () => setTestando(false) },
                            )
                        }
                    >
                        {testando ? <LoaderCircle className="animate-spin" /> : <PlugZap />} Testar as contas
                    </Button>
                </Cabecalho>
                <AvisoSucesso />
                {simulada && (
                    <p className="bg-dourado-claro text-dourado-texto max-w-4xl rounded-lg px-4 py-3 text-sm">
                        Este ambiente usa <b>pagamento e frete simulados</b>: o site funciona sem as contas abaixo, sem cobrar nada.
                    </p>
                )}

                <section className="bg-card grid max-w-4xl gap-5 rounded-xl border p-6 sm:grid-cols-2">
                    <div className="sm:col-span-2">
                        <h2 className="text-base font-semibold">Mercado Pago (Pix e cartão)</h2>
                        <p className="text-muted-foreground text-sm">
                            No Mercado Pago: <b>Seu negócio › Configurações › Credenciais de produção</b> (ou Suas integrações). Copie a{' '}
                            <b>Public Key</b> e o <b>Access Token</b>. Parcelas sem juros: até {config.parcelasMaximas}x (em Configurações da loja); a
                            taxa de parcelamento é configurada na conta do Mercado Pago.
                        </p>
                    </div>
                    <Campo id="mp_public_key" rotulo="Public Key" erro={errors.mp_public_key}>
                        <Input
                            id="mp_public_key"
                            autoComplete="off"
                            className={`${classeCampo} font-mono text-xs`}
                            value={data.mp_public_key}
                            onChange={(e) => setData('mp_public_key', e.target.value.trim())}
                        />
                    </Campo>
                    <Campo
                        id="mp_access_token"
                        rotulo={config.temMpToken ? 'Access Token (guardado; preencha só para trocar)' : 'Access Token'}
                        erro={errors.mp_access_token}
                    >
                        <Input
                            id="mp_access_token"
                            type="password"
                            autoComplete="off"
                            className={`${classeCampo} font-mono text-xs`}
                            value={data.mp_access_token}
                            onChange={(e) => setData('mp_access_token', e.target.value.trim())}
                        />
                    </Campo>
                    <p className="text-muted-foreground text-xs sm:col-span-2">
                        Avisos de pagamento: o sistema informa o endereço <code className="bg-muted rounded px-1">{config.webhook}</code> em cada
                        cobrança; não precisa cadastrar.
                    </p>
                </section>

                <section className="bg-card grid max-w-4xl gap-5 rounded-xl border p-6 sm:grid-cols-2">
                    <div className="sm:col-span-2">
                        <h2 className="text-base font-semibold">Melhor Envio (frete e etiquetas)</h2>
                        <p className="text-muted-foreground text-sm">
                            No Melhor Envio: <b>Integrações › Permissões de acesso › Gerar novo token</b>, com as permissões de cotação, carrinho,
                            compra e etiquetas. Ative no painel do Melhor Envio as transportadoras que quer oferecer (Correios PAC e SEDEX, por
                            exemplo).
                        </p>
                    </div>
                    <Campo
                        id="me_token"
                        rotulo={config.temMeToken ? 'Token (guardado; preencha só para trocar)' : 'Token'}
                        erro={errors.me_token}
                        className="sm:col-span-2"
                    >
                        <Input
                            id="me_token"
                            type="password"
                            autoComplete="off"
                            className={`${classeCampo} font-mono text-xs`}
                            value={data.me_token}
                            onChange={(e) => setData('me_token', e.target.value)}
                        />
                    </Campo>
                    <label className="flex items-center gap-3 text-sm sm:col-span-2">
                        <input
                            type="checkbox"
                            checked={data.me_sandbox}
                            onChange={(e) => setData('me_sandbox', e.target.checked)}
                            className="size-4 accent-[#1c1b19]"
                        />
                        Conta de teste do Melhor Envio (sandbox)
                    </label>
                    <Campo
                        id="cep_origem"
                        rotulo="CEP de onde sai a encomenda"
                        erro={errors.cep_origem}
                        ajuda="Em branco, usa o CEP da loja (Configurações › Nota fiscal)."
                    >
                        <Input
                            id="cep_origem"
                            inputMode="numeric"
                            className={`${classeCampo} font-mono`}
                            value={data.cep_origem}
                            onChange={(e) => setData('cep_origem', mascaraCep(e.target.value))}
                        />
                    </Campo>
                    {numero('prazo_manuseio', 'Dias para separar e postar', 'Somado ao prazo da transportadora.')}
                    <div className="grid gap-4 sm:col-span-2 sm:grid-cols-4">
                        {numero('peso_gramas', 'Peso por peça (g)', 'Quando o produto não tem peso.')}
                        {numero('altura', 'Altura (cm)')}
                        {numero('largura', 'Largura (cm)')}
                        {numero('comprimento', 'Comprimento (cm)')}
                    </div>
                </section>

                <section className="bg-card grid max-w-4xl gap-5 rounded-xl border p-6 sm:grid-cols-2">
                    <h2 className="text-base font-semibold sm:col-span-2">Outras opções</h2>
                    <Campo
                        id="gratis_acima"
                        rotulo="Frete grátis acima de (R$)"
                        erro={errors.gratis_acima}
                        ajuda="Em branco: sem frete grátis. Vale para a opção mais barata."
                    >
                        <Input
                            id="gratis_acima"
                            inputMode="decimal"
                            className={`${classeCampo} font-mono`}
                            value={data.gratis_acima}
                            onChange={(e) => setData('gratis_acima', e.target.value)}
                        />
                    </Campo>
                    <div />
                    <label className="flex items-start gap-3 text-sm sm:col-span-2">
                        <input
                            type="checkbox"
                            checked={data.retirada}
                            onChange={(e) => setData('retirada', e.target.checked)}
                            className="mt-0.5 size-4 accent-[#1c1b19]"
                        />
                        <span>
                            <b>Retirar na loja</b> <span className="text-muted-foreground">(grátis; o cliente busca depois do aviso)</span>
                        </span>
                    </label>
                    {data.retirada && (
                        <Campo id="retirada_texto" rotulo="Endereço e horário para retirar" erro={errors.retirada_texto} className="sm:col-span-2">
                            <Input
                                id="retirada_texto"
                                maxLength={200}
                                placeholder="Rua Coronel Pedro Inácio, 120, Centro · seg. a sáb., 9h às 18h"
                                className={classeCampo}
                                value={data.retirada_texto}
                                onChange={(e) => setData('retirada_texto', e.target.value)}
                            />
                        </Campo>
                    )}
                </section>

                <Button className="h-11 self-start" disabled={processing}>
                    {processing && <LoaderCircle className="animate-spin" />} Salvar
                </Button>
            </form>
        </AppLayout>
    );
}
