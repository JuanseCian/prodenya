import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

const COLUMNAS = {
    2: 'lg:grid-cols-2',
    3: 'lg:grid-cols-3',
    4: 'lg:grid-cols-4',
    5: 'lg:grid-cols-5',
} as const;

/**
 * Indicadores en un solo bloque, separados por líneas finas: dos columnas en el
 * celular y todos en una fila en pantallas grandes. Si en el celular queda uno
 * solo en la última fila, ocupa el ancho completo.
 */
export function FilaIndicadores({
    children,
    columnas = 4,
    etiqueta,
}: {
    children: ReactNode;
    columnas?: keyof typeof COLUMNAS;
    etiqueta: string;
}) {
    return (
        <section
            aria-label={etiqueta}
            className={`grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-[var(--bi-line)] bg-[var(--bi-line)] max-lg:[&>*:last-child:nth-child(odd)]:col-span-2 ${COLUMNAS[columnas]}`}
        >
            {children}
        </section>
    );
}

/**
 * Un indicador: etiqueta, número y, si corresponde, la variación frente al período
 * comparado y una aclaración breve.
 */
export function Indicador({
    label,
    value,
    detail,
    delta,
    deltaLabel = 'vs. período anterior',
    href,
}: {
    label: string;
    value: number | string;
    detail?: string;
    delta?: number | null;
    deltaLabel?: string;
    href?: string;
}) {
    const contenido = (
        <>
            <p className="truncate text-xs font-medium text-[var(--bi-muted)]">
                {label}
            </p>
            <p className="mt-1 text-xl leading-tight font-semibold text-[var(--bi-ink)] tabular-nums sm:text-2xl">
                {typeof value === 'number'
                    ? value.toLocaleString('es-AR')
                    : value}
            </p>
            {((delta !== undefined && delta !== null) || detail) && (
                <p className="mt-1 text-xs text-[var(--bi-muted)]">
                    {delta !== undefined && delta !== null && (
                        <span
                            className={`font-medium ${delta > 0 ? 'text-[#2F6B4F]' : delta < 0 ? 'text-[#B42318]' : ''}`}
                            title={deltaLabel}
                        >
                            {delta > 0 ? '+' : ''}
                            {delta}%
                            <span className="sr-only"> {deltaLabel}</span>
                        </span>
                    )}
                    {delta !== undefined && delta !== null && detail && ' · '}
                    {detail}
                </p>
            )}
        </>
    );

    const clase = 'block min-w-0 bg-[var(--bi-card)] px-4 py-3 sm:px-5 sm:py-4';

    if (href) {
        return (
            <Link
                href={href}
                className={`${clase} transition-colors hover:bg-[var(--bi-body)]`}
            >
                {contenido}
            </Link>
        );
    }

    return <div className={clase}>{contenido}</div>;
}
