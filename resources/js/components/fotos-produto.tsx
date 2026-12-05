import { Button } from '@/components/ui/button';
import { router } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, ImagePlus, LoaderCircle, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';

export interface FotoTela {
    id: number;
    cor: string | null;
    miniatura: string;
    url: string;
}

/** Fotos do produto para o site: enviar, ordenar (a primeira é a capa), ligar a uma cor, apagar. */
export function FotosProduto({ produtoId, fotos, cores }: { produtoId: number; fotos: FotoTela[]; cores: string[] }) {
    const entrada = useRef<HTMLInputElement>(null);
    const [enviando, setEnviando] = useState(false);
    const [erro, setErro] = useState<string | null>(null);
    const [corNova, setCorNova] = useState('');

    // Uma foto por vez: cada envio fica pequeno (limite do servidor) e o erro de uma não perde as outras.
    const enviar = async (arquivos: FileList | null) => {
        if (!arquivos?.length) return;
        setErro(null);
        setEnviando(true);
        const lista = Array.from(arquivos);
        for (const arquivo of lista) {
            await new Promise<void>((pronto) =>
                router.post(
                    route('produtos.fotos.store', produtoId),
                    { fotos: [arquivo], cor: corNova },
                    {
                        forceFormData: true,
                        preserveScroll: true,
                        onError: (e) => setErro(`${arquivo.name}: ${Object.values(e)[0] ?? 'não foi possível enviar.'}`),
                        onFinish: () => pronto(),
                    },
                ),
            );
        }
        setEnviando(false);
        if (entrada.current) entrada.current.value = '';
    };

    const mover = (indice: number, direcao: -1 | 1) => {
        const ordem = fotos.map((f) => f.id);
        const alvo = indice + direcao;
        [ordem[indice], ordem[alvo]] = [ordem[alvo], ordem[indice]];
        router.put(route('produtos.fotos.ordenar', produtoId), { ordem }, { preserveScroll: true });
    };

    return (
        <section className="bg-card flex flex-col gap-4 rounded-xl border p-6">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 className="text-base font-semibold">Fotos para o site</h2>
                    <p className="text-muted-foreground text-sm">A primeira é a capa. Fotos em pé (3:4) ficam melhores. Até 12 fotos.</p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {cores.length > 0 && (
                        <select
                            aria-label="Cor das fotos novas"
                            className="h-9 rounded-md border bg-white px-2 text-sm"
                            value={corNova}
                            onChange={(e) => setCorNova(e.target.value)}
                        >
                            <option value="">Todas as cores</option>
                            {cores.map((c) => (
                                <option key={c}>{c}</option>
                            ))}
                        </select>
                    )}
                    <Button type="button" variant="outline" size="sm" disabled={enviando} onClick={() => entrada.current?.click()}>
                        {enviando ? <LoaderCircle className="animate-spin" /> : <ImagePlus />} Adicionar fotos
                    </Button>
                    <input
                        ref={entrada}
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        multiple
                        className="hidden"
                        onChange={(e) => enviar(e.target.files)}
                    />
                </div>
            </div>
            {erro && <p className="text-destructive text-sm">{erro}</p>}

            {fotos.length === 0 ? (
                <button
                    type="button"
                    onClick={() => entrada.current?.click()}
                    onDragOver={(e) => e.preventDefault()}
                    onDrop={(e) => {
                        e.preventDefault();
                        enviar(e.dataTransfer.files);
                    }}
                    className="text-muted-foreground hover:bg-muted/50 flex h-36 items-center justify-center rounded-lg border-2 border-dashed text-sm"
                >
                    Arraste as fotos aqui ou clique para escolher
                </button>
            ) : (
                <ul className="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
                    {fotos.map((f, i) => (
                        <li key={f.id} className="flex flex-col gap-1.5">
                            <div className="relative aspect-[3/4] overflow-hidden rounded-lg border bg-white">
                                <img src={f.miniatura} alt="" className="size-full object-cover" />
                                {i === 0 && (
                                    <span className="bg-grafite absolute top-1.5 left-1.5 rounded px-1.5 py-0.5 text-[10px] font-semibold text-white">
                                        CAPA
                                    </span>
                                )}
                            </div>
                            {cores.length > 0 && (
                                <select
                                    aria-label="Cor desta foto"
                                    className="h-8 rounded-md border bg-white px-1.5 text-xs"
                                    value={f.cor ?? ''}
                                    onChange={(e) =>
                                        router.put(
                                            route('produtos.fotos.update', [produtoId, f.id]),
                                            { cor: e.target.value || null },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <option value="">Todas as cores</option>
                                    {cores.map((c) => (
                                        <option key={c}>{c}</option>
                                    ))}
                                </select>
                            )}
                            <div className="flex justify-between">
                                <div className="flex">
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        className="size-7"
                                        disabled={i === 0}
                                        onClick={() => mover(i, -1)}
                                        aria-label="Mover para a esquerda"
                                    >
                                        <ArrowLeft />
                                    </Button>
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        className="size-7"
                                        disabled={i === fotos.length - 1}
                                        onClick={() => mover(i, 1)}
                                        aria-label="Mover para a direita"
                                    >
                                        <ArrowRight />
                                    </Button>
                                </div>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    className="size-7"
                                    aria-label="Apagar foto"
                                    onClick={() =>
                                        confirm('Apagar esta foto?') &&
                                        router.delete(route('produtos.fotos.destroy', [produtoId, f.id]), { preserveScroll: true })
                                    }
                                >
                                    <Trash2 />
                                </Button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
