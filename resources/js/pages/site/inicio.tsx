import { RodapeSite, TopoSite } from '@/components/site/topo';
import { dinheiro } from '@/lib/formato';
import { Head, Link } from '@inertiajs/react';
import { BarChart3, Check, FileText, Grid3x3, Receipt, ScanBarcode, ShoppingBag, Store } from 'lucide-react';

interface Plano {
    valor: string;
    rotulo: string;
    preco: number;
}

interface Props {
    planos: Plano[];
    testeDias: number;
    cadastroAberto: boolean;
    whatsapp: string | null;
    email: string | null;
}

const recursos = [
    {
        icone: ScanBarcode,
        titulo: 'A nota do fornecedor entra pelo código de barras',
        texto: 'Leia o código do DANFE e o sistema busca a nota na SEFAZ, com fornecedor, peças, tamanhos, cores e custo. Você confere, põe o preço de venda e o estoque está pronto.',
    },
    {
        icone: Grid3x3,
        titulo: 'Estoque por tamanho e cor',
        texto: 'Grade de verdade: P, M, G, 36 a 46, a cor de cada peça. Aviso de tamanho acabando, ajuste com motivo e histórico de tudo o que entrou e saiu.',
    },
    {
        icone: ShoppingBag,
        titulo: 'Caixa rápido no balcão',
        texto: 'Leitor de código de barras, busca por nome, cliente pelo CPF, desconto com limite para o vendedor, Pix, cartão parcelado e dinheiro com troco.',
    },
    {
        icone: Receipt,
        titulo: 'NFC-e na hora da venda',
        texto: 'A nota do consumidor sai junto com a venda, com QR code na bobina de 80 mm. Se a SEFAZ cair, sai em contingência e o sistema transmite depois.',
    },
    {
        icone: BarChart3,
        titulo: 'Relatórios que respondem',
        texto: 'Quanto vendeu, quanto lucrou, o que mais sai, quem vende mais, o que está acabando e o histórico de compras de cada cliente.',
    },
    {
        icone: Store,
        titulo: 'Site próprio no mesmo estoque',
        texto: 'No plano com site, a loja virtual usa o mesmo estoque do balcão: vendeu na loja, o site já sabe. Pix e cartão pelo Mercado Pago, frete e etiqueta pelo Melhor Envio, domínio próprio.',
    },
];

const passos = [
    ['Crie a conta', 'Nome da loja, seu e-mail e uma senha. A loja já vem com as categorias de moda e as grades de tamanho.'],
    ['Cadastre os produtos', 'Pela próxima nota do fornecedor, por uma planilha do Excel ou um a um.'],
    ['Comece a vender', 'Abra o caixa no computador da loja. Funciona no navegador, sem instalar nada.'],
];

const perguntas = [
    [
        'Preciso instalar alguma coisa?',
        'Não. O Alinhavo funciona no navegador (Chrome, Edge). O leitor de código de barras USB funciona como teclado, e a impressora térmica de 80 mm imprime direto do navegador.',
    ],
    [
        'Preciso de certificado digital?',
        'Para buscar as notas dos fornecedores na SEFAZ e emitir NFC-e, sim: o e-CNPJ A1 da loja. Sem ele dá para usar o resto, inclusive importar o XML da nota.',
    ],
    [
        'E se a internet cair?',
        'O sistema roda na internet, então a loja precisa de conexão. Se for só a SEFAZ que estiver fora do ar, a venda sai normalmente e a NFC-e vai em contingência.',
    ],
    ['Meus dados são meus?', 'Sim. A qualquer momento você baixa tudo (produtos, clientes, vendas e os XML das notas) numa planilha do Excel.'],
    ['Tem fidelidade?', 'Não. Você paga mês a mês e cancela quando quiser.'],
];

export default function SiteInicio({ planos, testeDias, cadastroAberto, whatsapp, email }: Props) {
    const chamada = cadastroAberto ? (
        <Link
            href={route('cadastro')}
            className="bg-dourado text-grafite inline-flex h-12 items-center rounded-md px-6 text-base font-semibold hover:brightness-105"
        >
            Testar grátis por {testeDias} dias
        </Link>
    ) : whatsapp ? (
        <a
            href={`https://wa.me/${whatsapp}`}
            target="_blank"
            rel="noopener noreferrer"
            className="bg-dourado text-grafite inline-flex h-12 items-center rounded-md px-6 text-base font-semibold"
        >
            Falar pelo WhatsApp
        </a>
    ) : null;

    return (
        <div className="bg-background text-foreground min-h-svh">
            <Head title="Alinhavo – sistema para lojas de moda">
                <meta
                    name="description"
                    content="Caixa, estoque por tamanho e cor, NFC-e e a nota do fornecedor entrando pelo código de barras. Sistema para lojas de roupas, calçados e acessórios."
                />
            </Head>
            <TopoSite cadastroAberto={cadastroAberto} />

            {/* Abertura */}
            <section className="bg-grafite text-[#ede7db]">
                <div className="mx-auto grid max-w-6xl items-center gap-12 px-6 py-16 md:grid-cols-[1.1fr_1fr] md:py-24">
                    <div className="flex flex-col gap-6">
                        <span className="text-xs tracking-[0.2em] text-[#b9b0a0]">SISTEMA PARA LOJAS DE MODA</span>
                        <h1 className="font-serif text-5xl leading-[1.05] font-semibold md:text-6xl">
                            A nota do fornecedor chega. <span className="text-dourado">O estoque se arruma sozinho.</span>
                        </h1>
                        <p className="max-w-xl text-lg leading-relaxed text-[#d6cfc2]">
                            Caixa, estoque por tamanho e cor, NFC-e e relatórios num sistema só, feito para loja de roupa, calçado e acessório.
                        </p>
                        <div className="flex flex-wrap items-center gap-4">
                            {chamada}
                            <span className="text-sm text-[#b9b0a0]">Sem cartão de crédito. Sem fidelidade.</span>
                        </div>
                    </div>

                    {/* Ilustração: a conferência da nota */}
                    <div aria-hidden className="rounded-2xl border border-[#3a3833] bg-[#f6f4f0] p-5 text-[#1c1b19] shadow-2xl">
                        <div className="flex items-center justify-between border-b border-[#e4ded3] pb-3">
                            <div>
                                <p className="text-xs text-[#7d7668]">Nota 000.482.117 · lida pelo código de barras</p>
                                <p className="font-semibold">Confecções Exemplo Ltda</p>
                            </div>
                            <span className="shrink-0 rounded-full bg-[#e3efe5] px-2.5 py-1 text-xs font-semibold whitespace-nowrap text-[#22552f]">
                                SEFAZ ✓
                            </span>
                        </div>
                        <div className="flex flex-col gap-3 py-4 text-sm">
                            {[
                                ['Camiseta básica algodão', 'Preta', ['P', 4], ['M', 6], ['G', 4]],
                                ['Calça jeans skinny', 'Azul escuro', ['38', 3], ['40', 3], ['42', 2]],
                            ].map(([nome, cor, ...tamanhos]) => (
                                <div key={nome as string} className="rounded-lg border border-[#e4ded3] bg-white p-3">
                                    <p className="font-medium">
                                        {nome as string} <span className="text-[#7d7668]">· {cor as string}</span>
                                    </p>
                                    <div className="mt-2 flex gap-2">
                                        {(tamanhos as [string, number][]).map(([t, q]) => (
                                            <span key={t} className="rounded-md bg-[#f1ece2] px-2.5 py-1 font-mono text-xs">
                                                {t} <b>{q}</b>
                                            </span>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </div>
                        <div className="flex items-center justify-between rounded-lg bg-[#1c1b19] px-4 py-3 text-sm text-[#ede7db]">
                            <span>22 peças conferidas</span>
                            <span className="text-dourado font-semibold">Somar ao estoque →</span>
                        </div>
                    </div>
                </div>
            </section>

            {/* Recursos */}
            <section id="recursos" className="mx-auto max-w-6xl scroll-mt-20 px-6 py-20">
                <h2 className="max-w-2xl font-serif text-4xl font-semibold">Tudo o que a loja faz no dia a dia, sem planilha paralela.</h2>
                <div className="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    {recursos.map(({ icone: Icone, titulo, texto }) => (
                        <article key={titulo} className="bg-card flex flex-col gap-3 rounded-xl border p-6">
                            <Icone className="text-dourado-texto size-6" />
                            <h3 className="text-base font-semibold">{titulo}</h3>
                            <p className="text-muted-foreground text-sm leading-relaxed">{texto}</p>
                        </article>
                    ))}
                </div>
            </section>

            {/* Como começa */}
            <section className="border-y bg-[#efebe3]">
                <div className="mx-auto max-w-6xl px-6 py-20">
                    <h2 className="font-serif text-4xl font-semibold">Começa hoje.</h2>
                    <ol className="mt-10 grid gap-8 md:grid-cols-3">
                        {passos.map(([titulo, texto], i) => (
                            <li key={titulo} className="flex flex-col gap-2">
                                <span className="text-dourado-texto font-serif text-5xl font-semibold">{i + 1}</span>
                                <h3 className="text-base font-semibold">{titulo}</h3>
                                <p className="text-muted-foreground text-sm leading-relaxed">{texto}</p>
                            </li>
                        ))}
                    </ol>
                </div>
            </section>

            {/* Preços */}
            <section id="precos" className="mx-auto max-w-6xl scroll-mt-20 px-6 py-20">
                <h2 className="font-serif text-4xl font-semibold">Preço simples, por loja.</h2>
                <p className="text-muted-foreground mt-2">
                    {testeDias} dias grátis para testar. Depois, mensalidade sem fidelidade. Usuários à vontade.
                </p>
                <div className="mt-10 grid gap-5 md:grid-cols-2">
                    {planos.map((p, i) => (
                        <article
                            key={p.valor}
                            className={`flex flex-col gap-5 rounded-2xl border p-8 ${i === 1 ? 'bg-grafite text-[#ede7db]' : 'bg-card'}`}
                        >
                            <div>
                                <h3 className="text-lg font-semibold">{p.rotulo}</h3>
                                <p className="mt-3 font-serif text-5xl font-semibold">
                                    {dinheiro(p.preco)}
                                    <span className={`ml-1 font-sans text-base font-normal ${i === 1 ? 'text-[#b9b0a0]' : 'text-muted-foreground'}`}>
                                        /mês
                                    </span>
                                </p>
                            </div>
                            <ul className="flex flex-col gap-2 text-sm">
                                {[
                                    'Caixa (PDV) e NFC-e',
                                    'Estoque por tamanho e cor',
                                    'Nota do fornecedor pelo código de barras',
                                    'Clientes, fornecedores e relatórios',
                                    ...(i === 1
                                        ? ['Site próprio no mesmo estoque', 'Pix, cartão e etiquetas de frete', 'Cores, fontes e logo da loja']
                                        : []),
                                ].map((item) => (
                                    <li key={item} className="flex items-start gap-2">
                                        <Check className={`mt-0.5 size-4 shrink-0 ${i === 1 ? 'text-dourado' : 'text-[#22552f]'}`} /> {item}
                                    </li>
                                ))}
                            </ul>
                            {cadastroAberto && (
                                <Link
                                    href={route('cadastro', { plano: p.valor })}
                                    className={`mt-auto inline-flex h-11 items-center justify-center rounded-md font-semibold ${i === 1 ? 'bg-dourado text-grafite' : 'bg-grafite text-white'}`}
                                >
                                    Começar o teste grátis
                                </Link>
                            )}
                        </article>
                    ))}
                </div>
            </section>

            {/* Perguntas */}
            <section className="border-t bg-[#efebe3]">
                <div className="mx-auto max-w-3xl px-6 py-20">
                    <h2 className="font-serif text-4xl font-semibold">Perguntas frequentes</h2>
                    <div className="mt-8 flex flex-col divide-y rounded-xl border bg-white">
                        {perguntas.map(([pergunta, resposta]) => (
                            <details key={pergunta} className="group px-6 py-4">
                                <summary className="flex cursor-pointer list-none items-center justify-between gap-4 font-medium">
                                    {pergunta}
                                    <span className="text-dourado-texto transition-transform group-open:rotate-45">+</span>
                                </summary>
                                <p className="text-muted-foreground mt-2 text-sm leading-relaxed">{resposta}</p>
                            </details>
                        ))}
                    </div>
                </div>
            </section>

            {/* Fechamento */}
            <section className="bg-grafite text-[#ede7db]">
                <div className="mx-auto flex max-w-6xl flex-col items-start gap-6 px-6 py-16 md:flex-row md:items-center md:justify-between">
                    <div className="flex items-center gap-4">
                        <FileText className="text-dourado size-8 shrink-0" />
                        <p className="font-serif text-3xl font-semibold">Menos digitação, mais tempo no balcão.</p>
                    </div>
                    {chamada}
                </div>
            </section>

            <RodapeSite email={email} whatsapp={whatsapp} />
        </div>
    );
}
