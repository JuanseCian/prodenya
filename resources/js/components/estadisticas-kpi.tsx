import { Link } from '@inertiajs/react';
import { ArrowDownRight, ArrowRight, ArrowUpRight } from 'lucide-react';

import type { LucideIcon } from 'lucide-react';

import type { EstadisticasData } from '@/components/estadisticas-types';

const tones = {
    blue: 'bg-[color-mix(in_srgb,var(--chart-1)_12%,transparent)] text-[var(--chart-1)]',
    green: 'bg-[color-mix(in_srgb,var(--chart-2)_14%,transparent)] text-[var(--chart-2)]',
    orange: 'bg-[color-mix(in_srgb,var(--chart-4)_14%,transparent)] text-[var(--chart-4)]',
    red: 'bg-[color-mix(in_srgb,var(--chart-5)_14%,transparent)] text-[var(--chart-5)]',
    neutral: 'bg-muted text-muted-foreground',
};

export type KpiTone = keyof typeof tones;

/**
 * Variación porcentual entre dos períodos; null cuando no hay base de comparación.
 */
export function variacion(
    actual: number,
    anterior: number | undefined,
): number | null {
    if (anterior === undefined || anterior === 0) {
        return null;
    }

    return Math.round(((actual - anterior) / anterior) * 100);
}

type Kpis = EstadisticasData['kpis'];

/**
 * Devuelve la variación de un KPI de flujo frente al período de comparación
 * y la etiqueta que la describe. Los KPIs de stock no deben usarlo.
 */
export function crearComparador(
    data: Pick<EstadisticasData, 'kpis' | 'comparacion' | 'filtros'>,
): { delta: (key: keyof Kpis) => number | null; label: string } {
    return {
        delta: (key) =>
            data.comparacion
                ? variacion(data.kpis[key], data.comparacion.kpis[key])
                : null,
        label:
            data.filtros.comparar === 'anio_anterior'
                ? 'vs. mismo período del año anterior'
                : 'vs. período anterior',
    };
}

export function EstadisticaKpi({
    label,
    value,
    detail,
    icon: Icon,
    tone = 'neutral',
    delta,
    deltaLabel = 'vs. período anterior',
    href,
}: {
    label: string;
    value: number;
    detail?: string;
    icon: LucideIcon;
    tone?: KpiTone;
    delta?: number | null;
    deltaLabel?: string;
    href?: string;
}) {
    const content = (
        <>
            <div className="flex items-start justify-between gap-3">
                <p className="text-xs font-medium text-muted-foreground">
                    {label}
                </p>
                <span
                    className={`grid size-8 shrink-0 place-items-center rounded-lg ${tones[tone]}`}
                >
                    <Icon size={16} strokeWidth={1.9} aria-hidden="true" />
                </span>
            </div>
            <p className="mt-1 text-3xl leading-none font-semibold tracking-tight text-foreground tabular-nums">
                {value.toLocaleString('es-AR')}
            </p>
            <div className="mt-3 flex min-h-4 flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                {delta !== undefined && delta !== null && (
                    <span
                        className={`inline-flex items-center gap-0.5 font-semibold ${delta >= 0 ? 'text-[var(--chart-2)]' : 'text-[var(--chart-5)]'}`}
                        title={deltaLabel}
                    >
                        {delta >= 0 ? (
                            <ArrowUpRight size={13} aria-hidden="true" />
                        ) : (
                            <ArrowDownRight size={13} aria-hidden="true" />
                        )}
                        {delta > 0 ? '+' : ''}
                        {delta}%<span className="sr-only">{deltaLabel}</span>
                    </span>
                )}
                {detail && <span className="truncate">{detail}</span>}
                {href && (
                    <ArrowRight
                        size={13}
                        className="ml-auto opacity-0 transition group-hover:opacity-100"
                        aria-hidden="true"
                    />
                )}
            </div>
        </>
    );

    const className = 'stats-glass group block min-w-0 px-4 py-4';

    if (href) {
        return (
            <Link
                href={href}
                className={`${className} transition hover:border-primary/40`}
            >
                {content}
            </Link>
        );
    }

    return <article className={className}>{content}</article>;
}
