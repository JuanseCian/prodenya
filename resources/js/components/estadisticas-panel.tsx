import { ChevronDown } from 'lucide-react';
import { useId, useState } from 'react';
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
    const [comprimido, setComprimido] = useState(false);
    const panelId = useId();

    return (
        <section className={`stats-card min-w-0 p-4 sm:p-5 ${className}`}>
            <header className="mb-3 flex flex-wrap items-start justify-between gap-x-4 gap-y-1 sm:mb-4">
                <button
                    type="button"
                    onClick={() => setComprimido((actual) => !actual)}
                    aria-expanded={!comprimido}
                    aria-controls={panelId}
                    className="flex min-w-0 flex-1 items-start gap-2 rounded-md text-left focus-visible:ring-2 focus-visible:ring-[#2C4A5E]/30 focus-visible:outline-none"
                >
                    <ChevronDown
                        size={16}
                        className={`mt-0.5 shrink-0 text-[var(--bi-muted)] transition-transform duration-200 ease-[cubic-bezier(0.2,0,0,1)] ${comprimido ? '-rotate-90' : ''}`}
                        aria-hidden="true"
                    />
                    <span className="min-w-0">
                        <h2 className="text-sm font-semibold text-[var(--bi-ink)]">
                            {title}
                        </h2>
                        {description && (
                            <p className="mt-0.5 text-xs text-[var(--bi-muted)]">
                                {description}
                            </p>
                        )}
                    </span>
                </button>
                {action && <div className="shrink-0">{action}</div>}
            </header>
            <div
                id={panelId}
                className={`grid transition-[grid-template-rows] duration-250 ease-[cubic-bezier(0.32,0.72,0,1)] ${comprimido ? 'grid-rows-[0fr]' : 'grid-rows-[1fr]'}`}
            >
                <div className="overflow-hidden" inert={comprimido}>
                    {children}
                </div>
            </div>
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
