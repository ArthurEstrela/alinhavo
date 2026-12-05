import { Campo, classeCampo } from '@/components/campo';
import { AvisoSucesso, Cabecalho } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { mascaraTelefone } from '@/lib/formato';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Copy, CreditCard, ExternalLink, LoaderCircle, Palette } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface Site {
    ativo: boolean;
    url: string;
    previa: string;
    faixa: string | null;
    sobre: string | null;
    trocas: string | null;
    whatsapp: string | null;
    instagram: string | null;
    mostrarEsgotados: boolean;
    estoqueSeguranca: number;
    reservaPixMinutos: number;
    plano: string;
    dominioProprio: string | null;
    enderecoPadrao: string;
    ipServidor: string | null;
}

function DominioProprio({ site }: { site: Site }) {
    const { data, setData, put, processing, errors } = useForm({ dominio: site.dominioProprio ?? '' });
    const [verificando, setVerificando] = useState(false);

    return (
        <section className="bg-card flex max-w-4xl flex-col gap-4 rounded-xl border p-6">
            <div>
                <h2 className="text-base font-semibold">Domínio próprio</h2>
                <p className="text-muted-foreground text-sm">
                    Opcional. Com um domínio da loja (como <b>minhaloja.com.br</b>), o site abre nele, com HTTPS automático. O endereço padrão
                    continua funcionando.
                </p>
            </div>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    put(route('site.dominio'), { preserveScroll: true });
                }}
                className="flex flex-wrap items-start gap-2"
            >
                <div>
                    <Input
                        aria-label="Domínio próprio"
                        placeholder="minhaloja.com.br"
                        className="h-11 w-72 bg-white font-mono"
                        value={data.dominio}
                        onChange={(e) => setData('dominio', e.target.value)}
                    />
                    {errors.dominio && <p className="text-destructive mt-1 text-sm">{errors.dominio}</p>}
                </div>
                <Button className="h-11" disabled={processing}>
                    {processing && <LoaderCircle className="animate-spin" />} Salvar domínio
                </Button>
            </form>
            {site.dominioProprio && (
                <div className="bg-muted/50 flex flex-col gap-2 rounded-lg p-4 text-sm">
                    <p>
                        No painel onde o domínio foi registrado (Registro.br, por exemplo), em <b>DNS</b>, crie:
                    </p>
                    <ul className="list-disc pl-5">
                        <li>
                            <code>www.{site.dominioProprio}</code> → registro <b>CNAME</b> para <code>{site.enderecoPadrao}</code>
                        </li>
                        <li>
                            <code>{site.dominioProprio}</code> → registro <b>A</b> para{' '}
                            <code>{site.ipServidor ?? 'o IP do servidor (peça ao suporte)'}</code>
                        </li>
                    </ul>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="self-start"
                        disabled={verificando}
                        onClick={() =>
                            router.post(
                                route('site.dominio.verificar'),
                                {},
                                { preserveScroll: true, onStart: () => setVerificando(true), onFinish: () => setVerificando(false) },
                            )
                        }
                    >
                        {verificando && <LoaderCircle className="animate-spin" />} Verificar o DNS
                    </Button>
                </div>
            )}
        </section>
    );
}

export default function SiteGeral({ site, semFotos }: { site: Site; semFotos: number }) {
    const { data, setData, put, processing, errors } = useForm({
        ativo: site.ativo,
        faixa: site.faixa ?? '',
        sobre: site.sobre ?? '',
        trocas: site.trocas ?? '',
        whatsapp: mascaraTelefone(site.whatsapp ?? ''),
        instagram: site.instagram ? `@${site.instagram}` : '',
        mostrar_esgotados: site.mostrarEsgotados,
        estoque_seguranca: String(site.estoqueSeguranca),
        reserva_pix_minutos: String(site.reservaPixMinutos),
    });
    const [copiado, setCopiado] = useState(false);
    const planoComSite = site.plano === 'loja_fisica_site';

    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('site.update'), { preserveScroll: true });
    };

    const area = 'border-input w-full rounded-md border bg-white px-3 py-2 text-sm';

    return (
        <AppLayout breadcrumbs={[{ title: 'Site', href: '/site' }]}>
            <Head title="Site" />
            <form onSubmit={salvar} className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho titulo="Site da loja" subtitulo="A loja virtual usa o mesmo estoque do balcão.">
                    <Button asChild variant="outline">
                        <Link href={route('site.aparencia')}>
                            <Palette /> Aparência
                        </Link>
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={route('site.pagamento')}>
                            <CreditCard /> Pagamento e entrega
                        </Link>
                    </Button>
                    <Button asChild variant="outline">
                        <a href={site.ativo ? site.url : site.previa} target="_blank" rel="noopener">
                            <ExternalLink /> {site.ativo ? 'Abrir o site' : 'Pré-visualizar'}
                        </a>
                    </Button>
                </Cabecalho>
                <AvisoSucesso />

                <section className="bg-card flex max-w-4xl flex-col gap-4 rounded-xl border p-6">
                    <div className="flex flex-wrap items-center gap-3 text-sm">
                        <span className="text-muted-foreground">Endereço:</span>
                        <code className="bg-muted rounded px-2 py-1">{site.url}</code>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => navigator.clipboard.writeText(site.url).then(() => setCopiado(true))}
                        >
                            <Copy /> {copiado ? 'Copiado' : 'Copiar'}
                        </Button>
                    </div>
                    <label className={`flex items-start gap-3 rounded-lg border p-4 text-sm ${planoComSite ? '' : 'opacity-60'}`}>
                        <input
                            type="checkbox"
                            disabled={!planoComSite}
                            checked={data.ativo}
                            onChange={(e) => setData('ativo', e.target.checked)}
                            className="mt-0.5 size-4 accent-[#1c1b19]"
                        />
                        <span>
                            <b>Site no ar</b>
                            <span className="text-muted-foreground block">
                                {planoComSite
                                    ? 'Desligado, só abre pelo link de pré-visualização (vale 2 horas).'
                                    : 'O site faz parte do plano Loja física + site. Fale com o suporte para mudar de plano.'}
                            </span>
                        </span>
                    </label>
                    {semFotos > 0 && (
                        <p className="rounded-lg bg-[#fbefd9] px-4 py-3 text-sm text-[#7a4b06]">
                            <b>{semFotos}</b> {semFotos === 1 ? 'produto marcado' : 'produtos marcados'} para o site sem foto. Eles aparecem só com o
                            nome.{' '}
                            <Link href={route('produtos.index')} className="font-semibold underline">
                                Ver produtos
                            </Link>
                        </p>
                    )}
                </section>

                <section className="bg-card grid max-w-4xl gap-5 rounded-xl border p-6 sm:grid-cols-2">
                    <h2 className="text-base font-semibold sm:col-span-2">Textos e contato</h2>
                    <Campo
                        id="faixa"
                        rotulo="Faixa do topo (opcional)"
                        erro={errors.faixa}
                        className="sm:col-span-2"
                        ajuda="Ex.: Frete grátis acima de R$ 299 · Até 4x sem juros"
                    >
                        <Input
                            id="faixa"
                            maxLength={120}
                            className={classeCampo}
                            value={data.faixa}
                            onChange={(e) => setData('faixa', e.target.value)}
                        />
                    </Campo>
                    <Campo id="whatsapp" rotulo="WhatsApp" erro={errors.whatsapp} ajuda="Aparece no botão verde do site.">
                        <Input
                            id="whatsapp"
                            inputMode="tel"
                            className={classeCampo}
                            value={data.whatsapp}
                            onChange={(e) => setData('whatsapp', mascaraTelefone(e.target.value))}
                        />
                    </Campo>
                    <Campo id="instagram" rotulo="Instagram" erro={errors.instagram}>
                        <Input
                            id="instagram"
                            placeholder="@minhaloja"
                            className={classeCampo}
                            value={data.instagram}
                            onChange={(e) => setData('instagram', e.target.value)}
                        />
                    </Campo>
                    <Campo id="sobre" rotulo="Sobre a loja" erro={errors.sobre} className="sm:col-span-2">
                        <textarea
                            id="sobre"
                            rows={4}
                            maxLength={3000}
                            className={area}
                            value={data.sobre}
                            onChange={(e) => setData('sobre', e.target.value)}
                        />
                    </Campo>
                    <Campo
                        id="trocas"
                        rotulo="Trocas e devoluções"
                        erro={errors.trocas}
                        className="sm:col-span-2"
                        ajuda="Pelo Código de Defesa do Consumidor, compra pela internet pode ser devolvida em até 7 dias depois do recebimento."
                    >
                        <textarea
                            id="trocas"
                            rows={5}
                            maxLength={5000}
                            className={area}
                            value={data.trocas}
                            onChange={(e) => setData('trocas', e.target.value)}
                        />
                    </Campo>
                </section>

                <section className="bg-card grid max-w-4xl gap-5 rounded-xl border p-6 sm:grid-cols-2">
                    <h2 className="text-base font-semibold sm:col-span-2">Estoque no site</h2>
                    <Campo
                        id="estoque_seguranca"
                        rotulo="Estoque de segurança (peças)"
                        erro={errors.estoque_seguranca}
                        ajuda="Por tamanho e cor. Com 1, a última peça só vende no balcão: evita vender no site o que acabou de sair na loja."
                    >
                        <Input
                            id="estoque_seguranca"
                            type="number"
                            min={0}
                            max={50}
                            className={classeCampo}
                            value={data.estoque_seguranca}
                            onChange={(e) => setData('estoque_seguranca', e.target.value)}
                        />
                    </Campo>
                    <Campo
                        id="reserva_pix_minutos"
                        rotulo="Reserva do Pix (minutos)"
                        erro={errors.reserva_pix_minutos}
                        ajuda="Tempo que as peças ficam guardadas esperando o Pix ser pago."
                    >
                        <Input
                            id="reserva_pix_minutos"
                            type="number"
                            min={10}
                            max={1440}
                            className={classeCampo}
                            value={data.reserva_pix_minutos}
                            onChange={(e) => setData('reserva_pix_minutos', e.target.value)}
                        />
                    </Campo>
                    <label className="flex items-start gap-3 text-sm sm:col-span-2">
                        <input
                            type="checkbox"
                            checked={data.mostrar_esgotados}
                            onChange={(e) => setData('mostrar_esgotados', e.target.checked)}
                            className="mt-0.5 size-4 accent-[#1c1b19]"
                        />
                        <span>
                            <b>Mostrar produtos esgotados</b>{' '}
                            <span className="text-muted-foreground">(com o selo "Esgotado"; desligado, eles somem do site)</span>
                        </span>
                    </label>
                </section>

                <Button className="h-11 self-start" disabled={processing}>
                    {processing && <LoaderCircle className="animate-spin" />} Salvar
                </Button>
            </form>
            <div className="px-6 pb-8 md:px-8">
                <DominioProprio site={site} />
            </div>
        </AppLayout>
    );
}
