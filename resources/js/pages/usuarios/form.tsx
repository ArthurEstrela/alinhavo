import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';
import { type UsuarioLinha } from './index';

interface FormProps {
    usuario: UsuarioLinha | null;
    perfis: { valor: string; rotulo: string }[];
}

const descricaoPerfil: Record<string, string> = {
    administrador: 'Acesso total: cadastros, entrada de mercadoria, ajustes de estoque, cancelamentos, usuários e relatórios.',
    vendedor: 'Cadastra e consulta clientes, consulta produtos, registra vendas e pagamentos.',
};

export default function UsuarioForm({ usuario, perfis }: FormProps) {
    const editando = usuario !== null;

    const { data, setData, post, put, processing, errors } = useForm({
        name: usuario?.nome ?? '',
        email: usuario?.email ?? '',
        perfil: usuario?.perfil ?? 'vendedor',
        password: '',
        password_confirmation: '',
    });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Usuários', href: '/usuarios' },
        { title: editando ? 'Editar' : 'Novo', href: '#' },
    ];

    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        if (editando) {
            put(route('usuarios.update', usuario.id));
        } else {
            post(route('usuarios.store'));
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={editando ? `Editar ${usuario.nome}` : 'Novo usuário'} />

            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <header className="flex flex-col gap-1">
                    <Link href={route('usuarios.index')} className="text-dourado-texto text-sm font-semibold">
                        ← Usuários
                    </Link>
                    <h1 className="font-serif text-4xl font-semibold">{editando ? 'Editar usuário' : 'Novo usuário'}</h1>
                </header>

                <form onSubmit={salvar} className="bg-card flex max-w-2xl flex-col gap-6 rounded-xl border p-6">
                    <div className="grid gap-2">
                        <Label htmlFor="name">Nome completo</Label>
                        <Input id="name" className="h-11" value={data.name} onChange={(e) => setData('name', e.target.value)} required autoFocus />
                        <InputError message={errors.name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="email">E-mail de acesso</Label>
                        <Input
                            id="email"
                            type="email"
                            className="h-11"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            required
                        />
                        <InputError message={errors.email} />
                    </div>

                    <fieldset className="grid gap-2">
                        <legend className="mb-2 text-sm font-medium">Perfil</legend>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {perfis.map((p) => (
                                <label
                                    key={p.valor}
                                    className={`flex cursor-pointer flex-col gap-1 rounded-lg border p-4 ${
                                        data.perfil === p.valor ? 'border-grafite ring-grafite ring-1' : ''
                                    }`}
                                >
                                    <span className="flex items-center gap-2 text-sm font-semibold">
                                        <input
                                            type="radio"
                                            name="perfil"
                                            value={p.valor}
                                            checked={data.perfil === p.valor}
                                            onChange={() => setData('perfil', p.valor as typeof data.perfil)}
                                            className="accent-[#1c1b19]"
                                        />
                                        {p.rotulo}
                                    </span>
                                    <span className="text-muted-foreground text-xs leading-relaxed">{descricaoPerfil[p.valor]}</span>
                                </label>
                            ))}
                        </div>
                        <InputError message={errors.perfil} />
                    </fieldset>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="password">{editando ? 'Nova senha (opcional)' : 'Senha inicial'}</Label>
                            <Input
                                id="password"
                                type="password"
                                className="h-11"
                                autoComplete="new-password"
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                required={!editando}
                            />
                            <InputError message={errors.password} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">Confirme a senha</Label>
                            <Input
                                id="password_confirmation"
                                type="password"
                                className="h-11"
                                autoComplete="new-password"
                                value={data.password_confirmation}
                                onChange={(e) => setData('password_confirmation', e.target.value)}
                                required={!editando}
                            />
                        </div>
                    </div>
                    {editando && <p className="text-muted-foreground -mt-3 text-xs">Deixe em branco para manter a senha atual.</p>}

                    <div className="flex gap-3">
                        <Button type="submit" className="h-11" disabled={processing}>
                            {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                            {editando ? 'Salvar alterações' : 'Cadastrar usuário'}
                        </Button>
                        <Button asChild variant="outline" className="h-11">
                            <Link href={route('usuarios.index')}>Cancelar</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
