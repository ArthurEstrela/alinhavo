import { dinheiro } from '@/lib/formato';
import { useEffect, useRef, useState } from 'react';

interface Ponto {
    rotulo: string; // eixo x
    detalhe: string; // dica ao passar o mouse
    valor: number;
}

/** Arredonda o topo do eixo para um número "redondo" (1, 2, 5 × 10^n). */
function topoRedondo(max: number): number {
    if (max <= 0) return 100;
    const base = 10 ** Math.floor(Math.log10(max));
    return ([1, 2, 5, 10].map((m) => m * base).find((v) => v >= max) ?? 10 * base) as number;
}

const compacto = new Intl.NumberFormat('pt-BR', { notation: 'compact', maximumFractionDigits: 1 });

/**
 * Barras de uma série só (ex.: vendido por dia). Barras finas com topo arredondado,
 * grade discreta, valor completo ao passar o mouse ou focar com o teclado.
 */
export function GraficoBarras({ pontos, titulo, altura = 200 }: { pontos: Ponto[]; titulo: string; altura?: number }) {
    const [ativo, setAtivo] = useState<number | null>(null);
    // Desenha na largura real (sem esticar o SVG): a altura e o texto ficam do mesmo tamanho em qualquer tela.
    const caixa = useRef<HTMLElement>(null);
    const [largura, setLargura] = useState(720);
    useEffect(() => {
        const el = caixa.current;
        if (!el) return;
        const medir = () => setLargura(Math.max(280, Math.round(el.getBoundingClientRect().width)));
        medir();
        const obs = new ResizeObserver(medir);
        obs.observe(el);
        return () => obs.disconnect();
    }, []);
    const margem = { topo: 12, direita: 8, base: 28, esquerda: 52 };
    const areaL = largura - margem.esquerda - margem.direita;
    const areaA = altura - margem.topo - margem.base;
    const topo = topoRedondo(Math.max(...pontos.map((p) => p.valor), 0));
    const passo = areaL / Math.max(pontos.length, 1);
    const barra = Math.max(2, Math.min(28, passo - 2)); // 2px de respiro entre barras
    const marcasX = Math.max(1, Math.ceil(pontos.length / Math.max(2, Math.floor(areaL / 64)))); // rótulo a cada ~64 px
    const y = (v: number) => margem.topo + areaA - (v / topo) * areaA;

    return (
        <figure ref={caixa} className="relative">
            <figcaption className="sr-only">{titulo}</figcaption>
            <svg width={largura} height={altura} viewBox={`0 0 ${largura} ${altura}`} className="block max-w-full" role="img" aria-label={titulo}>
                {[0, 0.5, 1].map((f) => (
                    <g key={f}>
                        <line
                            x1={margem.esquerda}
                            x2={largura - margem.direita}
                            y1={y(topo * f)}
                            y2={y(topo * f)}
                            stroke="var(--border)"
                            strokeWidth={1}
                        />
                        <text x={margem.esquerda - 8} y={y(topo * f) + 4} textAnchor="end" className="fill-muted-foreground text-[11px]">
                            {compacto.format(topo * f)}
                        </text>
                    </g>
                ))}
                {pontos.map((p, i) => {
                    const x = margem.esquerda + i * passo + (passo - barra) / 2;
                    const h = Math.max(0, y(0) - y(p.valor));
                    const r = Math.min(4, barra / 2, h);
                    return (
                        <g
                            key={i}
                            tabIndex={0}
                            onMouseEnter={() => setAtivo(i)}
                            onMouseLeave={() => setAtivo(null)}
                            onFocus={() => setAtivo(i)}
                            onBlur={() => setAtivo(null)}
                            className="outline-none"
                        >
                            {/* área de toque maior que a barra */}
                            <rect x={margem.esquerda + i * passo} y={margem.topo} width={passo} height={areaA} fill="transparent" />
                            {h > 0 && (
                                <path
                                    d={`M${x},${y(0)} V${y(p.valor) + r} Q${x},${y(p.valor)} ${x + r},${y(p.valor)} H${x + barra - r} Q${x + barra},${y(p.valor)} ${x + barra},${y(p.valor) + r} V${y(0)} Z`}
                                    fill={ativo === i ? '#1c1b19' : '#9a7a3a'}
                                />
                            )}
                            {i % marcasX === 0 && (
                                <text x={x + barra / 2} y={altura - 8} textAnchor="middle" className="fill-muted-foreground text-[11px]">
                                    {p.rotulo}
                                </text>
                            )}
                        </g>
                    );
                })}
            </svg>
            {ativo !== null && (
                <div
                    className="bg-grafite pointer-events-none absolute top-0 rounded-md px-3 py-2 text-xs text-white shadow"
                    style={{ left: margem.esquerda + (ativo + 0.5) * passo, transform: 'translateX(-50%)' }}
                >
                    <div className="font-semibold">{dinheiro(pontos[ativo].valor)}</div>
                    <div className="text-[#d8d1c3]">{pontos[ativo].detalhe}</div>
                </div>
            )}
        </figure>
    );
}
