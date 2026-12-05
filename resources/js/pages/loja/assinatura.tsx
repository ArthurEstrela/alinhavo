import { Cabecalho, Tabela, Td, Th, Vazio } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { corFatura, type FaturaTela, rotuloFatura } from '@/lib/fatura';
import { dinheiro } from '@/lib/formato';
import { Head } from '@inertiajs/react';
import { Copy, ExternalLink } from 'lucide-react';
import { useState } from 'react';

interface Assinatura {
    plano: string;
    valorMensal: number;
    diaVencimento: number;
    gratisAte: string | null;
    cancelada: boolean;
}

export default function AssinaturaLoja({
    assinatura,
    faturas,
    pix,
    carencia,
}: {
    assinatura: Assinatura | null;
    faturas: FaturaTela[];
    pix: { chave: string | null; favorecido: string | null; contato: string | null };
    carencia: number;
}) {
    const [copiado, setCopiado] = useState(false);
    const abertas = faturas.filter((f) => f.situacao === 'aberta' || f.situacao === 'vencida');
    const semLink = abertas.some((f) => !f.link);

    const copiar = async () => {
        if (!pix.chave) return;
        await navigator.clipboard.writeText(pix.chave);
        setCopiado(true);
        setTimeout(() => setCopiado(false), 2000);
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Configurações da loja', href: '/loja' },
                { title: 'Assinatura', href: '#' },
            ]}
        >
            <Head title="Assinatura" />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo="Assinatura"
                    subtitulo="A mensalidade do sistema Alinhavo."
                    voltar={{ href: route('loja.edit'), rotulo: 'Configurações da loja' }}
                />

                {assinatura ? (
                    <section className="bg-card grid max-w-4xl gap-4 rounded-xl border p-6 sm:grid-cols-3">
                        <div>
                            <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Plano</p>
                            <p className="mt-1 font-semibold">{assinatura.plano}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Mensalidade</p>
                            <p className="mt-1 font-serif text-2xl font-semibold">{dinheiro(assinatura.valorMensal)}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Vencimento</p>
                            <p className="mt-1 font-semibold">Todo dia {assinatura.diaVencimento}</p>
                        </div>
                        {assinatura.gratisAte && (
                            <p className="rounded-lg bg-[#e3efe5] px-4 py-3 text-sm text-[#22552f] sm:col-span-3">
                                Período grátis até <b>{assinatura.gratisAte}</b>. A primeira fatura aparece aqui alguns dias antes.
                            </p>
                        )}
                        {assinatura.cancelada && (
                            <p className="bg-muted rounded-lg px-4 py-3 text-sm sm:col-span-3">
                                Assinatura cancelada: nenhuma fatura nova será gerada.
                            </p>
                        )}
                    </section>
                ) : (
                    <p className="text-muted-foreground max-w-4xl text-sm">A mensalidade desta loja ainda não foi cadastrada.</p>
                )}

                {abertas.length > 0 && semLink && pix.chave && (
                    <section className="bg-card flex max-w-4xl flex-col gap-3 rounded-xl border p-6">
                        <h2 className="text-base font-semibold">Como pagar</h2>
                        <p className="text-sm">
                            Pague pelo Pix abaixo, no valor da fatura.{' '}
                            {pix.contato && (
                                <>
                                    Depois, mande o comprovante para <b>{pix.contato}</b>.
                                </>
                            )}
                        </p>
                        <div className="flex flex-wrap items-center gap-3">
                            <code className="bg-muted rounded-md px-3 py-2 font-mono text-sm">{pix.chave}</code>
                            <Button variant="outline" size="sm" onClick={copiar}>
                                <Copy /> {copiado ? 'Copiado!' : 'Copiar chave'}
                            </Button>
                            {pix.favorecido && <span className="text-muted-foreground text-sm">Favorecido: {pix.favorecido}</span>}
                        </div>
                    </section>
                )}

                {abertas.length > 0 && semLink && !pix.chave && (
                    <p className="bg-dourado-claro text-dourado-texto max-w-4xl rounded-lg px-4 py-3 text-sm">
                        Para pagar, fale com o suporte do Alinhavo{pix.contato ? `: ${pix.contato}` : '.'}
                    </p>
                )}

                <section className="flex max-w-4xl flex-col gap-3">
                    <h2 className="text-base font-semibold">Faturas</h2>
                    {faturas.length === 0 ? (
                        <Vazio mensagem="Nenhuma fatura ainda." />
                    ) : (
                        <Tabela minimo={620}>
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
                                {faturas.map((f) => (
                                    <tr key={f.id}>
                                        <Td className="font-medium">{f.referencia}</Td>
                                        <Td>{f.vencimento}</Td>
                                        <Td direita className="font-mono">
                                            {dinheiro(f.valor)}
                                        </Td>
                                        <Td>
                                            <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${corFatura[f.situacao]}`}>
                                                {rotuloFatura(f)}
                                            </span>
                                        </Td>
                                        <Td direita>
                                            {f.link && (f.situacao === 'aberta' || f.situacao === 'vencida') && (
                                                <Button asChild size="sm">
                                                    <a href={f.link} target="_blank" rel="noopener noreferrer">
                                                        Pagar <ExternalLink />
                                                    </a>
                                                </Button>
                                            )}
                                        </Td>
                                    </tr>
                                ))}
                            </tbody>
                        </Tabela>
                    )}
                    <p className="text-muted-foreground text-xs">
                        Se uma fatura ficar {carencia} dias vencida, o acesso ao sistema é suspenso até o pagamento ser confirmado. Nenhum dado é
                        apagado.
                    </p>
                </section>
            </div>
        </AppLayout>
    );
}
