import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { CheckCircle2, Pencil, Plus } from 'lucide-react';

export interface UsuarioLinha {
    id: number;
    nome: string;
    email: string;
    perfil: 'administrador' | 'vendedor';
    perfilRotulo: string;
    ativo: boolean;
    criadoEm: string | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Usuários', href: '/usuarios' }];

export default function UsuariosIndex({ usuarios }: { usuarios: UsuarioLinha[] }) {
    const { auth, flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;

    const alternar = (usuario: UsuarioLinha) => {
        const acao = usuario.ativo ? 'inativar' : 'reativar';
        if (!window.confirm(`Deseja ${acao} o acesso de ${usuario.nome}?`)) return;
        router.patch(route('usuarios.situacao', usuario.id), {}, { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Usuários" />

            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div className="flex flex-col gap-1">
                        <h1 className="font-serif text-4xl font-semibold">Usuários</h1>
                        <p className="text-muted-foreground text-sm">Quem pode entrar no sistema de {auth.loja.nome}.</p>
                    </div>
                    <Button asChild className="h-11">
                        <Link href={route('usuarios.create')}>
                            <Plus /> Novo usuário
                        </Link>
                    </Button>
                </header>

                {flash.sucesso && (
                    <div className="flex items-center gap-2 rounded-lg bg-[#e3efe5] px-4 py-3 text-sm font-medium text-[#22552f]" role="status">
                        <CheckCircle2 className="size-4" /> {flash.sucesso}
                    </div>
                )}
                <InputError message={errors.situacao ?? errors.perfil} />

                <div className="bg-card relative overflow-x-auto rounded-xl border">
                    <table className="w-full min-w-[640px] border-collapse text-sm">
                        <thead>
                            <tr className="text-muted-foreground border-b text-left text-xs">
                                <th className="px-4 py-3 font-semibold">Nome</th>
                                <th className="px-4 py-3 font-semibold">Perfil</th>
                                <th className="px-4 py-3 font-semibold">Situação</th>
                                <th className="px-4 py-3 font-semibold">Desde</th>
                                <th className="px-4 py-3">
                                    <span className="sr-only">Ações</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {usuarios.map((u) => (
                                <tr key={u.id} className="border-b last:border-0">
                                    <td className="px-4 py-3">
                                        <div className="flex flex-col">
                                            <span className={u.ativo ? 'font-semibold' : 'text-muted-foreground font-semibold'}>
                                                {u.nome}
                                                {u.id === auth.user.id && <span className="text-muted-foreground font-normal"> (você)</span>}
                                            </span>
                                            <span className="text-muted-foreground text-xs">{u.email}</span>
                                        </div>
                                    </td>
                                    <td className="px-4 py-3">
                                        <span
                                            className={
                                                u.perfil === 'administrador'
                                                    ? 'bg-grafite rounded-md px-2 py-1 text-xs font-semibold text-[#e2c589]'
                                                    : 'bg-muted rounded-md px-2 py-1 text-xs font-semibold'
                                            }
                                        >
                                            {u.perfilRotulo}
                                        </span>
                                    </td>
                                    <td className="px-4 py-3">
                                        {u.ativo ? (
                                            <span className="font-semibold text-[#22552f]">Ativo</span>
                                        ) : (
                                            <span className="text-muted-foreground font-semibold">Inativo</span>
                                        )}
                                    </td>
                                    <td className="text-muted-foreground px-4 py-3">{u.criadoEm}</td>
                                    <td className="px-4 py-3">
                                        <div className="flex justify-end gap-2">
                                            <Button asChild variant="outline" size="sm">
                                                <Link href={route('usuarios.edit', u.id)}>
                                                    <Pencil /> Editar
                                                </Link>
                                            </Button>
                                            {u.id !== auth.user.id && (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() => alternar(u)}
                                                    className={u.ativo ? 'text-destructive hover:text-destructive' : ''}
                                                >
                                                    {u.ativo ? 'Inativar' : 'Reativar'}
                                                </Button>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </AppLayout>
    );
}
