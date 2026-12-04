import JsBarcode from 'jsbarcode';
import { useEffect, useRef } from 'react';

function ean13Valido(codigo: string): boolean {
    if (!/^\d{13}$/.test(codigo)) return false;
    const soma = codigo
        .slice(0, 12)
        .split('')
        .reverse()
        .reduce((s, d, i) => s + Number(d) * (i % 2 === 0 ? 3 : 1), 0);
    return (10 - (soma % 10)) % 10 === Number(codigo[12]);
}

/** Desenha EAN-13 quando o código é válido; senão usa CODE128 (aceita qualquer texto). */
export function CodigoDeBarras({ valor, altura = 34, largura = 1.4 }: { valor: string; altura?: number; largura?: number }) {
    const ref = useRef<SVGSVGElement>(null);

    useEffect(() => {
        if (!ref.current || !valor) return;
        try {
            JsBarcode(ref.current, valor, {
                format: ean13Valido(valor) ? 'EAN13' : 'CODE128',
                height: altura,
                width: largura,
                fontSize: 11,
                margin: 0,
                textMargin: 1,
                background: 'transparent',
            });
        } catch {
            ref.current.innerHTML = '';
        }
    }, [valor, altura, largura]);

    return <svg ref={ref} role="img" aria-label={`Código de barras ${valor}`} className="max-w-full" />;
}
