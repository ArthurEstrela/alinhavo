import { AvisoSucesso, Cabecalho, Tabela, Td, Th } from '@/components/pagina';
import { type AssinaturaPlataforma, CobrancaDaLoja } from '@/components/plataforma-cobranca';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import PlataformaLayout from '@/layouts/plataforma-layout';
import { type FaturaTela } from '@/lib/fatura';
import { useForm } from '@inertiajs/react';
import { KeyRound, LoaderCircle, PauseCircle, PlayCircle } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface Loja {
    id: number;
    nome: string;
    cnpj: string | null;
    plano: string;
    ativa: boolean;
    criadaEm: string;
    razaoSocial: string | null;
    municipio: string | null;
    telefone: string | null;
    nfceAtiva: boolean;
    ambiente: string;
    certificado: { titular: string; validoAte: string; vencido: boolean } | null;
    motivoSuspensao: string | null;
    suspensaEm: string | null;
}

interface Usuario {
    id: number;
    nome: string;
    email: string;
    perfil: string;
    ativo: boolean;
    ultimoAcesso: string | null;
}

interface Evento {
    id: number;
    acao: string;
    detalhe: string | null;
    quem: string;
    quando: string;
}

function Dado({ rotulo, children }: { rotulo: string; children: React.ReactNode }) {
    return (
        <div>
            <dt className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">{rotulo}</dt>
            <dd className="mt-0.5">{children}</dd>
        </div>
    );
}

function TrocarSenha({ loja, usuario }: { loja: number; usuario: Usuario }) {
    const [aberto, setAberto] = useState(false);
    const { data, setData, put, processing, errors, reset } = useForm({ senha: '' });
    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('plataforma.lojas.usuarios.senha', [loja, usuario.id]), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setAberto(false);
            },
        });
    };

    if (!aberto) {
        return (
            <Button size="sm" variant="outline" onClick={() => setAberto(true)}>
                <KeyRound /> Nova senha
            </Button>
        );
    }

    return (
        <form onSubmit={salvar} className="flex flex-wrap items-start gap-2">
            <div>
                <Input
                    autoFocus
                    aria-label={`Nova senha de ${usuario.nome}`}
                    placeholder="Nova senha"
                    autoComplete="off"
                    className="h-9 w-40 bg-white font-mono"
                    value={data.senha}
                    onChange={(e) => setData('senha', e.target.value)}
                />
                {errors.senha && <p className="text-destructive mt-1 text-xs">{errors.senha}</p>}
            </div>
            <Button size="sm" disabled={processing}>
                Salvar
            </Button>
            <Button size="sm" type="button" variant="ghost" onClick={() => setAberto(false)}>
                Cancelar
            </Button>
        </form>
    );
}

export default function LojaPlataforma({
    loja,
    numeros,
    usuarios,
    eventos,
    assinatura,
    faturas,
    cobranca,
}: {
    loja: Loja;
    assinatura: AssinaturaPlataforma | null;
    faturas: FaturaTela[];
    cobranca: { gateway: string; carencia: number; precoPlano: number; suspensaPorCobranca: boolean };
    numeros: Record<'produtos' | 'clientes' | 'vendas30' | 'notasEntrada' | 'nfce', number>;
    usuarios: Usuario[];
    eventos: Evento[];
}) {
    const suspensao = useForm({ motivo: '' });
    const reativacao = useForm({});
    const [suspendendo, setSuspendendo] = useState(false);

    const suspender: FormEventHandler = (e) => {
        e.preventDefault();
        suspensao.post(route('plataforma.lojas.suspender', loja.id), {
            preserveScroll: true,
            onSuccess: () => {
                suspensao.reset();
                setSuspendendo(false);
            },
        });
    };

    return (
        <PlataformaLayout titulo={loja.nome}>
            <Cabecalho
                titulo={loja.nome}
                subtitulo={`${loja.plano} · desde ${loja.criadaEm}`}
                voltar={{ href: route('plataforma.lojas.index'), rotulo: 'Lojas' }}
            >
                {loja.ativa ? (
                    !suspendendo && (
                        <Button variant="outline" onClick={() => setSuspendendo(true)}>
                            <PauseCircle /> Suspender
                        </Button>
                    )
                ) : (
                    <Button
                        disabled={reativacao.processing}
                        onClick={() => reativacao.post(route('plataforma.lojas.reativar', loja.id), { preserveScroll: true })}
                    >
                        {reativacao.processing ? <LoaderCircle className="animate-spin" /> : <PlayCircle />} Reativar
                    </Button>
                )}
            </Cabecalho>
            <AvisoSucesso />

            {!loja.ativa && (
                <p className="rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm text-[#8a2a1b]">
                    <b>Suspensa em {loja.suspensaEm}.</b> Motivo: {loja.motivoSuspensao?.replace(/\.$/, '')}. Ninguém da loja consegue entrar; os
                    dados continuam guardados.
                </p>
            )}

            {suspendendo && (
                <form onSubmit={suspender} className="flex flex-col gap-3 rounded-xl border border-[#e7c4bb] bg-[#fbf1ee] p-5">
                    <p className="text-sm">
                        <b>Suspender {loja.nome}?</b> Todo mundo da loja sai do sistema na próxima tela e não consegue entrar até você reativar. Nada
                        é apagado.
                    </p>
                    <Input
                        autoFocus
                        aria-label="Motivo da suspensão"
                        placeholder="Motivo (ex.: mensalidade de novembro em aberto)"
                        className="h-11 bg-white"
                        value={suspensao.data.motivo}
                        onChange={(e) => suspensao.setData('motivo', e.target.value)}
                    />
                    {suspensao.errors.motivo && <p className="text-destructive text-sm">{suspensao.errors.motivo}</p>}
                    <div className="flex gap-2">
                        <Button variant="destructive" disabled={suspensao.processing}>
                            {suspensao.processing && <LoaderCircle className="animate-spin" />} Suspender a loja
                        </Button>
                        <Button type="button" variant="ghost" onClick={() => setSuspendendo(false)}>
                            Cancelar
                        </Button>
                    </div>
                </form>
            )}

            <div className="grid gap-4 sm:grid-cols-5">
                {(
                    [
                        ['Produtos', numeros.produtos],
                        ['Clientes', numeros.clientes],
                        ['Vendas (30 dias)', numeros.vendas30],
                        ['Notas de entrada', numeros.notasEntrada],
                        ['NFC-e autorizadas', numeros.nfce],
                    ] as const
                ).map(([rotulo, valor]) => (
                    <div key={rotulo} className="bg-card rounded-xl border px-5 py-4">
                        <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">{rotulo}</p>
                        <p className="font-serif text-3xl font-semibold">{valor}</p>
                    </div>
                ))}
            </div>

            <section className="bg-card rounded-xl border p-6">
                <h2 className="mb-4 text-base font-semibold">Dados</h2>
                <dl className="grid gap-4 text-sm sm:grid-cols-3">
                    <Dado rotulo="Razão social">{loja.razaoSocial ?? '—'}</Dado>
                    <Dado rotulo="CNPJ">{loja.cnpj ?? '—'}</Dado>
                    <Dado rotulo="Cidade">{loja.municipio ?? '—'}</Dado>
                    <Dado rotulo="Telefone">{loja.telefone ?? '—'}</Dado>
                    <Dado rotulo="NFC-e">{loja.nfceAtiva ? `Ligada (${loja.ambiente})` : 'Desligada'}</Dado>
                    <Dado rotulo="Certificado A1">
                        {loja.certificado ? (
                            <span className={loja.certificado.vencido ? 'font-semibold text-[#8a2a1b]' : ''}>
                                {loja.certificado.vencido ? 'Vencido em' : 'Válido até'} {loja.certificado.validoAte}
                            </span>
                        ) : (
                            'Não enviado'
                        )}
                    </Dado>
                </dl>
            </section>

            <CobrancaDaLoja loja={loja.id} assinatura={assinatura} faturas={faturas} cobranca={cobranca} />

            <section className="flex flex-col gap-3">
                <h2 className="text-base font-semibold">Usuários</h2>
                <Tabela minimo={760}>
                    <thead>
                        <tr>
                            <Th>Nome</Th>
                            <Th>Perfil</Th>
                            <Th>Último acesso</Th>
                            <Th></Th>
                        </tr>
                    </thead>
                    <tbody>
                        {usuarios.map((u) => (
                            <tr key={u.id}>
                                <Td>
                                    <span className="font-medium">{u.nome}</span>
                                    {!u.ativo && <span className="text-muted-foreground ml-2 text-xs">(inativo)</span>}
                                    <span className="text-muted-foreground block text-xs">{u.email}</span>
                                </Td>
                                <Td>{u.perfil}</Td>
                                <Td className="whitespace-nowrap">{u.ultimoAcesso ?? <span className="text-muted-foreground">nunca</span>}</Td>
                                <Td direita>
                                    <TrocarSenha loja={loja.id} usuario={u} />
                                </Td>
                            </tr>
                        ))}
                    </tbody>
                </Tabela>
            </section>

            <section className="flex flex-col gap-3">
                <h2 className="text-base font-semibold">Histórico</h2>
                <ol className="bg-card divide-y rounded-xl border text-sm">
                    {eventos.map((e) => (
                        <li key={e.id} className="flex flex-wrap justify-between gap-2 px-5 py-3">
                            <span>
                                <b>{e.acao.charAt(0).toUpperCase() + e.acao.slice(1)}</b>
                                {e.detalhe && <span className="text-muted-foreground"> · {e.detalhe}</span>}
                            </span>
                            <span className="text-muted-foreground text-xs">
                                {e.quem} · {e.quando}
                            </span>
                        </li>
                    ))}
                </ol>
            </section>
        </PlataformaLayout>
    );
}
