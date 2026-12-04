import { Campo, classeCampo } from '@/components/campo';
import { Cabecalho } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle, X } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';
import { type Categoria } from './index';

const modelos: { rotulo: string; grade: string[] }[] = [
    { rotulo: 'P ao GG', grade: ['P', 'M', 'G', 'GG'] },
    { rotulo: 'PP ao XGG', grade: ['PP', 'P', 'M', 'G', 'GG', 'XGG'] },
    { rotulo: '34 ao 48', grade: ['34', '36', '38', '40', '42', '44', '46', '48'] },
    { rotulo: 'Infantil 1 ao 16', grade: ['1', '2', '3', '4', '6', '8', '10', '12', '14', '16'] },
    { rotulo: 'Bebê', grade: ['RN', 'P', 'M', 'G'] },
    { rotulo: 'Calçados 33 ao 44', grade: ['33', '34', '35', '36', '37', '38', '39', '40', '41', '42', '43', '44'] },
];

export default function CategoriaForm({ categoria }: { categoria: Categoria | null }) {
    const editando = categoria !== null;
    const { data, setData, post, put, processing, errors } = useForm({
        nome: categoria?.nome ?? '',
        atributo1: categoria?.atributo1 ?? 'Tamanho',
        atributo2: categoria?.atributo2 ?? 'Cor',
        grade: categoria?.grade ?? ([] as string[]),
        usa_validade: categoria?.usaValidade ?? false,
    });
    const [novoValor, setNovoValor] = useState('');

    const adicionar = (valores: string[]) => {
        const atuais = new Set(data.grade.map((g) => g.toLowerCase()));
        const novos = valores.map((v) => v.trim()).filter((v) => v && !atuais.has(v.toLowerCase()));
        if (novos.length) setData('grade', [...data.grade, ...novos]);
    };

    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        if (editando) put(route('categorias.update', categoria.id));
        else post(route('categorias.store'));
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Categorias', href: '/categorias' },
                { title: editando ? 'Editar' : 'Nova', href: '#' },
            ]}
        >
            <Head title={editando ? `Editar ${categoria.nome}` : 'Nova categoria'} />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo={editando ? 'Editar categoria' : 'Nova categoria'}
                    voltar={{ href: route('categorias.index'), rotulo: 'Categorias' }}
                />

                <form onSubmit={salvar} className="bg-card flex max-w-3xl flex-col gap-6 rounded-xl border p-6">
                    <Campo id="nome" rotulo="Nome da categoria" erro={errors.nome}>
                        <Input
                            id="nome"
                            className={classeCampo}
                            value={data.nome}
                            onChange={(e) => setData('nome', e.target.value)}
                            placeholder="Ex.: Camisetas"
                            required
                            autoFocus
                        />
                    </Campo>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <Campo id="atributo1" rotulo="Primeiro atributo" erro={errors.atributo1} ajuda="Deixe em branco se o produto não varia.">
                            <Input
                                id="atributo1"
                                className={classeCampo}
                                value={data.atributo1}
                                onChange={(e) => setData('atributo1', e.target.value)}
                                placeholder="Tamanho"
                            />
                        </Campo>
                        <Campo id="atributo2" rotulo="Segundo atributo" erro={errors.atributo2} ajuda="Opcional. Em moda, normalmente a cor.">
                            <Input
                                id="atributo2"
                                className={classeCampo}
                                value={data.atributo2}
                                onChange={(e) => setData('atributo2', e.target.value)}
                                placeholder="Cor"
                            />
                        </Campo>
                    </div>

                    <div className="grid gap-3">
                        <span className="text-sm font-medium">Grade de {data.atributo1 ? data.atributo1.toLowerCase() : 'valores'}</span>
                        <p className="text-muted-foreground -mt-2 text-xs">
                            Os valores aparecem prontos para marcar no cadastro do produto. Sem grade, o valor é digitado livre.
                        </p>
                        <div className="flex min-h-11 flex-wrap items-center gap-2 rounded-lg border bg-white p-2">
                            {data.grade.map((g) => (
                                <span
                                    key={g}
                                    className="bg-grafite flex items-center gap-1 rounded-md py-1 pr-1 pl-2.5 text-sm font-semibold text-white"
                                >
                                    {g}
                                    <button
                                        type="button"
                                        aria-label={`Remover ${g}`}
                                        onClick={() =>
                                            setData(
                                                'grade',
                                                data.grade.filter((x) => x !== g),
                                            )
                                        }
                                        className="rounded p-0.5 hover:bg-white/20"
                                    >
                                        <X className="size-3.5" />
                                    </button>
                                </span>
                            ))}
                            <input
                                aria-label="Novo valor da grade"
                                value={novoValor}
                                onChange={(e) => setNovoValor(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter' || e.key === ',') {
                                        e.preventDefault();
                                        adicionar(novoValor.split(','));
                                        setNovoValor('');
                                    }
                                }}
                                onBlur={() => {
                                    adicionar(novoValor.split(','));
                                    setNovoValor('');
                                }}
                                placeholder={data.grade.length ? 'Adicionar…' : 'Digite e tecle Enter (ex.: P, M, G)'}
                                className="min-w-40 flex-1 bg-transparent px-1 text-sm outline-none"
                            />
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <span className="text-muted-foreground text-xs leading-7">Modelos:</span>
                            {modelos.map((m) => (
                                <button
                                    key={m.rotulo}
                                    type="button"
                                    onClick={() => setData('grade', m.grade)}
                                    className="bg-muted hover:bg-accent rounded-md px-2.5 py-1 text-xs font-medium"
                                >
                                    {m.rotulo}
                                </button>
                            ))}
                        </div>
                    </div>

                    <label className="flex items-start gap-3 rounded-lg border p-4">
                        <Checkbox checked={data.usa_validade} onCheckedChange={(v) => setData('usa_validade', v === true)} className="mt-0.5" />
                        <span className="flex flex-col gap-1">
                            <span className="text-sm font-semibold">Controlar validade e lote</span>
                            <span className="text-muted-foreground text-xs">
                                Para cosméticos e perfumes, no futuro. Em roupas e calçados, deixe desmarcado.
                            </span>
                        </span>
                    </label>

                    <div className="flex gap-3">
                        <Button type="submit" className="h-11" disabled={processing}>
                            {processing && <LoaderCircle className="animate-spin" />}
                            {editando ? 'Salvar alterações' : 'Cadastrar categoria'}
                        </Button>
                        <Button asChild variant="outline" className="h-11">
                            <Link href={route('categorias.index')}>Cancelar</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
