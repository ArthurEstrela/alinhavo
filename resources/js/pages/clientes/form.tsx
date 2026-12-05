import { Campo, classeCampo } from '@/components/campo';
import { Cabecalho, Tabela, Td, Th } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { dinheiro, mascaraCpf, mascaraTelefone } from '@/lib/formato';
import { type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Download, LoaderCircle, ShieldCheck, UserX } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';
import { type Cliente } from './index';

interface Historico {
    total: number;
    compras: number;
    ultima: string | null;
    lista: { id: number; numero: string; quando: string; canal: string; pecas: number; total: number; vendedor: string; cancelada: boolean }[];
}

interface ValeCliente {
    id: number;
    codigo: string;
    valor: number;
    saldo: number;
    validade: string;
    situacao: string;
}

function ValesCliente({ vales }: { vales: ValeCliente[] }) {
    if (vales.length === 0) return null;
    const rotulo: Record<string, string> = { ativo: 'ativo', usado: 'sem saldo', vencido: 'vencido', cancelado: 'cancelado' };
    return (
        <section className="flex max-w-3xl flex-col gap-2">
            <h2 className="font-serif text-2xl font-semibold">Vales-troca</h2>
            {vales.map((v) => (
                <p
                    key={v.id}
                    className={`bg-card flex justify-between gap-3 rounded-lg border px-4 py-2 text-sm ${v.situacao === 'ativo' ? '' : 'opacity-60'}`}
                >
                    <span>
                        <b className="font-mono">{v.codigo}</b> · {rotulo[v.situacao]} · até {v.validade}
                    </span>
                    <span className="font-mono">
                        {dinheiro(v.saldo)} <span className="text-muted-foreground">de {dinheiro(v.valor)}</span>
                    </span>
                </p>
            ))}
        </section>
    );
}

/** RF35: o que o cliente já comprou (loja e, na fase 2, site). */
function HistoricoCompras({ historico }: { historico: Historico }) {
    return (
        <section className="flex max-w-3xl flex-col gap-3">
            <h2 className="font-serif text-2xl font-semibold">Compras</h2>
            {historico.compras === 0 ? (
                <p className="text-muted-foreground text-sm">Nenhuma compra ainda.</p>
            ) : (
                <>
                    <p className="text-sm">
                        <b>{historico.compras}</b> {historico.compras === 1 ? 'compra' : 'compras'} · <b>{dinheiro(historico.total)}</b> no total ·
                        última em {historico.ultima} · ticket médio {dinheiro(historico.total / historico.compras)}
                    </p>
                    <Tabela minimo={560}>
                        <thead>
                            <tr>
                                <Th>Venda</Th>
                                <Th>Quando</Th>
                                <Th>Canal</Th>
                                <Th>Vendedor</Th>
                                <Th direita>Peças</Th>
                                <Th direita>Total</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {historico.lista.map((v) => (
                                <tr key={v.id} className={v.cancelada ? 'opacity-60' : ''}>
                                    <Td>
                                        <Link href={route('vendas.show', v.id)} className="text-dourado-texto font-mono font-semibold">
                                            {v.numero}
                                        </Link>
                                        {v.cancelada && <span className="ml-2 text-xs text-[#8a2a1b]">cancelada</span>}
                                    </Td>
                                    <Td>{v.quando}</Td>
                                    <Td>{v.canal}</Td>
                                    <Td>{v.vendedor}</Td>
                                    <Td direita className="font-mono">
                                        {v.pecas}
                                    </Td>
                                    <Td direita className="font-mono">
                                        {dinheiro(v.total)}
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Tabela>
                </>
            )}
        </section>
    );
}

/** LGPD: o cliente pode pedir cópia dos dados ou a exclusão (só administrador). */
function DadosPessoais({ cliente }: { cliente: Cliente }) {
    const [excluindo, setExcluindo] = useState(false);
    const form = useForm({ confirmacao: '' });

    return (
        <section className="bg-card flex max-w-3xl flex-col gap-3 rounded-xl border p-6">
            <h2 className="flex items-center gap-2 text-base font-semibold">
                <ShieldCheck className="size-4" /> Dados pessoais (LGPD)
            </h2>
            <p className="text-muted-foreground text-sm">
                Se o cliente pedir, baixe a cópia do que a loja guarda sobre ele ou exclua os dados pessoais.
            </p>
            <div className="flex flex-wrap gap-2">
                <Button asChild variant="outline">
                    <a href={route('clientes.dados', cliente.id)}>
                        <Download /> Baixar cópia dos dados
                    </a>
                </Button>
                {!excluindo && (
                    <Button variant="outline" onClick={() => setExcluindo(true)}>
                        <UserX /> Excluir dados pessoais
                    </Button>
                )}
            </div>
            {excluindo && (
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.delete(route('clientes.anonimizar', cliente.id));
                    }}
                    className="flex flex-col gap-3 rounded-lg border border-[#e7c4bb] bg-[#fbf1ee] p-4 text-sm"
                >
                    <p>
                        Nome, CPF, telefone e e-mail de <b>{cliente.nome}</b> serão apagados de vez. As compras continuam nos relatórios, sem
                        identificação. O CPF que já saiu em nota fiscal continua no XML da nota, porque a lei fiscal exige.{' '}
                        <b>Não dá para desfazer.</b>
                    </p>
                    <label className="flex flex-col gap-1.5">
                        Digite <b>EXCLUIR</b> para confirmar
                        <Input
                            autoFocus
                            className="h-10 max-w-48 bg-white"
                            value={form.data.confirmacao}
                            onChange={(e) => form.setData('confirmacao', e.target.value.toUpperCase())}
                        />
                    </label>
                    {form.errors.confirmacao && <p className="text-destructive">{form.errors.confirmacao}</p>}
                    <div className="flex gap-2">
                        <Button variant="destructive" disabled={form.processing || form.data.confirmacao !== 'EXCLUIR'}>
                            Excluir os dados
                        </Button>
                        <Button type="button" variant="ghost" onClick={() => setExcluindo(false)}>
                            Cancelar
                        </Button>
                    </div>
                </form>
            )}
        </section>
    );
}

export default function ClienteForm({ cliente, historico, vales = [] }: { cliente: Cliente | null; historico?: Historico; vales?: ValeCliente[] }) {
    const editando = cliente !== null;
    const { auth } = usePage<SharedData>().props;
    const { data, setData, post, put, processing, errors } = useForm({
        nome: cliente?.nome ?? '',
        cpf: cliente?.cpf ?? '',
        telefone: cliente?.telefone ?? '',
        email: cliente?.email ?? '',
    });

    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        if (editando) put(route('clientes.update', cliente.id));
        else post(route('clientes.store'));
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Clientes', href: '/clientes' },
                { title: editando ? 'Editar' : 'Novo', href: '#' },
            ]}
        >
            <Head title={editando ? `Editar ${cliente.nome}` : 'Novo cliente'} />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho titulo={editando ? 'Editar cliente' : 'Novo cliente'} voltar={{ href: route('clientes.index'), rotulo: 'Clientes' }} />

                <form onSubmit={salvar} className="bg-card grid max-w-3xl gap-5 rounded-xl border p-6 sm:grid-cols-2">
                    <Campo id="nome" rotulo="Nome completo" erro={errors.nome} className="sm:col-span-2">
                        <Input
                            id="nome"
                            className={classeCampo}
                            value={data.nome}
                            onChange={(e) => setData('nome', e.target.value)}
                            required
                            autoFocus
                        />
                    </Campo>
                    <Campo id="cpf" rotulo="CPF" erro={errors.cpf}>
                        <Input
                            id="cpf"
                            className={`${classeCampo} font-mono`}
                            value={data.cpf}
                            onChange={(e) => setData('cpf', mascaraCpf(e.target.value))}
                            inputMode="numeric"
                            placeholder="000.000.000-00"
                            required
                        />
                    </Campo>
                    <Campo id="telefone" rotulo="Telefone / WhatsApp" erro={errors.telefone}>
                        <Input
                            id="telefone"
                            className={classeCampo}
                            value={data.telefone}
                            onChange={(e) => setData('telefone', mascaraTelefone(e.target.value))}
                            inputMode="tel"
                            placeholder="(64) 9 0000-0000"
                            required
                        />
                    </Campo>
                    <Campo id="email" rotulo="E-mail (opcional)" erro={errors.email} className="sm:col-span-2">
                        <Input
                            id="email"
                            type="email"
                            className={classeCampo}
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                        />
                    </Campo>

                    <div className="flex gap-3 sm:col-span-2">
                        <Button type="submit" className="h-11" disabled={processing}>
                            {processing && <LoaderCircle className="animate-spin" />}
                            {editando ? 'Salvar alterações' : 'Cadastrar cliente'}
                        </Button>
                        <Button asChild variant="outline" className="h-11">
                            <Link href={route('clientes.index')}>Cancelar</Link>
                        </Button>
                    </div>
                </form>

                {historico && <HistoricoCompras historico={historico} />}
                <ValesCliente vales={vales} />
                {editando && auth.user.eAdministrador && !cliente.anonimizado && <DadosPessoais cliente={cliente} />}
            </div>
        </AppLayout>
    );
}
