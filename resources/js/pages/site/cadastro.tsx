import { Campo, classeCampo } from '@/components/campo';
import { TopoSite } from '@/components/site/topo';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dinheiro, mascaraCnpj, mascaraTelefone } from '@/lib/formato';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface Plano {
    valor: string;
    rotulo: string;
    preco: number;
}

export default function Cadastro({ planos, testeDias }: { planos: Plano[]; testeDias: number }) {
    const planoInicial = new URLSearchParams(typeof window !== 'undefined' ? window.location.search : '').get('plano');
    const { data, setData, post, processing, errors } = useForm({
        nome: '',
        cnpj: '',
        telefone: '',
        plano: planos.some((p) => p.valor === planoInicial) ? planoInicial! : planos[0].valor,
        admin_nome: '',
        admin_email: '',
        admin_senha: '',
        senha_confirmacao: '',
        aceito: false as boolean,
        site: '',
    });

    const enviar: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('cadastro.store'));
    };

    return (
        <div className="bg-background min-h-svh">
            <Head title="Criar conta – Alinhavo" />
            <TopoSite cadastroAberto={false} />
            <main className="mx-auto grid max-w-5xl gap-10 px-6 py-12 md:grid-cols-[1fr_1.3fr]">
                <div className="flex flex-col gap-4">
                    <h1 className="font-serif text-5xl leading-tight font-semibold">Teste grátis por {testeDias} dias.</h1>
                    <p className="text-muted-foreground">Sem cartão de crédito. No fim do teste, a mensalidade só começa se você quiser continuar.</p>
                    <ul className="text-muted-foreground mt-2 flex flex-col gap-2 text-sm">
                        <li>• A loja já vem com as categorias de moda e as grades de tamanho.</li>
                        <li>• Cadastre os vendedores depois, cada um com o seu acesso.</li>
                        <li>• Seus dados são seus: dá para baixar tudo quando quiser.</li>
                    </ul>
                </div>

                <form onSubmit={enviar} className="bg-card flex flex-col gap-5 rounded-2xl border p-6 md:p-8">
                    {/* Campo escondido contra robôs */}
                    <input
                        type="text"
                        name="site"
                        tabIndex={-1}
                        autoComplete="off"
                        className="hidden"
                        aria-hidden
                        value={data.site}
                        onChange={(e) => setData('site', e.target.value)}
                    />

                    <fieldset className="grid gap-3">
                        <legend className="mb-2 text-sm font-semibold">Plano</legend>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {planos.map((p) => (
                                <label
                                    key={p.valor}
                                    className={`flex cursor-pointer flex-col rounded-lg border p-3 text-sm ${data.plano === p.valor ? 'border-grafite ring-grafite ring-1' : ''}`}
                                >
                                    <input
                                        type="radio"
                                        name="plano"
                                        value={p.valor}
                                        checked={data.plano === p.valor}
                                        onChange={() => setData('plano', p.valor)}
                                        className="sr-only"
                                    />
                                    <b>{p.rotulo}</b>
                                    <span className="text-muted-foreground">{dinheiro(p.preco)}/mês depois do teste</span>
                                </label>
                            ))}
                        </div>
                    </fieldset>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <Campo id="nome" rotulo="Nome da loja" erro={errors.nome}>
                            <Input
                                id="nome"
                                required
                                autoFocus
                                className={classeCampo}
                                value={data.nome}
                                onChange={(e) => setData('nome', e.target.value)}
                            />
                        </Campo>
                        <Campo id="cnpj" rotulo="CNPJ (opcional)" erro={errors.cnpj}>
                            <Input
                                id="cnpj"
                                className={`${classeCampo} font-mono`}
                                value={data.cnpj}
                                onChange={(e) => setData('cnpj', mascaraCnpj(e.target.value))}
                            />
                        </Campo>
                        <Campo id="admin_nome" rotulo="Seu nome" erro={errors.admin_nome}>
                            <Input
                                id="admin_nome"
                                required
                                autoComplete="name"
                                className={classeCampo}
                                value={data.admin_nome}
                                onChange={(e) => setData('admin_nome', e.target.value)}
                            />
                        </Campo>
                        <Campo id="telefone" rotulo="WhatsApp (opcional)" erro={errors.telefone}>
                            <Input
                                id="telefone"
                                inputMode="tel"
                                className={classeCampo}
                                value={data.telefone}
                                onChange={(e) => setData('telefone', mascaraTelefone(e.target.value))}
                            />
                        </Campo>
                        <Campo id="admin_email" rotulo="E-mail (é o seu login)" erro={errors.admin_email} className="sm:col-span-2">
                            <Input
                                id="admin_email"
                                type="email"
                                required
                                autoComplete="email"
                                className={classeCampo}
                                value={data.admin_email}
                                onChange={(e) => setData('admin_email', e.target.value)}
                            />
                        </Campo>
                        <Campo id="admin_senha" rotulo="Senha" erro={errors.admin_senha} ajuda="Mínimo 8 caracteres.">
                            <Input
                                id="admin_senha"
                                type="password"
                                required
                                autoComplete="new-password"
                                className={classeCampo}
                                value={data.admin_senha}
                                onChange={(e) => setData('admin_senha', e.target.value)}
                            />
                        </Campo>
                        <Campo id="senha_confirmacao" rotulo="Repita a senha" erro={errors.senha_confirmacao}>
                            <Input
                                id="senha_confirmacao"
                                type="password"
                                required
                                autoComplete="new-password"
                                className={classeCampo}
                                value={data.senha_confirmacao}
                                onChange={(e) => setData('senha_confirmacao', e.target.value)}
                            />
                        </Campo>
                    </div>

                    <label className="flex items-start gap-3 text-sm">
                        <input
                            type="checkbox"
                            checked={data.aceito}
                            onChange={(e) => setData('aceito', e.target.checked)}
                            className="mt-0.5 size-4 accent-[#1c1b19]"
                        />
                        <span>
                            Li e aceito os{' '}
                            <a href={route('termos')} target="_blank" className="font-semibold underline">
                                Termos de Uso
                            </a>{' '}
                            e a{' '}
                            <a href={route('privacidade')} target="_blank" className="font-semibold underline">
                                Política de Privacidade
                            </a>
                            .
                        </span>
                    </label>
                    {errors.aceito && <p className="text-destructive -mt-3 text-sm">{errors.aceito}</p>}

                    <Button className="h-12 text-base" disabled={processing}>
                        {processing && <LoaderCircle className="animate-spin" />} Criar conta e começar
                    </Button>
                    <p className="text-muted-foreground text-center text-sm">
                        Já tem conta?{' '}
                        <Link href={route('login')} className="font-semibold underline">
                            Entrar
                        </Link>
                    </p>
                </form>
            </main>
        </div>
    );
}
