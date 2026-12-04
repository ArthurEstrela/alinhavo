import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { type ReactNode } from 'react';

/** Rótulo + campo + ajuda + erro, sempre no mesmo formato. */
export function Campo({
    id,
    rotulo,
    erro,
    ajuda,
    children,
    className = '',
}: {
    id: string;
    rotulo: ReactNode;
    erro?: string;
    ajuda?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={`grid content-start gap-2 ${className}`}>
            <Label htmlFor={id}>{rotulo}</Label>
            {children}
            {ajuda && <p className="text-muted-foreground text-xs">{ajuda}</p>}
            <InputError message={erro} />
        </div>
    );
}

export const classeCampo = 'h-11 bg-white';
