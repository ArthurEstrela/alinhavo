import { Input } from '@/components/ui/input';
import { atalhosDePeriodo } from '@/lib/datas';
import { router } from '@inertiajs/react';

/** Atalhos (hoje, 7 dias, mês…) e datas livres. Recarrega a página com ?de=&ate=. */
export function Periodo({ rota, de, ate, extras = {} }: { rota: string; de: string; ate: string; extras?: Record<string, unknown> }) {
    const ir = (novoDe: string, novoAte: string) => router.get(rota, { ...extras, de: novoDe, ate: novoAte }, { preserveState: true, replace: true });

    return (
        <div className="flex flex-wrap items-center gap-2">
            {atalhosDePeriodo().map((a) => {
                const ativo = a.de === de && a.ate === ate;
                return (
                    <button
                        key={a.rotulo}
                        onClick={() => ir(a.de, a.ate)}
                        className={`rounded-full border px-4 py-1.5 text-sm font-medium ${ativo ? 'bg-grafite border-grafite text-white' : 'bg-card'}`}
                    >
                        {a.rotulo}
                    </button>
                );
            })}
            <div className="flex items-center gap-1 text-sm">
                <Input
                    type="date"
                    aria-label="De"
                    className="h-9 w-40 bg-white"
                    value={de}
                    onChange={(e) => e.target.value && ir(e.target.value, ate)}
                />
                <span className="text-muted-foreground">a</span>
                <Input
                    type="date"
                    aria-label="Até"
                    className="h-9 w-40 bg-white"
                    value={ate}
                    onChange={(e) => e.target.value && ir(de, e.target.value)}
                />
            </div>
        </div>
    );
}
