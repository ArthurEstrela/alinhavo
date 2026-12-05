import { Campo, classeCampo } from '@/components/campo';
import { EscolherArquivo } from '@/components/escolher-arquivo';
import { AvisoSucesso, Cabecalho } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Head, router, useForm } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, LoaderCircle, ShieldCheck, XCircle } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

export interface CertificadoTela {
    titular: string;
    cnpj: string;
    validoDe: string;
    validoAte: string;
    diasParaVencer: number;
    vencido: boolean;
    vencendo: boolean;
    enviadoEm: string;
}

const UFS = 'AC AL AM AP BA CE DF ES GO MA MG MS MT PA PB PE PI PR RJ RN RO RR RS SC SE SP TO'.split(' ');

function Situacao({ c }: { c: CertificadoTela }) {
    if (c.vencido)
        return (
            <p className="flex items-center gap-2 rounded-lg bg-[#f6e1dc] px-4 py-3 text-sm font-medium text-[#8a2a1b]">
                <XCircle className="size-4" /> Venceu em {c.validoAte}. A busca de notas na SEFAZ está parada até enviar o certificado renovado.
            </p>
        );
    if (c.vencendo)
        return (
            <p className="flex items-center gap-2 rounded-lg bg-[#fbefd9] px-4 py-3 text-sm font-medium text-[#7a4b06]">
                <AlertTriangle className="size-4" /> Vence em {c.diasParaVencer} {c.diasParaVencer === 1 ? 'dia' : 'dias'} ({c.validoAte}).
                Providencie a renovação com a certificadora.
            </p>
        );
    return (
        <p className="flex items-center gap-2 rounded-lg bg-[#e3efe5] px-4 py-3 text-sm font-medium text-[#22552f]">
            <CheckCircle2 className="size-4" /> Válido até {c.validoAte} ({c.diasParaVencer} dias).
        </p>
    );
}

export default function Certificado({
    certificado,
    loja,
    simulada,
}: {
    certificado: CertificadoTela | null;
    loja: { cnpj: string | null; uf: string; ambiente: number };
    simulada: boolean;
}) {
    const envio = useForm<{ arquivo: File | null; senha: string }>({ arquivo: null, senha: '' });
    const [versaoArquivo, setVersaoArquivo] = useState(0); // limpa o campo de arquivo depois de salvar
    const config = useForm({ uf: loja.uf, ambiente: loja.ambiente });

    const enviar: FormEventHandler = (e) => {
        e.preventDefault();
        envio.post(route('certificado.update'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                envio.reset();
                setVersaoArquivo((v) => v + 1);
            },
        });
    };

    const salvarConfig: FormEventHandler = (e) => {
        e.preventDefault();
        config.put(route('sefaz.configurar'), { preserveScroll: true });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Configurações da loja', href: '/loja' },
                { title: 'Certificado digital', href: '#' },
            ]}
        >
            <Head title="Certificado digital" />
            <div className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo="Certificado digital"
                    subtitulo="O e-CNPJ A1 da loja permite baixar as notas dos fornecedores na SEFAZ lendo o código de barras do DANFE."
                    voltar={{ href: route('loja.edit'), rotulo: 'Configurações da loja' }}
                />
                <AvisoSucesso />

                {simulada && (
                    <p className="bg-dourado-claro text-dourado-texto max-w-3xl rounded-lg px-4 py-3 text-sm">
                        Este ambiente usa a <b>SEFAZ simulada</b> (ALINHAVO_SEFAZ=simulada): a busca funciona sem certificado, só com as notas de
                        exemplo.
                    </p>
                )}

                <section className="bg-card flex max-w-3xl flex-col gap-4 rounded-xl border p-6">
                    <h2 className="flex items-center gap-2 text-base font-semibold">
                        <ShieldCheck className="text-dourado-texto size-5" /> Certificado atual
                    </h2>
                    {certificado ? (
                        <>
                            <dl className="grid gap-4 text-sm sm:grid-cols-3">
                                <div>
                                    <dt className="text-muted-foreground text-xs">Empresa</dt>
                                    <dd className="font-medium">{certificado.titular}</dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground text-xs">CNPJ</dt>
                                    <dd className="font-mono">{certificado.cnpj}</dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground text-xs">Validade</dt>
                                    <dd>
                                        {certificado.validoDe} a {certificado.validoAte}
                                    </dd>
                                </div>
                            </dl>
                            <Situacao c={certificado} />
                            <p className="text-muted-foreground text-xs">
                                Enviado em {certificado.enviadoEm}. O arquivo e a senha ficam guardados criptografados.{' '}
                                <button
                                    type="button"
                                    className="text-destructive font-semibold"
                                    onClick={() =>
                                        window.confirm('Remover o certificado? A busca de notas na SEFAZ para até enviar outro.') &&
                                        router.delete(route('certificado.destroy'), { preserveScroll: true })
                                    }
                                >
                                    Remover
                                </button>
                            </p>
                        </>
                    ) : (
                        <p className="text-muted-foreground text-sm">Nenhum certificado enviado ainda.</p>
                    )}
                </section>

                <form onSubmit={enviar} className="bg-card grid max-w-3xl gap-5 rounded-xl border p-6 sm:grid-cols-2">
                    <h2 className="text-base font-semibold sm:col-span-2">{certificado ? 'Renovar o certificado' : 'Enviar o certificado'}</h2>
                    <Campo
                        id="arquivo"
                        rotulo="Arquivo (.pfx ou .p12)"
                        erro={envio.errors.arquivo}
                        ajuda="É o arquivo que a certificadora entregou na compra do e-CNPJ A1."
                    >
                        <EscolherArquivo
                            key={versaoArquivo}
                            id="arquivo"
                            accept=".pfx,.p12"
                            arquivo={envio.data.arquivo}
                            onEscolher={(f) => envio.setData('arquivo', f)}
                            required
                        />
                    </Campo>
                    <Campo id="senha" rotulo="Senha do certificado" erro={envio.errors.senha}>
                        <Input
                            id="senha"
                            type="password"
                            autoComplete="off"
                            className={classeCampo}
                            value={envio.data.senha}
                            onChange={(e) => envio.setData('senha', e.target.value)}
                            required
                        />
                    </Campo>
                    <p className="text-muted-foreground text-xs sm:col-span-2">
                        O sistema confere a senha, o CNPJ{loja.cnpj ? ` (precisa ser da loja: ${loja.cnpj})` : ''} e a validade antes de salvar.
                    </p>
                    <Button type="submit" className="h-11 justify-self-start" disabled={envio.processing}>
                        {envio.processing && <LoaderCircle className="animate-spin" />} Salvar certificado
                    </Button>
                </form>

                <form onSubmit={salvarConfig} className="bg-card grid max-w-3xl gap-5 rounded-xl border p-6 sm:grid-cols-2">
                    <h2 className="text-base font-semibold sm:col-span-2">SEFAZ</h2>
                    <Campo id="uf" rotulo="Estado da loja" erro={config.errors.uf}>
                        <select
                            id="uf"
                            className={`${classeCampo} bg-card rounded-md border px-3`}
                            value={config.data.uf}
                            onChange={(e) => config.setData('uf', e.target.value)}
                        >
                            {UFS.map((uf) => (
                                <option key={uf}>{uf}</option>
                            ))}
                        </select>
                    </Campo>
                    <Campo
                        id="ambiente"
                        rotulo="Ambiente"
                        erro={config.errors.ambiente}
                        ajuda="Homologação é só para testes: não traz as notas de verdade."
                    >
                        <select
                            id="ambiente"
                            className={`${classeCampo} bg-card rounded-md border px-3`}
                            value={config.data.ambiente}
                            onChange={(e) => config.setData('ambiente', Number(e.target.value))}
                        >
                            <option value={1}>Produção</option>
                            <option value={2}>Homologação (testes)</option>
                        </select>
                    </Campo>
                    <Button type="submit" variant="outline" className="h-11 justify-self-start sm:col-span-2" disabled={config.processing}>
                        Salvar
                    </Button>
                </form>
            </div>
        </AppLayout>
    );
}
