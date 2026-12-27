import type { AnchorHTMLAttributes, MouseEvent } from 'react';
import { descargarConProgreso } from '@/lib/descargar';

type Props = AnchorHTMLAttributes<HTMLAnchorElement> & { href: string };

/**
 * Enlace de descarga con la línea de carga fina. Sigue siendo un enlace común: con Ctrl, Cmd,
 * Shift o el botón del medio se abre como siempre.
 */
export default function EnlaceDescarga({
    href,
    onClick,
    children,
    ...props
}: Props) {
    const alHacerClic = (event: MouseEvent<HTMLAnchorElement>) => {
        onClick?.(event);

        if (
            event.defaultPrevented ||
            event.button !== 0 ||
            event.metaKey ||
            event.ctrlKey ||
            event.shiftKey ||
            event.altKey
        ) {
            return;
        }

        event.preventDefault();
        void descargarConProgreso(href);
    };

    return (
        <a href={href} onClick={alHacerClic} {...props}>
            {children}
        </a>
    );
}
