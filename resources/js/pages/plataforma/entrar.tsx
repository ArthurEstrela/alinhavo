import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

export default function EntrarPlataforma() {
    const { data, setData, post, processing, errors, reset } = useForm({ email: '', password: '' });

    const entrar: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('plataforma.entrar'), { onFinish: () => reset('password') });
    };

    return (
        <AuthLayout title="Plataforma" description="Acesso de quem administra o Alinhavo. Lojas entram pela tela normal.">
            <Head title="Plataforma" />
            <form className="flex flex-col gap-6" onSubmit={entrar}>
                <div className="grid gap-2">
                    <Label htmlFor="email">E-mail</Label>
                    <Input
                        id="email"
                        type="email"
                        required
                        autoFocus
                        autoComplete="username"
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
                        autoComplete="current-password"
                        className="h-12 bg-white text-base"
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                    />
                    <InputError message={errors.password} />
                </div>
                <Button type="submit" className="h-12 text-base" disabled={processing}>
                    {processing && <LoaderCircle className="animate-spin" />} Entrar
                </Button>
            </form>
        </AuthLayout>
    );
}
