import { Check, Copy } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface Props {
    texto: string;
    /** Qué se copia, para lectores de pantalla: "Copiar Apellido". */
    etiqueta: string;
    /** Muestra el texto "Copiar" junto al ícono. */
    conTexto?: boolean;
    className?: string;
}

async function copiarAlPortapapeles(texto: string): Promise<boolean> {
    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(texto);

            return true;
        }
    } catch {
        // Sin permiso para el portapapeles: se intenta con el método anterior.
    }

    const area = document.createElement('textarea');
    area.value = texto;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();

    const copiado = document.execCommand('copy');
    document.body.removeChild(area);

    return copiado;
}

/**
 * Botón que copia un texto al portapapeles y confirma con "Copiado" unos segundos.
 */
export default function BotonCopiar({
    texto,
    etiqueta,
    conTexto = false,
    className = '',
}: Props) {
    const [copiado, setCopiado] = useState(false);
    const temporizador = useRef<number | null>(null);

    useEffect(
        () => () => {
            if (temporizador.current !== null) {
                window.clearTimeout(temporizador.current);
            }
        },
        [],
    );

    const copiar = async () => {
        if (!(await copiarAlPortapapeles(texto))) {
            return;
        }

        setCopiado(true);

        if (temporizador.current !== null) {
            window.clearTimeout(temporizador.current);
        }

        temporizador.current = window.setTimeout(() => setCopiado(false), 2000);
    };

    return (
        <button
            type="button"
            onClick={copiar}
            aria-label={etiqueta}
            className={`inline-flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-md border border-[#D5DDD8] bg-white px-2.5 text-[13px] font-medium text-[#2C4A5E] transition hover:bg-[#F3F6F4] focus-visible:ring-2 focus-visible:ring-[#2C4A5E]/30 focus-visible:outline-none sm:h-9 dark:border-border dark:bg-card dark:text-foreground ${conTexto ? '' : 'w-10 sm:w-9'} ${className}`}
        >
            {copiado ? (
                <Check className="size-4 text-[#397461]" aria-hidden />
            ) : (
                <Copy className="size-4" aria-hidden />
            )}
            {conTexto && <span>{copiado ? 'Copiado' : 'Copiar'}</span>}
            <span className="sr-only" aria-live="polite">
                {copiado ? 'Copiado' : ''}
            </span>
        </button>
    );
}
