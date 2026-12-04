import { Input } from '@/components/ui/input';
import { LoaderCircle, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

export interface ProdutoBusca {
    id: number;
    codigo: string;
    nome: string;
    custo: number;
    variacoes: { id: number; descricao: string; valor1: string | null; valor2: string | null; quantidade: number }[];
}

/** Busca de produto por nome, código ou código de barras (o leitor funciona aqui). */
export function BuscaProduto({ aoEscolher, autoFocus = false }: { aoEscolher: (p: ProdutoBusca) => void; autoFocus?: boolean }) {
    const [texto, setTexto] = useState('');
    const [resultados, setResultados] = useState<ProdutoBusca[]>([]);
    const [carregando, setCarregando] = useState(false);
    const campo = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (texto.trim().length < 2) {
            setResultados([]);
            return;
        }
        const controle = new AbortController();
        const id = setTimeout(async () => {
            setCarregando(true);
            try {
                const r = await fetch(route('entradas.buscar', { busca: texto.trim() }), {
                    signal: controle.signal,
                    headers: { Accept: 'application/json' },
                });
                const lista: ProdutoBusca[] = await r.json();
                setResultados(lista);
                // Leitor de código de barras: um resultado exato entra direto.
                if (lista.length === 1 && /^\d{8,14}$/.test(texto.trim())) {
                    aoEscolher(lista[0]);
                    setTexto('');
                    setResultados([]);
                }
            } catch {
                /* busca cancelada */
            } finally {
                setCarregando(false);
            }
        }, 250);
        return () => {
            clearTimeout(id);
            controle.abort();
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [texto]);

    return (
        <div className="relative">
            <div className="bg-card flex h-12 items-center gap-2 rounded-lg border px-3">
                {carregando ? (
                    <LoaderCircle className="text-muted-foreground size-4 animate-spin" />
                ) : (
                    <Search className="text-muted-foreground size-4" />
                )}
                <Input
                    ref={campo}
                    autoFocus={autoFocus}
                    type="search"
                    aria-label="Adicionar produto"
                    placeholder="Adicionar produto: nome, código ou passe o leitor"
                    value={texto}
                    onChange={(e) => setTexto(e.target.value)}
                    onKeyDown={(e) => e.key === 'Enter' && e.preventDefault()}
                    className="h-auto border-0 bg-transparent p-0 shadow-none focus-visible:ring-0"
                />
            </div>
            {resultados.length > 0 && (
                <ul className="bg-card absolute z-10 mt-1 w-full overflow-hidden rounded-lg border shadow-lg">
                    {resultados.map((p) => (
                        <li key={p.id}>
                            <button
                                type="button"
                                className="hover:bg-muted flex w-full items-center justify-between gap-3 px-4 py-2.5 text-left text-sm"
                                onClick={() => {
                                    aoEscolher(p);
                                    setTexto('');
                                    setResultados([]);
                                    campo.current?.focus();
                                }}
                            >
                                <span>
                                    <span className="text-muted-foreground font-mono">{p.codigo}</span> {p.nome}
                                </span>
                                <span className="text-muted-foreground text-xs">{p.variacoes.length} variações</span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
