import { QrCode } from '@/components/qr-code';
import { Button } from '@/components/ui/button';
import { dinheiro } from '@/lib/formato';
import { type VendaDetalhe } from '@/lib/venda';
import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useEffect } from 'react';
import { createPortal } from 'react-dom';

interface Loja {
    nome: string;
    razaoSocial: string | null;
    cnpj: string | null;
    ie: string | null;
    endereco: string | null;
    homologacao: boolean;
}

/** DANFE NFC-e: o cupom fiscal impresso, com chave, protocolo e QR code. */
function Danfce({ venda, loja }: { venda: VendaDetalhe; loja: Loja }) {
    const nfce = venda.nfce!;
    const linha = <div className="my-2 border-t border-dashed border-black" />;
    const pecas = venda.itens.reduce((s, i) => s + i.quantidade, 0);

    return (
        <div className="font-mono text-[10.5px] leading-snug text-black">
            <p className="text-center font-bold">{loja.razaoSocial ?? loja.nome}</p>
            <p className="text-center">
                CNPJ {loja.cnpj} {loja.ie && `IE ${loja.ie}`}
            </p>
            {loja.endereco && <p className="text-center">{loja.endereco}</p>}
            {linha}
            <p className="text-center font-bold">Documento Auxiliar da Nota Fiscal de Consumidor Eletrônica</p>
            {loja.homologacao && <p className="text-center font-bold">EMITIDA EM AMBIENTE DE HOMOLOGAÇÃO – SEM VALOR FISCAL</p>}
            {nfce.contingencia && nfce.situacao === 'contingencia' && (
                <p className="text-center font-bold">EMITIDA EM CONTINGÊNCIA – Pendente de autorização</p>
            )}
            {nfce.situacao === 'cancelada' && <p className="text-center font-bold">*** NFC-e CANCELADA ***</p>}
            {linha}
            <div className="grid grid-cols-[1fr_auto_auto] gap-x-2">
                <span className="font-bold">Código · Descrição</span>
                <span className="text-right font-bold">Qtd x Vl.Un</span>
                <span className="text-right font-bold">Total</span>
                {venda.itens.map((i) => (
                    <div key={i.id} className="col-span-3 grid grid-cols-[1fr_auto_auto] gap-x-2">
                        <span>
                            {i.codigoFiscal} {i.produto} {i.variacao}
                        </span>
                        <span className="text-right whitespace-nowrap">
                            {i.quantidade} UN x {dinheiro(i.preco)}
                        </span>
                        <span className="text-right">{dinheiro(i.total)}</span>
                    </div>
                ))}
            </div>
            {linha}
            <p className="flex justify-between">
                <span>Qtde. total de itens</span>
                <span>{pecas}</span>
            </p>
            <p className="flex justify-between">
                <span>Valor total R$</span>
                <span>{dinheiro(venda.subtotal)}</span>
            </p>
            {venda.desconto > 0 && (
                <p className="flex justify-between">
                    <span>Desconto R$</span>
                    <span>{dinheiro(venda.desconto)}</span>
                </p>
            )}
            <p className="flex justify-between font-bold">
                <span>Valor a pagar R$</span>
                <span>{dinheiro(venda.total)}</span>
            </p>
            <p className="mt-1 flex justify-between font-bold">
                <span>Forma de pagamento</span>
                <span>Valor pago R$</span>
            </p>
            {venda.pagamentos.map((p, i) => (
                <p key={i} className="flex justify-between">
                    <span>
                        {p.forma}
                        {p.parcelas > 1 && ` ${p.parcelas}x`}
                    </span>
                    <span>{dinheiro(p.recebido ?? p.valor)}</span>
                </p>
            ))}
            {venda.troco > 0 && (
                <p className="flex justify-between">
                    <span>Troco R$</span>
                    <span>{dinheiro(venda.troco)}</span>
                </p>
            )}
            {nfce.tributos && <p className="mt-1">{nfce.tributos}</p>}
            {linha}
            <p className="text-center font-bold">Consulte pela Chave de Acesso em</p>
            <p className="text-center break-all">{nfce.urlConsulta}</p>
            <p className="text-center tracking-tight">{nfce.chave}</p>
            {linha}
            <p className="text-center">
                {venda.cliente ? `CONSUMIDOR CPF: ${venda.cliente.cpf} – ${venda.cliente.nome}` : 'CONSUMIDOR NÃO IDENTIFICADO'}
            </p>
            {linha}
            <p className="text-center font-bold">
                NFC-e nº {String(nfce.numero).padStart(9, '0')} Série {String(nfce.serie).padStart(3, '0')} {nfce.emitidaEm}
            </p>
            {nfce.protocolo ? (
                <p className="text-center">
                    Protocolo de autorização: {nfce.protocolo}
                    <br />
                    Data de autorização: {nfce.autorizadaEm}
                </p>
            ) : (
                <p className="text-center font-bold">EMITIDA EM CONTINGÊNCIA</p>
            )}
            {nfce.urlQrcode && (
                <div className="my-2 flex justify-center">
                    <QrCode texto={nfce.urlQrcode} tamanho={140} />
                </div>
            )}
            <p className="text-center">
                Venda {venda.numero} · Vendedor(a): {venda.vendedor}
            </p>
        </div>
    );
}

const usaDanfce = (v: VendaDetalhe) => v.nfce !== null && ['autorizada', 'contingencia', 'cancelada'].includes(v.nfce.situacao);

/** O cupom em si: o mesmo na tela e na bobina de 80 mm. */
function Cupom({ venda, loja }: { venda: VendaDetalhe; loja: Loja }) {
    const linha = <div className="my-2 border-t border-dashed border-black" />;

    return (
        <div className="font-mono text-[11px] leading-snug text-black">
            <p className="text-center text-sm font-bold">{loja.nome}</p>
            {loja.razaoSocial && <p className="text-center">{loja.razaoSocial}</p>}
            {loja.cnpj && <p className="text-center">CNPJ {loja.cnpj}</p>}
            {linha}
            <p className="text-center font-bold">COMPROVANTE DE VENDA Nº {venda.numero}</p>
            <p className="text-center">{venda.quando}</p>
            {venda.cancelada && <p className="text-center font-bold">*** VENDA CANCELADA ***</p>}
            {linha}
            {venda.itens.map((i) => (
                <div key={i.id} className="mb-1">
                    <p>
                        {i.produto} {i.variacao}
                    </p>
                    <p className="flex justify-between">
                        <span>
                            {i.quantidade} x {dinheiro(i.preco)}
                        </span>
                        <span>{dinheiro(i.total)}</span>
                    </p>
                </div>
            ))}
            {linha}
            <p className="flex justify-between">
                <span>Subtotal</span>
                <span>{dinheiro(venda.subtotal)}</span>
            </p>
            {venda.desconto > 0 && (
                <p className="flex justify-between">
                    <span>Desconto</span>
                    <span>-{dinheiro(venda.desconto)}</span>
                </p>
            )}
            <p className="flex justify-between text-sm font-bold">
                <span>TOTAL</span>
                <span>{dinheiro(venda.total)}</span>
            </p>
            {linha}
            {venda.pagamentos.map((p, i) => (
                <p key={i} className="flex justify-between">
                    <span>
                        {p.forma}
                        {p.parcelas > 1 && ` ${p.parcelas}x`}
                    </span>
                    <span>{dinheiro(p.recebido ?? p.valor)}</span>
                </p>
            ))}
            {venda.troco > 0 && (
                <p className="flex justify-between">
                    <span>Troco</span>
                    <span>{dinheiro(venda.troco)}</span>
                </p>
            )}
            {linha}
            {venda.cliente && <p>Cliente: {venda.cliente.nome}</p>}
            <p>Vendedor: {venda.vendedor}</p>
            {venda.tributos && (
                <>
                    {linha}
                    <p>{venda.tributos}</p>
                </>
            )}
            {linha}
            <p className="text-center">Não é documento fiscal.</p>
            <p className="text-center">Obrigado pela preferência!</p>
        </div>
    );
}

export default function Comprovante({ venda, loja }: { venda: VendaDetalhe; loja: Loja }) {
    useEffect(() => {
        if (new URLSearchParams(window.location.search).get('imprimir')) setTimeout(() => window.print(), 300);
    }, []);

    return (
        <div className="flex min-h-screen flex-col items-center gap-4 bg-[#f6f4f0] p-6">
            <Head title={`Comprovante ${venda.numero}`} />
            <Button onClick={() => window.print()}>
                <Printer /> Imprimir
            </Button>
            <div className="w-[72mm] bg-white p-3 shadow">
                {usaDanfce(venda) ? <Danfce venda={venda} loja={loja} /> : <Cupom venda={venda} loja={loja} />}
            </div>
            {createPortal(
                <div className="area-impressao cupom">
                    {usaDanfce(venda) ? <Danfce venda={venda} loja={loja} /> : <Cupom venda={venda} loja={loja} />}
                </div>,
                document.body,
            )}
        </div>
    );
}
