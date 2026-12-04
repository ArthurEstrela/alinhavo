export interface VendaDetalhe {
    id: number;
    numero: string;
    quando: string;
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
    itens: { id: number; produtoId: number; codigo: string; produto: string; variacao: string; quantidade: number; preco: number; total: number }[];
    pagamentos: { forma: string; valor: number; recebido: number | null; parcelas: number }[];
}
