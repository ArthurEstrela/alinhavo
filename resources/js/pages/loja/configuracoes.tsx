import { Campo, classeCampo } from '@/components/campo';
import { AvisoSucesso, Cabecalho } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { dinheiro, lerDinheiro, mascaraCnpj, precoSugerido } from '@/lib/formato';
import { Head, Link, useForm } from '@inertiajs/react';
import { CreditCard, Download, LoaderCircle, ReceiptText, ShieldCheck } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface Props {
    loja: {
        nome: string;
        razaoSocial: string | null;
        cnpj: string | null;
        margemPadrao: string;
        estoqueMinimoPadrao: number;
        descontoMaximoVendedor: string;
        parcelasMaximas: number;
        plano: string;
        prazoTrocaDias: number;
        controleCaixa: boolean;
        validadeValeDias: number;
    };
}

export default function ConfiguracoesLoja({ loja }: Props) {
    const { data, setData, put, processing, errors } = useForm({
        nome: loja.nome,
        razao_social: loja.razaoSocial ?? '',
        cnpj: loja.cnpj ?? '',
        margem_padrao: loja.margemPadrao.replace('.', ','),
        estoque_minimo_padrao: String(loja.estoqueMinimoPadrao),
        desconto_maximo_vendedor: loja.descontoMaximoVendedor.replace('.', ','),
        parcelas_maximas: String(loja.parcelasMaximas),
        prazo_troca_dias: String(loja.prazoTrocaDias),
        controle_caixa: loja.controleCaixa,
        validade_vale_dias: String(loja.validadeValeDias),
    });

    const margem = lerDinheiro(data.margem_padrao);

    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('loja.update'), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Configurações da loja', href: '/loja' }]}>
            <Head title="Configurações da loja" />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho titulo="Configurações da loja" subtitulo={`Plano: ${loja.plano}`}>
                    <Button asChild variant="outline">
                        <a href={route('loja.exportar')}>
                            <Download /> Exportar dados
                        </a>
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={route('assinatura')}>
                            <CreditCard /> Assinatura
                        </Link>
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={route('fiscal.edit')}>
                            <ReceiptText /> Nota fiscal (NFC-e)
                        </Link>
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={route('certificado.edit')}>
                            <ShieldCheck /> Certificado digital e SEFAZ
                        </Link>
                    </Button>
                </Cabecalho>
                <AvisoSucesso />

                <form onSubmit={salvar} className="flex max-w-3xl flex-col gap-6">
                    <section className="bg-card grid gap-5 rounded-xl border p-6 sm:grid-cols-2">
                        <h2 className="text-base font-semibold sm:col-span-2">Dados da loja</h2>
                        <Campo
                            id="nome"
                            rotulo="Nome da loja"
                            erro={errors.nome}
                            className="sm:col-span-2"
                            ajuda="Aparece no menu, nas etiquetas e nos comprovantes."
                        >
                            <Input id="nome" className={classeCampo} value={data.nome} onChange={(e) => setData('nome', e.target.value)} required />
                        </Campo>
                        <Campo id="razao_social" rotulo="Razão social" erro={errors.razao_social}>
                            <Input
                                id="razao_social"
                                className={classeCampo}
                                value={data.razao_social}
                                onChange={(e) => setData('razao_social', e.target.value)}
                            />
                        </Campo>
                        <Campo id="cnpj" rotulo="CNPJ" erro={errors.cnpj}>
                            <Input
                                id="cnpj"
                                className={`${classeCampo} font-mono`}
                                value={data.cnpj}
                                onChange={(e) => setData('cnpj', mascaraCnpj(e.target.value))}
                            />
                        </Campo>
                    </section>

                    <section className="bg-card grid gap-5 rounded-xl border p-6 sm:grid-cols-2">
                        <h2 className="text-base font-semibold sm:col-span-2">Preço de venda</h2>
                        <Campo
                            id="margem_padrao"
                            rotulo="Margem padrão (%)"
                            erro={errors.margem_padrao}
                            ajuda="Usada para sugerir o preço de venda no cadastro e na entrada por nota."
                        >
                            <Input
                                id="margem_padrao"
                                className={`${classeCampo} text-right`}
                                value={data.margem_padrao}
                                onChange={(e) => setData('margem_padrao', e.target.value)}
                                inputMode="decimal"
                                required
                            />
                        </Campo>
                        <div className="bg-muted flex flex-col justify-center gap-1 rounded-lg p-4 text-sm">
                            <span className="text-muted-foreground text-xs">Exemplo</span>
                            <span>
                                Peça que custou <b>{dinheiro(24.9)}</b> sai por{' '}
                                <b>{Number.isFinite(margem) ? dinheiro(precoSugerido(24.9, margem)) : '—'}</b>
                            </span>
                            <span className="text-muted-foreground text-xs">O valor é arredondado para terminar em ,90.</span>
                        </div>
                    </section>

                    <section className="bg-card grid gap-5 rounded-xl border p-6 sm:grid-cols-2">
                        <h2 className="text-base font-semibold sm:col-span-2">Caixa</h2>
                        <Campo
                            id="desconto_maximo_vendedor"
                            rotulo="Desconto máximo do vendedor (%)"
                            erro={errors.desconto_maximo_vendedor}
                            ajuda="Acima disso, só o administrador dá desconto."
                        >
                            <Input
                                id="desconto_maximo_vendedor"
                                className={`${classeCampo} text-right`}
                                inputMode="decimal"
                                value={data.desconto_maximo_vendedor}
                                onChange={(e) => setData('desconto_maximo_vendedor', e.target.value)}
                                required
                            />
                        </Campo>
                        <Campo id="parcelas_maximas" rotulo="Parcelas sem juros no crédito" erro={errors.parcelas_maximas}>
                            <Input
                                id="parcelas_maximas"
                                type="number"
                                min={1}
                                max={12}
                                className={`${classeCampo} text-right`}
                                value={data.parcelas_maximas}
                                onChange={(e) => setData('parcelas_maximas', e.target.value)}
                                required
                            />
                        </Campo>
                        <Campo
                            id="prazo_troca_dias"
                            rotulo="Prazo de troca (dias)"
                            erro={errors.prazo_troca_dias}
                            ajuda="Depois disso, só o administrador registra a troca. Defeito não tem esse limite (CDC: 30 ou 90 dias)."
                        >
                            <Input
                                id="prazo_troca_dias"
                                type="number"
                                min={0}
                                max={365}
                                className={`${classeCampo} text-right`}
                                value={data.prazo_troca_dias}
                                onChange={(e) => setData('prazo_troca_dias', e.target.value)}
                                required
                            />
                        </Campo>
                        <Campo id="validade_vale_dias" rotulo="Validade do vale-troca (dias)" erro={errors.validade_vale_dias}>
                            <Input
                                id="validade_vale_dias"
                                type="number"
                                min={1}
                                className={`${classeCampo} text-right`}
                                value={data.validade_vale_dias}
                                onChange={(e) => setData('validade_vale_dias', e.target.value)}
                                required
                            />
                        </Campo>
                        <label className="flex items-start gap-3 text-sm sm:col-span-2">
                            <input
                                type="checkbox"
                                className="mt-1 size-4"
                                checked={data.controle_caixa}
                                onChange={(e) => setData('controle_caixa', e.target.checked)}
                            />
                            <span>
                                <b>Controle de caixa</b>
                                <span className="text-muted-foreground block">
                                    Abrir o caixa com o troco, registrar sangrias e suprimentos e fechar conferindo o dinheiro. Com ele ligado, só se
                                    vende com o caixa aberto.
                                </span>
                            </span>
                        </label>
                    </section>

                    <section className="bg-card grid gap-5 rounded-xl border p-6 sm:grid-cols-2">
                        <h2 className="text-base font-semibold sm:col-span-2">Estoque</h2>
                        <Campo
                            id="estoque_minimo_padrao"
                            rotulo="Estoque mínimo padrão"
                            erro={errors.estoque_minimo_padrao}
                            ajuda="Quantidade mínima de cada tamanho/cor. Cada produto pode ter o seu."
                        >
                            <Input
                                id="estoque_minimo_padrao"
                                type="number"
                                min={0}
                                className={`${classeCampo} text-right`}
                                value={data.estoque_minimo_padrao}
                                onChange={(e) => setData('estoque_minimo_padrao', e.target.value)}
                                required
                            />
                        </Campo>
                    </section>

                    <Button type="submit" className="h-11 self-start" disabled={processing}>
                        {processing && <LoaderCircle className="animate-spin" />}
                        Salvar configurações
                    </Button>
                </form>
            </div>
        </AppLayout>
    );
}
