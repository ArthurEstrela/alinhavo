import { Campo, classeCampo } from '@/components/campo';
import { EscolherArquivo } from '@/components/escolher-arquivo';
import { AvisoSucesso, Cabecalho } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { comContraste, contraste, corValida, misturar, textoSobre } from '@/lib/contraste';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ExternalLink, ImagePlus, LoaderCircle, Trash2 } from 'lucide-react';
import { type FormEventHandler, useEffect, useRef, useState } from 'react';

interface Fonte {
    valor: string;
    rotulo: string;
    titulo: string;
    texto: string;
    url: string;
}

interface Banner {
    id: number;
    url: string;
    titulo: string | null;
    subtitulo: string | null;
    link: string | null;
    ativo: boolean;
}

interface Props {
    aparencia: { corPrimaria: string; corDestaque: string; corFundo: string; fontes: string; logo: string | null };
    fontes: Fonte[];
    banners: Banner[];
    loja: { nome: string; url: string };
}

/** Paletas prontas para quem não quer escolher do zero. */
const PALETAS = [
    { nome: 'Grafite e dourado', primaria: '#1c1b19', destaque: '#c6a15b', fundo: '#faf8f4' },
    { nome: 'Rosé', primaria: '#8c4a5a', destaque: '#e8b4b8', fundo: '#fff8f6' },
    { nome: 'Oliva', primaria: '#4a5a3a', destaque: '#d4a373', fundo: '#f8f6ef' },
    { nome: 'Azul profundo', primaria: '#1f3a5f', destaque: '#f2b544', fundo: '#f7f9fc' },
    { nome: 'Terracota', primaria: '#a24a2c', destaque: '#f0c9a0', fundo: '#fcf7f2' },
    { nome: 'Preto e branco', primaria: '#111111', destaque: '#111111', fundo: '#ffffff' },
];

function CampoCor({ id, rotulo, valor, aoMudar, erro }: { id: string; rotulo: string; valor: string; aoMudar: (v: string) => void; erro?: string }) {
    const [texto, setTexto] = useState(valor);
    // Paleta pronta escolhida: o campo de texto acompanha.
    useEffect(() => {
        setTexto((t) => (t.toLowerCase() === valor ? t : valor));
    }, [valor]);
    return (
        <Campo id={id} rotulo={rotulo} erro={erro}>
            <div className="flex items-center gap-2">
                <input
                    type="color"
                    aria-label={rotulo}
                    value={corValida(valor) ? valor : '#000000'}
                    onChange={(e) => {
                        setTexto(e.target.value);
                        aoMudar(e.target.value);
                    }}
                    className="h-11 w-14 cursor-pointer rounded-md border bg-white p-1"
                />
                <Input
                    id={id}
                    className={`${classeCampo} font-mono uppercase`}
                    value={texto}
                    maxLength={7}
                    onChange={(e) => {
                        const v = e.target.value.startsWith('#') ? e.target.value : `#${e.target.value}`;
                        setTexto(v);
                        if (corValida(v)) aoMudar(v.toLowerCase());
                    }}
                />
            </div>
        </Campo>
    );
}

/** Prévia ao vivo, com as mesmas regras de contraste do site. */
function Previa({
    primaria,
    destaque,
    fundo,
    fonte,
    logo,
    nome,
}: {
    primaria: string;
    destaque: string;
    fundo: string;
    fonte: Fonte;
    logo: string | null;
    nome: string;
}) {
    const texto = textoSobre(fundo);
    const suave = misturar(texto, fundo, 0.62);
    const borda = misturar(texto, fundo, 0.14);
    const link = comContraste(primaria, fundo);
    const superficie = misturar('#ffffff', fundo, 0.7);

    return (
        <div
            className="overflow-hidden rounded-xl border shadow-sm"
            style={{ background: fundo, color: texto, fontFamily: `'${fonte.texto}', sans-serif` }}
        >
            <div className="px-4 py-1.5 text-center text-[11px] font-medium" style={{ background: primaria, color: textoSobre(primaria) }}>
                Frete grátis acima de R$ 299
            </div>
            <div className="flex items-center justify-between border-b px-4 py-3" style={{ borderColor: borda }}>
                {logo ? (
                    <img src={logo} alt="" className="h-8 w-auto max-w-32 object-contain" />
                ) : (
                    <span className="text-xl font-semibold" style={{ fontFamily: `'${fonte.titulo}', serif` }}>
                        {nome}
                    </span>
                )}
                <span className="text-xs" style={{ color: suave }}>
                    Feminino · Masculino · Infantil
                </span>
            </div>
            <div className="grid grid-cols-[1fr_1.1fr] gap-4 p-4">
                <div className="aspect-[3/4] rounded-lg" style={{ background: misturar(destaque, fundo, 0.35) }} />
                <div className="flex flex-col gap-2">
                    <span className="text-2xl leading-tight font-semibold" style={{ fontFamily: `'${fonte.titulo}', serif` }}>
                        Vestido midi de linho
                    </span>
                    <span className="font-semibold">R$ 189,90</span>
                    <span className="text-xs" style={{ color: suave }}>
                        ou 4x de R$ 47,48 sem juros
                    </span>
                    <div className="mt-1 flex gap-1.5">
                        {['P', 'M', 'G'].map((t, i) => (
                            <span
                                key={t}
                                className="rounded-md border px-2.5 py-1 text-xs"
                                style={
                                    i === 1
                                        ? { background: primaria, color: textoSobre(primaria), borderColor: primaria }
                                        : { borderColor: borda, background: superficie }
                                }
                            >
                                {t}
                            </span>
                        ))}
                    </div>
                    <span
                        className="mt-2 rounded-md py-2 text-center text-sm font-semibold"
                        style={{ background: primaria, color: textoSobre(primaria) }}
                    >
                        Adicionar à sacola
                    </span>
                    <span
                        className="rounded-full px-2.5 py-1 text-center text-[11px] font-semibold"
                        style={{ background: destaque, color: textoSobre(destaque) }}
                    >
                        Novidade
                    </span>
                    <span className="text-xs font-semibold" style={{ color: link }}>
                        Trocas e devoluções →
                    </span>
                </div>
            </div>
        </div>
    );
}

function NovoBanner() {
    const entrada = useRef<HTMLInputElement>(null);
    const { data, setData, post, processing, errors, reset } = useForm<{
        imagem: File | null;
        titulo: string;
        subtitulo: string;
        link: string;
        ativo: boolean;
    }>({
        imagem: null,
        titulo: '',
        subtitulo: '',
        link: '',
        ativo: true,
    });

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                post(route('site.banners.store'), {
                    forceFormData: true,
                    preserveScroll: true,
                    onSuccess: () => {
                        reset();
                        if (entrada.current) entrada.current.value = '';
                    },
                });
            }}
            className="grid gap-3 rounded-lg border border-dashed p-4 sm:grid-cols-2"
        >
            <div className="sm:col-span-2">
                <EscolherArquivo
                    ref={entrada}
                    accept="image/jpeg,image/png,image/webp"
                    aria-label="Imagem do banner"
                    rotulo="Escolher imagem"
                    arquivo={data.imagem}
                    onEscolher={(f) => setData('imagem', f)}
                />
                <p className="text-muted-foreground mt-1 text-xs">
                    Imagem deitada, de preferência 2100 × 800 pixels. No celular ela aparece cortada em pé: deixe o principal no centro.
                </p>
                {errors.imagem && <p className="text-destructive text-sm">{errors.imagem}</p>}
            </div>
            <Input
                placeholder="Título (opcional)"
                aria-label="Título"
                className="bg-white"
                value={data.titulo}
                onChange={(e) => setData('titulo', e.target.value)}
            />
            <Input
                placeholder="Link (opcional, ex.: /c/feminino)"
                aria-label="Link"
                className="bg-white"
                value={data.link}
                onChange={(e) => setData('link', e.target.value)}
            />
            <Input
                placeholder="Texto menor (opcional)"
                aria-label="Subtítulo"
                className="bg-white sm:col-span-2"
                value={data.subtitulo}
                onChange={(e) => setData('subtitulo', e.target.value)}
            />
            {errors.link && <p className="text-destructive text-sm sm:col-span-2">{errors.link}</p>}
            <Button className="self-start" disabled={processing || !data.imagem}>
                {processing ? <LoaderCircle className="animate-spin" /> : <ImagePlus />} Adicionar banner
            </Button>
        </form>
    );
}

export default function Aparencia({ aparencia, fontes, banners, loja }: Props) {
    const { data, setData, put, processing, errors } = useForm({
        cor_primaria: aparencia.corPrimaria,
        cor_destaque: aparencia.corDestaque,
        cor_fundo: aparencia.corFundo,
        fontes: aparencia.fontes,
    });
    const entradaLogo = useRef<HTMLInputElement>(null);
    const fonte = fontes.find((f) => f.valor === data.fontes) ?? fontes[0];
    const contrastePrimaria = contraste(data.cor_primaria, data.cor_fundo);

    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('site.aparencia.update'), { preserveScroll: true });
    };

    const moverBanner = (i: number, d: -1 | 1) => {
        const ordem = banners.map((b) => b.id);
        [ordem[i], ordem[i + d]] = [ordem[i + d], ordem[i]];
        router.put(route('site.banners.ordenar'), { ordem }, { preserveScroll: true });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Site', href: '/site' },
                { title: 'Aparência', href: '#' },
            ]}
        >
            <Head title="Aparência do site">
                {fontes.map((f) => (
                    <link key={f.valor} rel="stylesheet" href={f.url} />
                ))}
            </Head>
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo="Aparência do site"
                    subtitulo="Logo, cores e fontes com a cara da loja."
                    voltar={{ href: route('site.edit'), rotulo: 'Site' }}
                >
                    <Button asChild variant="outline">
                        <a href={loja.url} target="_blank" rel="noopener">
                            <ExternalLink /> Abrir o site
                        </a>
                    </Button>
                </Cabecalho>
                <AvisoSucesso />

                <div className="grid grid-cols-1 gap-6 xl:grid-cols-[1fr_26rem]">
                    <div className="flex min-w-0 flex-col gap-6">
                        <section className="bg-card flex flex-col gap-4 rounded-xl border p-6">
                            <h2 className="text-base font-semibold">Logo</h2>
                            <div className="flex flex-wrap items-center gap-4">
                                <div
                                    className="flex h-20 w-48 items-center justify-center rounded-lg border p-2"
                                    style={{ background: data.cor_fundo }}
                                >
                                    {aparencia.logo ? (
                                        <img src={aparencia.logo} alt="Logo" className="max-h-full max-w-full object-contain" />
                                    ) : (
                                        <span className="text-muted-foreground text-xs">Sem logo: aparece o nome</span>
                                    )}
                                </div>
                                <Button variant="outline" size="sm" onClick={() => entradaLogo.current?.click()}>
                                    <ImagePlus /> {aparencia.logo ? 'Trocar logo' : 'Enviar logo'}
                                </Button>
                                {aparencia.logo && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => router.delete(route('site.logo.destroy'), { preserveScroll: true })}
                                    >
                                        Remover
                                    </Button>
                                )}
                                <input
                                    ref={entradaLogo}
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp"
                                    className="hidden"
                                    onChange={(e) =>
                                        e.target.files?.[0] &&
                                        router.post(route('site.logo'), { logo: e.target.files[0] }, { forceFormData: true, preserveScroll: true })
                                    }
                                />
                            </div>
                            <p className="text-muted-foreground text-xs">
                                PNG com fundo transparente fica melhor. Ela aparece no topo do site, com até 48 pixels de altura.
                            </p>
                        </section>

                        <form onSubmit={salvar} className="bg-card flex flex-col gap-5 rounded-xl border p-6">
                            <h2 className="text-base font-semibold">Cores</h2>
                            <div className="flex flex-wrap gap-2">
                                {PALETAS.map((p) => (
                                    <button
                                        type="button"
                                        key={p.nome}
                                        onClick={() =>
                                            setData((d) => ({ ...d, cor_primaria: p.primaria, cor_destaque: p.destaque, cor_fundo: p.fundo }))
                                        }
                                        className="flex items-center gap-2 rounded-full border bg-white py-1 pr-3 pl-1 text-xs"
                                    >
                                        <span className="flex">
                                            {[p.primaria, p.destaque, p.fundo].map((c) => (
                                                <span key={c} className="-mr-1 size-5 rounded-full border border-white" style={{ background: c }} />
                                            ))}
                                        </span>
                                        <span className="ml-1">{p.nome}</span>
                                    </button>
                                ))}
                            </div>
                            <div className="grid gap-4 sm:grid-cols-3">
                                <CampoCor
                                    id="cor_primaria"
                                    rotulo="Principal (botões, faixa)"
                                    valor={data.cor_primaria}
                                    aoMudar={(v) => setData('cor_primaria', v)}
                                    erro={errors.cor_primaria}
                                />
                                <CampoCor
                                    id="cor_destaque"
                                    rotulo="Destaque (selos)"
                                    valor={data.cor_destaque}
                                    aoMudar={(v) => setData('cor_destaque', v)}
                                    erro={errors.cor_destaque}
                                />
                                <CampoCor
                                    id="cor_fundo"
                                    rotulo="Fundo"
                                    valor={data.cor_fundo}
                                    aoMudar={(v) => setData('cor_fundo', v)}
                                    erro={errors.cor_fundo}
                                />
                            </div>
                            <p className="text-muted-foreground text-xs">
                                O texto em cima de cada cor fica preto ou branco sozinho, o que der mais leitura.
                                {contrastePrimaria < 4.5 &&
                                    ' A cor principal está clara para usar como texto sobre o fundo: nos links o site usa um tom mais escuro dela.'}
                            </p>

                            <h2 className="mt-2 text-base font-semibold">Fontes</h2>
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                {fontes.map((f) => (
                                    <label
                                        key={f.valor}
                                        className={`flex cursor-pointer flex-col gap-1 rounded-lg border bg-white p-3 ${data.fontes === f.valor ? 'border-grafite ring-grafite ring-1' : ''}`}
                                    >
                                        <input
                                            type="radio"
                                            name="fontes"
                                            value={f.valor}
                                            checked={data.fontes === f.valor}
                                            onChange={() => setData('fontes', f.valor)}
                                            className="sr-only"
                                        />
                                        <span className="text-2xl" style={{ fontFamily: `'${f.titulo}', serif` }}>
                                            {f.rotulo}
                                        </span>
                                        <span className="text-muted-foreground text-xs" style={{ fontFamily: `'${f.texto}', sans-serif` }}>
                                            {f.titulo} + {f.texto}
                                        </span>
                                    </label>
                                ))}
                            </div>

                            <Button className="h-11 self-start" disabled={processing}>
                                {processing && <LoaderCircle className="animate-spin" />} Salvar aparência
                            </Button>
                        </form>

                        <section className="bg-card flex flex-col gap-4 rounded-xl border p-6">
                            <div>
                                <h2 className="text-base font-semibold">Banners da página inicial</h2>
                                <p className="text-muted-foreground text-sm">
                                    Passam sozinhos a cada 6 segundos. Sem banner, o site mostra o nome da loja na cor principal.
                                </p>
                            </div>
                            {banners.map((b, i) => (
                                <div key={b.id} className="flex flex-wrap items-center gap-4 rounded-lg border bg-white p-3">
                                    <img src={b.url} alt="" className="h-16 w-40 rounded object-cover" />
                                    <div className="min-w-0 flex-1 text-sm">
                                        <p className="truncate font-medium">{b.titulo ?? 'Sem título'}</p>
                                        <p className="text-muted-foreground truncate text-xs">{b.link ?? 'Sem link'}</p>
                                    </div>
                                    <label className="flex items-center gap-2 text-xs">
                                        <input
                                            type="checkbox"
                                            checked={b.ativo}
                                            onChange={(e) =>
                                                router.post(
                                                    route('site.banners.update', b.id),
                                                    { titulo: b.titulo, subtitulo: b.subtitulo, link: b.link, ativo: e.target.checked },
                                                    { preserveScroll: true },
                                                )
                                            }
                                        />{' '}
                                        No ar
                                    </label>
                                    <div className="flex">
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            className="size-8"
                                            disabled={i === 0}
                                            onClick={() => moverBanner(i, -1)}
                                            aria-label="Subir"
                                        >
                                            <ArrowUp />
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            className="size-8"
                                            disabled={i === banners.length - 1}
                                            onClick={() => moverBanner(i, 1)}
                                            aria-label="Descer"
                                        >
                                            <ArrowDown />
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            className="size-8"
                                            aria-label="Apagar banner"
                                            onClick={() =>
                                                confirm('Apagar este banner?') &&
                                                router.delete(route('site.banners.destroy', b.id), { preserveScroll: true })
                                            }
                                        >
                                            <Trash2 />
                                        </Button>
                                    </div>
                                </div>
                            ))}
                            {banners.length < 8 && <NovoBanner />}
                        </section>
                    </div>

                    <aside className="flex flex-col gap-2 xl:sticky xl:top-6 xl:self-start">
                        <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Prévia</p>
                        <Previa
                            primaria={data.cor_primaria}
                            destaque={data.cor_destaque}
                            fundo={data.cor_fundo}
                            fonte={fonte}
                            logo={aparencia.logo}
                            nome={loja.nome}
                        />
                        <p className="text-muted-foreground text-xs">
                            Mudou e gostou? Salve e{' '}
                            <a href={loja.url} target="_blank" rel="noopener" className="underline">
                                abra o site
                            </a>{' '}
                            para ver de verdade.
                        </p>
                        <Link href={route('site.edit')} className="text-dourado-texto mt-2 text-sm font-semibold">
                            ← Textos, WhatsApp e regras do site
                        </Link>
                    </aside>
                </div>
            </div>
        </AppLayout>
    );
}
