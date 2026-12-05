import { Campo, classeCampo } from '@/components/campo';
import { Cabecalho } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import PlataformaLayout from '@/layouts/plataforma-layout';
import { lerDinheiro, mascaraCnpj, paraCampo } from '@/lib/formato';
import { useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

export default function NovaLoja({ planos, inicioPadrao }: { planos: { valor: string; rotulo: string; preco: number }[]; inicioPadrao: string }) {
    const { data, setData, post, processing, errors, transform } = useForm({
        nome: '',
        cnpj: '',
        plano: planos[0].valor,
        admin_nome: '',
        admin_email: '',
        admin_senha: '',
        categorias_moda: true as boolean,
        valor_mensal: paraCampo(planos[0].preco),
        dia_vencimento: '10',
        inicio_cobranca: inicioPadrao,
    });

    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        transform((d) => ({ ...d, valor_mensal: String(lerDinheiro(d.valor_mensal)) }));
        post(route('plataforma.lojas.store'));
    };

    return (
        <PlataformaLayout titulo="Nova loja">
            <form onSubmit={salvar} className="flex flex-col gap-6">
                <Cabecalho
                    titulo="Nova loja"
                    subtitulo="Cria a loja e o primeiro administrador. O resto (dados fiscais, certificado, vendedores) ele faz lá dentro."
                    voltar={{ href: route('plataforma.lojas.index'), rotulo: 'Lojas' }}
                />

                <section className="bg-card grid max-w-3xl gap-5 rounded-xl border p-6 sm:grid-cols-2">
                    <h2 className="text-base font-semibold sm:col-span-2">Loja</h2>
                    <Campo id="nome" rotulo="Nome da loja" erro={errors.nome}>
                        <Input id="nome" required className={classeCampo} value={data.nome} onChange={(e) => setData('nome', e.target.value)} />
                    </Campo>
                    <Campo id="cnpj" rotulo="CNPJ (opcional)" erro={errors.cnpj}>
                        <Input
                            id="cnpj"
                            className={`${classeCampo} font-mono`}
                            value={data.cnpj}
                            onChange={(e) => setData('cnpj', mascaraCnpj(e.target.value))}
                        />
                    </Campo>
                    <Campo id="plano" rotulo="Plano" erro={errors.plano}>
                        <select
                            id="plano"
                            className={`${classeCampo} w-full rounded-md border px-3 text-sm`}
                            value={data.plano}
                            onChange={(e) => {
                                const plano = planos.find((p) => p.valor === e.target.value)!;
                                setData((d) => ({ ...d, plano: plano.valor, valor_mensal: paraCampo(plano.preco) }));
                            }}
                        >
                            {planos.map((p) => (
                                <option key={p.valor} value={p.valor}>
                                    {p.rotulo}
                                </option>
                            ))}
                        </select>
                    </Campo>
                    <label className="flex items-start gap-3 self-end rounded-lg border p-3 text-sm">
                        <input
                            type="checkbox"
                            checked={data.categorias_moda}
                            onChange={(e) => setData('categorias_moda', e.target.checked)}
                            className="mt-0.5 size-4 accent-[#1c1b19]"
                        />
                        <span>
                            <b>Começar com categorias de moda</b>
                            <span className="text-muted-foreground block">
                                Feminino, Masculino, Jeans, Infantil, Calçados e Acessórios, com as grades.
                            </span>
                        </span>
                    </label>
                </section>

                <section className="bg-card grid max-w-3xl gap-5 rounded-xl border p-6 sm:grid-cols-2">
                    <h2 className="text-base font-semibold sm:col-span-2">Primeiro administrador</h2>
                    <Campo id="admin_nome" rotulo="Nome" erro={errors.admin_nome}>
                        <Input
                            id="admin_nome"
                            required
                            className={classeCampo}
                            value={data.admin_nome}
                            onChange={(e) => setData('admin_nome', e.target.value)}
                        />
                    </Campo>
                    <Campo id="admin_email" rotulo="E-mail de acesso" erro={errors.admin_email}>
                        <Input
                            id="admin_email"
                            type="email"
                            required
                            className={classeCampo}
                            value={data.admin_email}
                            onChange={(e) => setData('admin_email', e.target.value)}
                        />
                    </Campo>
                    <Campo
                        id="admin_senha"
                        rotulo="Senha inicial"
                        erro={errors.admin_senha}
                        ajuda="Mínimo 8 caracteres. Peça para ele trocar no primeiro acesso."
                    >
                        <Input
                            id="admin_senha"
                            type="text"
                            autoComplete="off"
                            required
                            className={`${classeCampo} font-mono`}
                            value={data.admin_senha}
                            onChange={(e) => setData('admin_senha', e.target.value)}
                        />
                    </Campo>
                </section>

                <section className="bg-card grid max-w-3xl gap-5 rounded-xl border p-6 sm:grid-cols-3">
                    <h2 className="text-base font-semibold sm:col-span-3">Mensalidade</h2>
                    <Campo id="valor_mensal" rotulo="Valor (R$)" erro={errors.valor_mensal}>
                        <Input
                            id="valor_mensal"
                            inputMode="decimal"
                            className={`${classeCampo} font-mono`}
                            value={data.valor_mensal}
                            onChange={(e) => setData('valor_mensal', e.target.value)}
                        />
                    </Campo>
                    <Campo id="dia_vencimento" rotulo="Dia do vencimento" erro={errors.dia_vencimento}>
                        <Input
                            id="dia_vencimento"
                            type="number"
                            min={1}
                            max={28}
                            className={classeCampo}
                            value={data.dia_vencimento}
                            onChange={(e) => setData('dia_vencimento', e.target.value)}
                        />
                    </Campo>
                    <Campo id="inicio_cobranca" rotulo="Cobrar a partir de" erro={errors.inicio_cobranca} ajuda="Até lá a loja usa de graça.">
                        <Input
                            id="inicio_cobranca"
                            type="date"
                            className={classeCampo}
                            value={data.inicio_cobranca}
                            onChange={(e) => setData('inicio_cobranca', e.target.value)}
                        />
                    </Campo>
                </section>

                <Button type="submit" className="h-11 self-start" disabled={processing}>
                    {processing && <LoaderCircle className="animate-spin" />} Cadastrar loja
                </Button>
            </form>
        </PlataformaLayout>
    );
}
