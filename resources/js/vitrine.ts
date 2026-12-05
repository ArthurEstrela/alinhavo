import Alpine from 'alpinejs';

interface Variacao {
    id: number;
    tamanho: string | null;
    cor: string | null;
    disponivel: number;
}

interface Foto {
    id: number;
    cor: string | null;
    url: string;
    grande: string;
    miniatura: string;
}

/** Página do produto: escolha de cor e tamanho, fotos da cor escolhida. */
Alpine.data('produto', (variacoes: Variacao[], fotos: Foto[], cores: string[]) => ({
    variacoes,
    todasFotos: fotos,
    cor: cores.length === 1 ? cores[0] : (null as string | null),
    tamanho: null as string | null,
    fotoAtual: 0,

    get fotos(): Foto[] {
        if (!this.cor) return this.todasFotos;
        const daCor = this.todasFotos.filter((f) => f.cor === this.cor || f.cor === null);
        return daCor.length ? daCor : this.todasFotos;
    },

    escolherCor(cor: string) {
        this.cor = cor;
        this.fotoAtual = 0;
        if (this.tamanho && !this.temTamanho(this.tamanho)) this.tamanho = null;
    },

    temCor(cor: string): boolean {
        return this.variacoes.some((v) => v.cor === cor && v.disponivel > 0);
    },

    temTamanho(tamanho: string): boolean {
        return this.variacoes.some((v) => v.tamanho === tamanho && (!this.cor || v.cor === this.cor) && v.disponivel > 0);
    },

    get escolhida(): Variacao | null {
        return (
            this.variacoes.find(
                (v) => (this.tamanho === null || v.tamanho === this.tamanho) && (this.cor === null || v.cor === this.cor) && v.disponivel > 0,
            ) ?? null
        );
    },

    get pronta(): boolean {
        const precisaTamanho = this.variacoes.some((v) => v.tamanho);
        const precisaCor = this.variacoes.some((v) => v.cor);
        return (!precisaTamanho || this.tamanho !== null) && (!precisaCor || this.cor !== null) && this.escolhida !== null;
    },

    get ultimas(): number | null {
        const v = this.pronta ? this.escolhida : null;
        return v && v.disponivel <= 2 ? v.disponivel : null;
    },
}));

// ---------------------------------------------------------------------------
// Checkout (RF69–RF71)

interface OpcaoFrete {
    servico: number;
    nome: string;
    empresa: string;
    preco: number;
    prazo: number | null;
}

interface DadosCartao {
    token: string;
    payment_method_id: string;
    issuer_id?: string | number | null;
    installments: number;
    payer?: Record<string, unknown>;
}

declare const MercadoPago: new (
    chave: string,
    opcoes: { locale: string },
) => {
    bricks: () => {
        create: (tipo: string, alvo: string, config: Record<string, unknown>) => Promise<{ unmount: () => void }>;
    };
};

const reais = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';

async function postar(url: string, corpo: unknown): Promise<{ ok: boolean; status: number; dados: Record<string, unknown> }> {
    const r = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
        body: JSON.stringify(corpo),
    });
    let dados: Record<string, unknown> = {};
    try {
        dados = await r.json();
    } catch {
        /* resposta vazia */
    }
    return { ok: r.ok, status: r.status, dados };
}

Alpine.data(
    'checkout',
    (cfg: { subtotal: number; urlFrete: string; urlEnviar: string; chaveMp: string | null; simulada: boolean; parcelas: number }) => ({
        nome: '',
        cpf: '',
        email: '',
        telefone: '',
        cep: '',
        logradouro: '',
        numero_endereco: '',
        complemento: '',
        bairro: '',
        cidade: '',
        uf: '',
        opcoes: [] as OpcaoFrete[],
        servico: null as number | null,
        calculando: false,
        erroFrete: '',
        forma: 'pix' as 'pix' | 'cartao',
        enviando: false,
        erro: '',
        erros: {} as Record<string, string[]>,
        cartaoSim: { numero: '', parcelas: 1 },
        brick: null as { unmount: () => void } | null,
        reais,

        get freteEscolhido(): OpcaoFrete | null {
            return this.opcoes.find((o) => o.servico === this.servico) ?? null;
        },
        get retirada(): boolean {
            return this.servico === 0;
        },
        get total(): number {
            return Math.round((cfg.subtotal + (this.freteEscolhido?.preco ?? 0)) * 100) / 100;
        },
        get pronto(): boolean {
            return this.servico !== null;
        },

        init() {
            this.$watch('total', () => this.montarBrick());
            this.$watch('forma', () => this.montarBrick());
        },

        mascaraCpf(v: string) {
            const d = v.replace(/\D/g, '').slice(0, 11);
            return d
                .replace(/(\d{3})(\d)/, '$1.$2')
                .replace(/(\d{3})(\d)/, '$1.$2')
                .replace(/(\d{3})(\d{1,2})$/, '$1-$2');
        },
        mascaraTelefone(v: string) {
            const d = v.replace(/\D/g, '').slice(0, 11);
            return d.length > 10 ? d.replace(/(\d{2})(\d{5})(\d{0,4})/, '($1) $2-$3') : d.replace(/(\d{2})(\d{4})(\d{0,4})/, '($1) $2-$3');
        },
        mascaraCep(v: string) {
            return v
                .replace(/\D/g, '')
                .slice(0, 8)
                .replace(/^(\d{5})(\d)/, '$1-$2');
        },

        async buscarCep() {
            const cep = this.cep.replace(/\D/g, '');
            if (cep.length !== 8) return;
            this.calculando = true;
            this.erroFrete = '';
            try {
                const via = await fetch(`https://viacep.com.br/ws/${cep}/json/`).then((r) => r.json());
                if (!via.erro) {
                    this.logradouro = via.logradouro || this.logradouro;
                    this.bairro = via.bairro || this.bairro;
                    this.cidade = via.localidade || this.cidade;
                    this.uf = via.uf || this.uf;
                }
            } catch {
                /* sem ViaCEP: a pessoa preenche */
            }
            const r = await postar(cfg.urlFrete, { cep });
            this.calculando = false;
            if (!r.ok) {
                this.opcoes = [];
                this.servico = null;
                this.erroFrete = (r.dados.erro as string) ?? 'Não foi possível calcular o frete.';
                return;
            }
            this.opcoes = r.dados.opcoes as OpcaoFrete[];
            if (!this.opcoes.some((o) => o.servico === this.servico)) this.servico = this.opcoes[0]?.servico ?? null;
        },

        async montarBrick() {
            if (this.brick) {
                this.brick.unmount();
                this.brick = null;
            }
            if (this.forma !== 'cartao' || !cfg.chaveMp || !this.pronto) return;
            await this.$nextTick();
            const mp = new MercadoPago(cfg.chaveMp, { locale: 'pt-BR' });
            this.brick = await mp.bricks().create('cardPayment', 'cartao-brick', {
                initialization: { amount: this.total, payer: { email: this.email } },
                customization: { paymentMethods: { maxInstallments: cfg.parcelas, minInstallments: 1 } },
                callbacks: {
                    onReady: () => {},
                    onError: () => {
                        this.erro = 'Não foi possível carregar o pagamento com cartão. Recarregue a página ou pague com Pix.';
                    },
                    onSubmit: (dados: DadosCartao) => this.enviar(dados),
                },
            });
        },

        erroDe(campo: string): string {
            return this.erros[campo]?.[0] ?? '';
        },

        async enviar(cartao: DadosCartao | null = null) {
            if (this.enviando) return;
            if (this.forma === 'cartao' && cfg.simulada && !cartao) {
                const n = this.cartaoSim.numero.replace(/\D/g, '');
                if (n.length < 13) {
                    this.erro = 'Digite o número do cartão de teste.';
                    return;
                }
                cartao = { token: 'SIM-' + n.slice(-4), payment_method_id: 'visa', installments: Number(this.cartaoSim.parcelas) };
            }
            this.enviando = true;
            this.erro = '';
            this.erros = {};
            const r = await postar(cfg.urlEnviar, {
                nome: this.nome,
                cpf: this.cpf,
                email: this.email,
                telefone: this.telefone,
                frete_servico: this.servico,
                cep: this.cep,
                logradouro: this.logradouro,
                numero_endereco: this.numero_endereco,
                complemento: this.complemento,
                bairro: this.bairro,
                cidade: this.cidade,
                uf: this.uf,
                forma: this.forma,
                cartao,
            });
            if (r.ok && r.dados.redirect) {
                window.location.href = r.dados.redirect as string;
                return;
            }
            this.enviando = false;
            if (r.status === 422 && r.dados.errors) {
                this.erros = r.dados.errors as Record<string, string[]>;
                this.erro = 'Confira os campos marcados.';
            } else {
                this.erro = (r.dados.erro as string) ?? (r.dados.message as string) ?? 'Não foi possível fechar o pedido. Tente de novo.';
            }
            if (r.dados.recarregar) setTimeout(() => window.location.reload(), 2500);
            // O cartão recusado precisa de um formulário novo.
            if (this.forma === 'cartao' && cfg.chaveMp) this.montarBrick();
            throw new Error(this.erro);
        },
    }),
);

// ---------------------------------------------------------------------------
// Página do pedido: QR do Pix e espera do pagamento

Alpine.data('pedidoPix', (cfg: { codigo: string; urlSituacao: string; expira: string | null }) => ({
    copiado: false,
    restante: '',
    async init() {
        const canvas = this.$refs.qr as HTMLCanvasElement | undefined;
        if (canvas && cfg.codigo) {
            const { default: QRCode } = await import('qrcode');
            QRCode.toCanvas(canvas, cfg.codigo, { width: 232, margin: 1 });
        }
        if (cfg.expira) {
            const fim = new Date(cfg.expira).getTime();
            const tique = () => {
                const s = Math.max(0, Math.floor((fim - Date.now()) / 1000));
                this.restante = `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
            };
            tique();
            setInterval(tique, 1000);
        }
        setInterval(async () => {
            const r = await fetch(cfg.urlSituacao, { headers: { Accept: 'application/json' } });
            if (r.ok && (await r.json()).situacao !== 'aguardando_pagamento') window.location.reload();
        }, 5000);
    },
    async copiar() {
        await navigator.clipboard.writeText(cfg.codigo);
        this.copiado = true;
        setTimeout(() => (this.copiado = false), 2500);
    },
}));

window.Alpine = Alpine;
Alpine.start();

declare global {
    interface Window {
        Alpine: typeof Alpine;
    }
}
