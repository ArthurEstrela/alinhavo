import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

export default function Aceite({
    versao,
    atualizacao,
    termos,
    privacidade,
}: {
    versao: string;
    atualizacao: boolean;
    termos: string;
    privacidade: string;
}) {
    const { auth } = usePage<SharedData>().props;
    const { data, setData, post, processing, errors } = useForm({ aceito: false as boolean });

    const aceitar: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('termos.aceitar'));
    };

    return (
        <div className="bg-background min-h-svh">
            <Head title="Termos de Uso" />
            <header className="bg-grafite">
                <div className="mx-auto flex max-w-4xl items-center justify-between px-6 py-4">
                    <span className="text-dourado font-serif text-2xl font-semibold">Alinhavo</span>
                    <Link href={route('logout')} method="post" as="button" className="text-sm text-[#ede7db]">
                        Sair
                    </Link>
                </div>
            </header>
            <main className="mx-auto flex max-w-4xl flex-col gap-6 px-6 py-10">
                <div>
                    <h1 className="font-serif text-4xl font-semibold">{atualizacao ? 'Os termos mudaram' : 'Antes de começar'}</h1>
                    <p className="text-muted-foreground mt-2 text-sm">
                        {atualizacao
                            ? `Publicamos uma nova versão (${versao}) dos Termos de Uso e da Política de Privacidade. Leia e aceite para continuar.`
                            : `Como administrador da ${auth.loja?.nome ?? 'loja'}, leia e aceite os Termos de Uso e a Política de Privacidade em nome da loja.`}
                    </p>
                </div>

                <section className="bg-card max-h-[42vh] overflow-y-auto rounded-xl border p-6">
                    <div className="texto-legal" dangerouslySetInnerHTML={{ __html: termos }} />
                </section>
                <section className="bg-card max-h-[42vh] overflow-y-auto rounded-xl border p-6">
                    <div className="texto-legal" dangerouslySetInnerHTML={{ __html: privacidade }} />
                </section>

                {auth.user.eAdministrador ? (
                    <form onSubmit={aceitar} className="flex flex-col gap-4">
                        <label className="flex items-start gap-3 text-sm">
                            <input
                                type="checkbox"
                                checked={data.aceito}
                                onChange={(e) => setData('aceito', e.target.checked)}
                                className="mt-0.5 size-4 accent-[#1c1b19]"
                            />
                            <span>
                                Li e aceito os <b>Termos de Uso</b> e a <b>Política de Privacidade</b> em nome da {auth.loja?.nome ?? 'loja'}.
                            </span>
                        </label>
                        <InputError message={errors.aceito} />
                        <Button className="h-11 self-start" disabled={processing || !data.aceito}>
                            {processing && <LoaderCircle className="animate-spin" />} Aceitar e continuar
                        </Button>
                    </form>
                ) : (
                    <p className="text-muted-foreground text-sm">O administrador da loja precisa aceitar estes termos.</p>
                )}
            </main>
        </div>
    );
}
