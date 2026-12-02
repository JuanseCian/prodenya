import type { ReactNode } from 'react';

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
        <section className={`stats-glass min-w-0 p-5 sm:p-6 ${className}`}>
            <header className="mb-5 flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                <div className="min-w-0">
                    <h2 className="text-base font-semibold tracking-tight text-foreground">
                        {title}
                    </h2>
                    {description && (
                        <p className="mt-0.5 text-xs text-muted-foreground">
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

export function StatsPage({ children }: { children: ReactNode }) {
    return (
        <div className="stats-glass-page min-h-[calc(100dvh-4rem)] px-4 py-6 sm:px-6 lg:px-8">
            <div className="mx-auto flex max-w-[1400px] flex-col gap-5">
                {children}
            </div>
        </div>
    );
}
