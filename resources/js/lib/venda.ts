export interface NfceTela {
    id: number;
    numero: number;
    serie: number;
    chave: string | null;
    situacao: 'processando' | 'autorizada' | 'contingencia' | 'rejeitada' | 'cancelada';
    rotulo: string;
    contingencia: boolean;
    mensagem: string | null;
    protocolo: string | null;
    emitidaEm: string;
    autorizadaEm: string | null;
    urlQrcode: string | null;
    urlConsulta: string | null;
    tributos: string | null;
}

export interface VendaDetalhe {
    id: number;
    numero: string;
    quando: string;
    canal?: string;
    cliente: { id: number; nome: string; cpf: string } | null;
    vendedor: string;
    operador: string;
    subtotal: number;
    desconto: number;
    total: number;
    troco: number;
    observacao: string | null;
    cancelada: boolean;
    canceladaEm: string | null;
    canceladaPor: string | null;
    motivoCancelamento: string | null;
    nfce: NfceTela | null;
    /** Lei 12.741: texto dos tributos aproximados (null sem tabela do IBPT). */
    tributos: string | null;
    itens: {
        id: number;
        codigoFiscal: string;
        produtoId: number;
        codigo: string;
        produto: string;
        variacao: string;
        quantidade: number;
        preco: number;
        total: number;
    }[];
    pagamentos: { forma: string; valor: number; recebido: number | null; parcelas: number }[];
    trocas?: { id: number; numero: string; quando: string; valor: number; destino: string }[];
}
