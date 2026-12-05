import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';

type LoginForm = {
    email: string;
    password: string;
    remember: boolean;
};

interface LoginProps {
    status?: string;
    canResetPassword: boolean;
}

export default function Login({ status, canResetPassword }: LoginProps) {
    const { data, setData, post, processing, errors, reset } = useForm<LoginForm>({
        email: '',
        password: '',
        remember: false,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('login'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <AuthLayout title="Bem-vindo(a)" description="Entre com seu e-mail e senha para abrir o caixa.">
            <Head title="Entrar" />

            {status && <div className="rounded-md bg-[#e3efe5] px-4 py-3 text-sm font-medium text-[#22552f]">{status}</div>}

            <form className="flex flex-col gap-6" onSubmit={submit}>
                <div className="grid gap-2">
                    <Label htmlFor="email">E-mail</Label>
                    <Input
                        id="email"
                        type="email"
                        required
                        autoFocus
                        tabIndex={1}
                        autoComplete="email"
                        className="h-12 bg-white text-base"
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                    />
                    <InputError message={errors.email} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="password">Senha</Label>
                    <Input
                        id="password"
                        type="password"
                        required
                        tabIndex={2}
                        autoComplete="current-password"
                        className="h-12 bg-white text-base"
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                    />
                    <InputError message={errors.password} />
                </div>

                <div className="flex items-center justify-between gap-4">
                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="remember"
                            name="remember"
                            tabIndex={3}
                            checked={data.remember}
                            onCheckedChange={(v) => setData('remember', v === true)}
                        />
                        <Label htmlFor="remember" className="text-muted-foreground font-normal">
                            Manter conectado
                        </Label>
                    </div>
                    {canResetPassword && (
                        <TextLink href={route('password.request')} className="text-dourado-texto text-sm" tabIndex={5}>
                            Esqueci a senha
                        </TextLink>
                    )}
                </div>

                <Button type="submit" className="h-12 w-full text-base" tabIndex={4} disabled={processing}>
                    {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                    Entrar
                </Button>

                <p className="bg-dourado-claro rounded-md px-4 py-3 text-sm leading-relaxed text-[#4a3b1c]">
                    Dois perfis de acesso: <b>Administrador</b> (acesso total) e <b>Vendedor</b> (vendas, pagamentos e clientes).
                </p>
            </form>

            <p className="text-muted-foreground text-center text-xs">
                <Link href={route('termos')} className="underline">
                    Termos de Uso
                </Link>{' '}
                ·{' '}
                <Link href={route('privacidade')} className="underline">
                    Política de Privacidade
                </Link>
            </p>
        </AuthLayout>
    );
}
