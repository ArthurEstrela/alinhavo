import { Paperclip } from 'lucide-react';
import { forwardRef } from 'react';

interface Props {
    arquivo: File | null;
    onEscolher: (arquivo: File | null) => void;
    accept?: string;
    id?: string;
    required?: boolean;
    rotulo?: string;
    'aria-label'?: string;
}

/** Campo de arquivo no visual do sistema (o nativo do navegador mostra "Choose File", em inglês). */
export const EscolherArquivo = forwardRef<HTMLInputElement, Props>(function EscolherArquivo(
    { arquivo, onEscolher, accept, id, required, rotulo = 'Escolher arquivo', ...resto },
    ref,
) {
    return (
        <label className="flex h-11 min-w-0 cursor-pointer items-center gap-3 rounded-md border bg-white pr-3 pl-1.5 text-sm focus-within:ring-2 focus-within:ring-[#c6a15b]">
            <input
                ref={ref}
                id={id}
                type="file"
                accept={accept}
                required={required}
                aria-label={resto['aria-label']}
                className="sr-only"
                onChange={(e) => onEscolher(e.target.files?.[0] ?? null)}
            />
            <span className="bg-secondary flex shrink-0 items-center gap-1.5 rounded px-3 py-1.5 font-medium">
                <Paperclip className="size-4" /> {rotulo}
            </span>
            <span className={`truncate ${arquivo ? '' : 'text-muted-foreground'}`}>{arquivo ? arquivo.name : 'Nenhum arquivo escolhido'}</span>
        </label>
    );
});
