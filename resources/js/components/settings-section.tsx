import type { ReactNode } from 'react';

type Props = {
    title: string;
    description?: string;
    action?: ReactNode;
    children: ReactNode;
    className?: string;
};

export default function SettingsSection({
    title,
    description,
    action,
    children,
    className = '',
}: Props) {
    const titleId = `${title.toLowerCase().replaceAll(' ', '-')}-title`;

    return (
        <section
            className={`overflow-hidden rounded-2xl border border-border bg-card shadow-sm ${className}`}
            aria-labelledby={titleId}
        >
            <div className="flex flex-col gap-3 border-b border-border/80 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <div className="min-w-0">
                    <h2
                        id={titleId}
                        className="text-base font-semibold text-card-foreground sm:text-lg"
                    >
                        {title}
                    </h2>
                    {description && (
                        <p className="mt-1 max-w-2xl text-sm leading-6 text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
                {action}
            </div>
            <div className="px-4 py-5 sm:px-6 sm:py-6">{children}</div>
        </section>
    );
}
