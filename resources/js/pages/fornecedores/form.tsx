import { Campo, classeCampo } from '@/components/campo';
import { Cabecalho } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { mascaraCnpj, mascaraTelefone } from '@/lib/formato';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';
import { type Fornecedor } from './index';

type Sugestao = { cnpj: string; razaoSocial: string; nota: number | null };

export default function FornecedorForm({ fornecedor, sugestao }: { fornecedor: Fornecedor | null; sugestao?: Sugestao }) {
    const editando = fornecedor !== null;
    const { data, setData, post, put, processing, errors } = useForm({
        cnpj: fornecedor?.cnpj ?? sugestao?.cnpj ?? '',
        razao_social: fornecedor?.razaoSocial ?? sugestao?.razaoSocial ?? '',
        nota: sugestao?.nota ?? null,
        nome_fantasia: fornecedor?.nomeFantasia ?? '',
        telefone: fornecedor?.telefone ?? '',
        email: fornecedor?.email ?? '',
    });

    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        if (editando) put(route('fornecedores.update', fornecedor.id));
        else post(route('fornecedores.store'));
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Fornecedores', href: '/fornecedores' },
                { title: editando ? 'Editar' : 'Novo', href: '#' },
            ]}
        >
            <Head title={editando ? `Editar ${fornecedor.razaoSocial}` : 'Novo fornecedor'} />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo={editando ? 'Editar fornecedor' : 'Novo fornecedor'}
                    voltar={{ href: route('fornecedores.index'), rotulo: 'Fornecedores' }}
                />

                <form onSubmit={salvar} className="bg-card grid max-w-3xl gap-5 rounded-xl border p-6 sm:grid-cols-2">
                    <Campo id="cnpj" rotulo="CNPJ" erro={errors.cnpj} ajuda="Aceita também o CNPJ com letras.">
                        <Input
                            id="cnpj"
                            className={`${classeCampo} font-mono`}
                            value={data.cnpj}
                            onChange={(e) => setData('cnpj', mascaraCnpj(e.target.value))}
                            placeholder="00.000.000/0000-00"
                            required
                            autoFocus
                        />
                    </Campo>
                    <Campo id="razao_social" rotulo="Razão social" erro={errors.razao_social}>
                        <Input
                            id="razao_social"
                            className={classeCampo}
                            value={data.razao_social}
                            onChange={(e) => setData('razao_social', e.target.value)}
                            required
                        />
                    </Campo>
                    <Campo id="nome_fantasia" rotulo="Nome fantasia (opcional)" erro={errors.nome_fantasia}>
                        <Input
                            id="nome_fantasia"
                            className={classeCampo}
                            value={data.nome_fantasia}
                            onChange={(e) => setData('nome_fantasia', e.target.value)}
                        />
                    </Campo>
                    <Campo id="telefone" rotulo="Telefone" erro={errors.telefone}>
                        <Input
                            id="telefone"
                            className={classeCampo}
                            value={data.telefone}
                            onChange={(e) => setData('telefone', mascaraTelefone(e.target.value))}
                            inputMode="tel"
                        />
                    </Campo>
                    <Campo id="email" rotulo="E-mail" erro={errors.email} className="sm:col-span-2">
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
                            {editando ? 'Salvar alterações' : 'Cadastrar fornecedor'}
                        </Button>
                        <Button asChild variant="outline" className="h-11">
                            <Link href={route('fornecedores.index')}>Cancelar</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
