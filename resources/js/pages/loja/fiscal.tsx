import { Campo, classeCampo } from '@/components/campo';
import { EscolherArquivo } from '@/components/escolher-arquivo';
import { AvisoSucesso, Cabecalho } from '@/components/pagina';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { mascaraTelefone } from '@/lib/formato';
import { Head, Link, useForm } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, LoaderCircle } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface Ibpt {
    versao: string | null;
    fonte: string;
    vigenciaInicio: string | null;
    vigenciaFim: string | null;
    vencida: boolean;
    importadaEm: string;
    ncms: number;
    semAliquota: string[];
    totalSemAliquota: number;
}

/** Lei 12.741: tabela do IBPT para os tributos aproximados no cupom. */
function TabelaIbpt({ ibpt, uf }: { ibpt: Ibpt | null; uf: string | null }) {
    const { data, setData, post, processing, errors, reset } = useForm<{ arquivo: File | null }>({ arquivo: null });

    const enviar: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('fiscal.ibpt'), { forceFormData: true, preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <section className="bg-card flex max-w-4xl flex-col gap-4 rounded-xl border p-6 text-sm">
            <div>
                <h2 className="text-base font-semibold">Tributos aproximados (Lei 12.741)</h2>
                <p className="text-muted-foreground">
                    A lei manda mostrar no cupom quanto do preço é imposto. O valor sai da tabela do IBPT: cadastre a loja em{' '}
                    <a href="https://deolhonoimposto.ibpt.org.br" target="_blank" rel="noreferrer" className="font-semibold underline">
                        deolhonoimposto.ibpt.org.br
                    </a>
                    , baixe o arquivo CSV {uf ? `de ${uf}` : 'do seu estado'} e envie aqui. A tabela muda a cada seis meses, mais ou menos.
                </p>
            </div>

            {ibpt === null ? (
                <p className="flex items-center gap-2 rounded-lg bg-[#fbefd9] px-4 py-3 font-medium text-[#7a4b06]">
                    <AlertTriangle className="size-4" /> Sem tabela: os cupons e a NFC-e saem sem os tributos aproximados.
                </p>
            ) : (
                <div
                    className={`flex flex-col gap-1 rounded-lg px-4 py-3 ${ibpt.vencida ? 'bg-[#fbefd9] text-[#7a4b06]' : 'bg-[#e3efe5] text-[#22552f]'}`}
                >
                    <p className="flex items-center gap-2 font-medium">
                        {ibpt.vencida ? <AlertTriangle className="size-4" /> : <CheckCircle2 className="size-4" />}
                        Versão {ibpt.versao} · {ibpt.ncms.toLocaleString('pt-BR')} NCMs · vale de {ibpt.vigenciaInicio} a {ibpt.vigenciaFim}
                        {ibpt.vencida && ' — vencida: baixe a nova'}
                    </p>
                    <p className="text-xs">
                        Enviada em {ibpt.importadaEm} · fonte {ibpt.fonte}
                    </p>
                </div>
            )}

            {ibpt && ibpt.totalSemAliquota > 0 && (
                <p className="text-muted-foreground">
                    {ibpt.totalSemAliquota} {ibpt.totalSemAliquota === 1 ? 'NCM dos seus produtos não está' : 'NCMs dos seus produtos não estão'} na
                    tabela (o tributo sai zerado neles): <span className="font-mono">{ibpt.semAliquota.join(', ')}</span>
                    {ibpt.totalSemAliquota > ibpt.semAliquota.length && '…'}. Confira o NCM no cadastro do produto.
                </p>
            )}

            <form onSubmit={enviar} className="flex flex-wrap items-center gap-3">
                <div className="w-full max-w-sm">
                    <EscolherArquivo
                        accept=".csv,text/csv"
                        arquivo={data.arquivo}
                        onEscolher={(f) => setData('arquivo', f)}
                        aria-label="Arquivo da tabela do IBPT"
                    />
                </div>
                <Button type="submit" variant="outline" disabled={processing || !data.arquivo}>
                    {processing && <LoaderCircle className="animate-spin" />} {ibpt ? 'Trocar a tabela' : 'Enviar a tabela'}
                </Button>
                {errors.arquivo && <p className="text-destructive w-full">{errors.arquivo}</p>}
            </form>
        </section>
    );
}

interface Loja {
    razaoSocial: string | null;
    cnpj: string | null;
    inscricaoEstadual: string | null;
    regimeTributario: number;
    cep: string | null;
    logradouro: string | null;
    numero: string | null;
    complemento: string | null;
    bairro: string | null;
    municipio: string | null;
    codigoMunicipio: string | null;
    uf: string;
    telefone: string | null;
    nfceAtiva: boolean;
    nfceSerie: number;
    nfceProximoNumero: number;
    nfceCscId: string | null;
    temCsc: boolean;
    nfceCsosn: string;
    nfceCstPisCofins: string;
    nfceTipoPix: string;
    nfcePrazoCancelamento: number;
    ambiente: number;
}

const UFS = 'AC AL AM AP BA CE DF ES GO MA MG MS MT PA PB PE PI PR RJ RN RO RR RS SC SE SP TO'.split(' ');
const mascaraCep = (v: string) =>
    v
        .replace(/\D/g, '')
        .slice(0, 8)
        .replace(/^(\d{5})(\d)/, '$1-$2');
const select = `${classeCampo} w-full rounded-md border px-3 text-sm`;

export default function Fiscal({ loja, faltas, simulada, ibpt }: { loja: Loja; faltas: string[]; simulada: boolean; ibpt: Ibpt | null }) {
    const { data, setData, put, processing, errors } = useForm({
        razao_social: loja.razaoSocial ?? '',
        inscricao_estadual: loja.inscricaoEstadual ?? '',
        regime_tributario: loja.regimeTributario,
        cep: mascaraCep(loja.cep ?? ''),
        logradouro: loja.logradouro ?? '',
        numero: loja.numero ?? '',
        complemento: loja.complemento ?? '',
        bairro: loja.bairro ?? '',
        municipio: loja.municipio ?? '',
        codigo_municipio: loja.codigoMunicipio ?? '',
        uf: loja.uf,
        telefone: mascaraTelefone(loja.telefone ?? ''),
        nfce_ativa: loja.nfceAtiva,
        nfce_serie: String(loja.nfceSerie),
        nfce_proximo_numero: String(loja.nfceProximoNumero),
        nfce_csc_id: loja.nfceCscId ?? '',
        nfce_csc: '',
        nfce_csosn: loja.nfceCsosn,
        nfce_cst_pis_cofins: loja.nfceCstPisCofins,
        nfce_tipo_pix: loja.nfceTipoPix,
        nfce_prazo_cancelamento: String(loja.nfcePrazoCancelamento),
    });
    const [buscandoCep, setBuscandoCep] = useState(false);

    // CEP preenche rua, bairro, cidade, UF e o código IBGE do município (ViaCEP).
    const buscarCep = async (cep: string) => {
        const digitos = cep.replace(/\D/g, '');
        if (digitos.length !== 8) return;
        setBuscandoCep(true);
        try {
            const r = await fetch(`https://viacep.com.br/ws/${digitos}/json/`);
            const e = await r.json();
            if (!e.erro) {
                setData((d) => ({
                    ...d,
                    logradouro: d.logradouro || e.logradouro || '',
                    bairro: d.bairro || e.bairro || '',
                    municipio: e.localidade || d.municipio,
                    codigo_municipio: e.ibge || d.codigo_municipio,
                    uf: e.uf || d.uf,
                }));
            }
        } catch {
            /* sem internet: a pessoa preenche à mão */
        } finally {
            setBuscandoCep(false);
        }
    };

    const salvar: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('fiscal.update'), { preserveScroll: true });
    };

    const texto = (campo: keyof typeof data, rotulo: string, props: Record<string, unknown> = {}) => (
        <Campo id={campo} rotulo={rotulo} erro={errors[campo]}>
            <Input
                id={campo}
                className={classeCampo}
                value={data[campo] as string}
                onChange={(e) => setData(campo, e.target.value as never)}
                {...props}
            />
        </Campo>
    );

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Configurações da loja', href: '/loja' },
                { title: 'Nota fiscal (NFC-e)', href: '#' },
            ]}
        >
            <Head title="Nota fiscal (NFC-e)" />
            <form onSubmit={salvar} className="flex flex-1 flex-col gap-6 p-6 md:p-8">
                <Cabecalho
                    titulo="Nota fiscal (NFC-e)"
                    subtitulo="Dados da empresa para a nota fiscal de consumidor que sai no caixa. Confira os códigos fiscais com o seu contador."
                    voltar={{ href: route('loja.edit'), rotulo: 'Configurações da loja' }}
                />
                <AvisoSucesso />

                {simulada && (
                    <p className="bg-dourado-claro text-dourado-texto max-w-4xl rounded-lg px-4 py-3 text-sm">
                        Este ambiente usa a <b>SEFAZ simulada</b>: as notas são autorizadas de mentira, sem valor fiscal.
                    </p>
                )}

                {faltas.length > 0 ? (
                    <div className="flex max-w-4xl flex-col gap-2 rounded-lg bg-[#fbefd9] px-4 py-3 text-sm text-[#7a4b06]">
                        <p className="flex items-center gap-2 font-semibold">
                            <AlertTriangle className="size-4" /> Para emitir NFC-e ainda falta:
                        </p>
                        <ul className="list-disc pl-6">
                            {faltas.map((f) => (
                                <li key={f}>
                                    {f}
                                    {f.includes('certificado') && (
                                        <>
                                            {' '}
                                            <Link href={route('certificado.edit')} className="font-semibold underline">
                                                Ir para o certificado
                                            </Link>
                                        </>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </div>
                ) : (
                    <p className="flex max-w-4xl items-center gap-2 rounded-lg bg-[#e3efe5] px-4 py-3 text-sm font-medium text-[#22552f]">
                        <CheckCircle2 className="size-4" /> Tudo pronto para emitir NFC-e
                        {loja.ambiente === 2 ? ' (ambiente de homologação: sem valor fiscal)' : ''}.
                    </p>
                )}

                <section className="bg-card grid max-w-4xl gap-5 rounded-xl border p-6 sm:grid-cols-2">
                    <h2 className="text-base font-semibold sm:col-span-2">Empresa</h2>
                    {texto('razao_social', 'Razão social', { required: true, maxLength: 60 })}
                    <Campo id="cnpj" rotulo="CNPJ" ajuda="Muda em Configurações da loja.">
                        <Input id="cnpj" className={`${classeCampo} font-mono`} value={loja.cnpj ?? 'não informado'} disabled />
                    </Campo>
                    {texto('inscricao_estadual', 'Inscrição estadual', { inputMode: 'numeric' })}
                    <Campo id="regime_tributario" rotulo="Regime tributário" erro={errors.regime_tributario}>
                        <select
                            id="regime_tributario"
                            className={select}
                            value={data.regime_tributario}
                            onChange={(e) => setData('regime_tributario', Number(e.target.value))}
                        >
                            <option value={1}>Simples Nacional</option>
                            <option value={4}>MEI</option>
                            <option value={3}>Regime normal (ainda não suportado)</option>
                        </select>
                    </Campo>
                </section>

                <section className="bg-card grid max-w-4xl gap-5 rounded-xl border p-6 sm:grid-cols-6">
                    <h2 className="text-base font-semibold sm:col-span-6">Endereço</h2>
                    <div className="sm:col-span-2">
                        <Campo id="cep" rotulo="CEP" erro={errors.cep} ajuda={buscandoCep ? 'Buscando o endereço…' : 'Preenche o resto sozinho.'}>
                            <Input
                                id="cep"
                                className={`${classeCampo} font-mono`}
                                inputMode="numeric"
                                value={data.cep}
                                onChange={(e) => setData('cep', mascaraCep(e.target.value))}
                                onBlur={(e) => buscarCep(e.target.value)}
                            />
                        </Campo>
                    </div>
                    <div className="sm:col-span-4">{texto('logradouro', 'Rua / avenida', { maxLength: 60 })}</div>
                    <div className="sm:col-span-2">{texto('numero', 'Número')}</div>
                    <div className="sm:col-span-4">{texto('complemento', 'Complemento')}</div>
                    <div className="sm:col-span-3">{texto('bairro', 'Bairro')}</div>
                    <div className="sm:col-span-3">{texto('municipio', 'Cidade')}</div>
                    <div className="sm:col-span-2">
                        <Campo id="uf" rotulo="Estado" erro={errors.uf}>
                            <select id="uf" className={select} value={data.uf} onChange={(e) => setData('uf', e.target.value)}>
                                {UFS.map((uf) => (
                                    <option key={uf}>{uf}</option>
                                ))}
                            </select>
                        </Campo>
                    </div>
                    <div className="sm:col-span-2">{texto('codigo_municipio', 'Código IBGE da cidade', { inputMode: 'numeric', maxLength: 7 })}</div>
                    <div className="sm:col-span-2">
                        <Campo id="telefone" rotulo="Telefone" erro={errors.telefone}>
                            <Input
                                id="telefone"
                                className={classeCampo}
                                value={data.telefone}
                                onChange={(e) => setData('telefone', mascaraTelefone(e.target.value))}
                            />
                        </Campo>
                    </div>
                </section>

                <section className="bg-card grid max-w-4xl gap-5 rounded-xl border p-6 sm:grid-cols-2">
                    <h2 className="text-base font-semibold sm:col-span-2">NFC-e</h2>
                    <label className="flex items-start gap-3 rounded-lg border p-4 text-sm sm:col-span-2">
                        <input
                            type="checkbox"
                            checked={data.nfce_ativa}
                            onChange={(e) => setData('nfce_ativa', e.target.checked)}
                            className="mt-0.5 size-4 accent-[#1c1b19]"
                        />
                        <span>
                            <b>Emitir NFC-e em toda venda do caixa</b>
                            <span className="text-muted-foreground block">
                                Desligado, o caixa emite só o comprovante sem valor fiscal. Se a SEFAZ estiver fora do ar, a nota sai em contingência
                                e o sistema transmite depois.
                            </span>
                        </span>
                    </label>
                    {errors.nfce_ativa && <p className="text-destructive text-sm sm:col-span-2">{errors.nfce_ativa}</p>}
                    {texto('nfce_serie', 'Série', { type: 'number', min: 1, max: 999 })}
                    {texto('nfce_proximo_numero', 'Próximo número', { type: 'number', min: 1 })}
                    <Campo
                        id="nfce_csosn"
                        rotulo="CSOSN (ICMS do Simples)"
                        erro={errors.nfce_csosn}
                        ajuda="Em geral 102 para revenda de roupa. Confirme com o contador."
                    >
                        <select id="nfce_csosn" className={select} value={data.nfce_csosn} onChange={(e) => setData('nfce_csosn', e.target.value)}>
                            <option value="102">102 – Tributada sem permissão de crédito</option>
                            <option value="101">101 – Tributada com permissão de crédito</option>
                            <option value="103">103 – Isenção do ICMS para faixa de receita</option>
                            <option value="300">300 – Imune</option>
                            <option value="400">400 – Não tributada</option>
                            <option value="500">500 – ICMS cobrado antes por substituição</option>
                            <option value="900">900 – Outros</option>
                        </select>
                    </Campo>
                    <Campo id="nfce_cst_pis_cofins" rotulo="CST do PIS e da COFINS" erro={errors.nfce_cst_pis_cofins}>
                        <select
                            id="nfce_cst_pis_cofins"
                            className={select}
                            value={data.nfce_cst_pis_cofins}
                            onChange={(e) => setData('nfce_cst_pis_cofins', e.target.value)}
                        >
                            <option value="49">49 – Outras operações de saída</option>
                            <option value="99">99 – Outras operações</option>
                            <option value="07">07 – Operação isenta</option>
                            <option value="08">08 – Sem incidência</option>
                            <option value="04">04 – Monofásica (alíquota zero)</option>
                            <option value="06">06 – Alíquota zero</option>
                        </select>
                    </Campo>
                    <Campo id="nfce_tipo_pix" rotulo="Como a loja recebe Pix" erro={errors.nfce_tipo_pix}>
                        <select
                            id="nfce_tipo_pix"
                            className={select}
                            value={data.nfce_tipo_pix}
                            onChange={(e) => setData('nfce_tipo_pix', e.target.value)}
                        >
                            <option value="20">Chave ou QR code fixo da loja</option>
                            <option value="17">QR code gerado na maquininha</option>
                        </select>
                    </Campo>
                    {texto('nfce_prazo_cancelamento', 'Prazo para cancelar (minutos)', { type: 'number', min: 1 })}
                    {texto('nfce_csc_id', 'ID do CSC (se a SEFAZ pedir)', { inputMode: 'numeric', maxLength: 6 })}
                    {texto('nfce_csc', loja.temCsc ? 'CSC (guardado; preencha só para trocar)' : 'CSC (se a SEFAZ pedir)', {
                        type: 'password',
                        autoComplete: 'off',
                    })}
                </section>

                <Button type="submit" className="h-11 self-start" disabled={processing}>
                    {processing && <LoaderCircle className="animate-spin" />} Salvar
                </Button>
            </form>
            <div className="px-6 pb-8 md:px-8">
                <TabelaIbpt ibpt={ibpt} uf={loja.uf} />
            </div>
        </AppLayout>
    );
}
