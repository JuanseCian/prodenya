import type { ReactNode } from 'react';

/** Bloque de un gráfico o listado: borde fino, título y, si hace falta, una aclaración breve. */
export function StatsPanel({
    title,
    description,
    action,
    className = '',
    children,
}: {
    title: string;
    description?: string;
    action?: ReactNode;
    className?: string;
    children: ReactNode;
}) {
    return (
        <section className={`stats-card min-w-0 p-4 sm:p-5 ${className}`}>
            <header className="mb-3 flex flex-wrap items-start justify-between gap-x-4 gap-y-1 sm:mb-4">
                <div className="min-w-0">
                    <h2 className="text-sm font-semibold text-[var(--bi-ink)]">
                        {title}
                    </h2>
                    {description && (
                        <p className="mt-0.5 text-xs text-[var(--bi-muted)]">
                            {description}
                        </p>
                    )}
                </div>
                {action && <div className="shrink-0">{action}</div>}
            </header>
            {children}
        </section>
    );
}

/** Contenido de cada página del panel. */
export function StatsPage({ children }: { children: ReactNode }) {
    return (
        <div className="px-3 py-4 sm:px-6 sm:py-6 lg:px-8">
            <div className="mx-auto flex max-w-[1600px] flex-col gap-4 sm:gap-6">
                {children}
            </div>
        </div>
    );
}
