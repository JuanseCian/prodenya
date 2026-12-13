import { Link } from '@inertiajs/react';
import { ArrowDownRight, ArrowUpRight } from 'lucide-react';

import type { LucideIcon } from 'lucide-react';

import { BI_COLORES, Sparkline } from '@/components/estadisticas-graficos';
import type { EstadisticasData } from '@/components/estadisticas-types';

/** Tono del ícono y de la mini tendencia de cada tarjeta. */
const tones = {
    blue: BI_COLORES.azul,
    green: BI_COLORES.verde,
    orange: BI_COLORES.ambar,
    red: BI_COLORES.rojo,
    neutral: BI_COLORES.gris,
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

/**
 * Tarjeta KPI estilo Comunidad: título, valor, ícono, variación frente al
 * período comparado y mini tendencia del período (solo para indicadores de flujo).
 */
export function EstadisticaKpi({
    label,
    value,
    detail,
    icon: Icon,
    tone = 'blue',
    delta,
    deltaLabel = 'vs. período anterior',
    serie,
    href,
}: {
    label: string;
    value: number;
    detail?: string;
    icon: LucideIcon;
    tone?: KpiTone;
    delta?: number | null;
    deltaLabel?: string;
    serie?: number[];
    href?: string;
}) {
    const color = tones[tone];
    const content = (
        <>
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="truncate text-[0.72rem] font-bold tracking-wider text-[var(--bi-muted)] uppercase">
                        {label}
                    </p>
                    <p className="mt-1.5 text-[1.85rem] leading-none font-bold tracking-tight text-[var(--bi-ink)] tabular-nums">
                        {value.toLocaleString('es-AR')}
                    </p>
                </div>
                <span
                    className="grid size-12 shrink-0 place-items-center rounded-2xl"
                    style={{
                        color,
                        backgroundColor: `color-mix(in srgb, ${color} 12%, transparent)`,
                    }}
                >
                    <Icon size={22} strokeWidth={1.8} aria-hidden="true" />
                </span>
            </div>

            <div className="mt-3 flex min-h-5 flex-wrap items-center gap-x-2 gap-y-1 text-xs text-[var(--bi-muted)]">
                {delta !== undefined && delta !== null && (
                    <span
                        className={`inline-flex items-center gap-0.5 rounded-full px-1.5 py-0.5 font-semibold ${delta >= 0 ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' : 'bg-red-500/10 text-red-600 dark:text-red-400'}`}
                        title={deltaLabel}
                    >
                        {delta >= 0 ? (
                            <ArrowUpRight size={12} aria-hidden="true" />
                        ) : (
                            <ArrowDownRight size={12} aria-hidden="true" />
                        )}
                        {delta > 0 ? '+' : ''}
                        {delta}%<span className="sr-only"> {deltaLabel}</span>
                    </span>
                )}
                {detail && <span className="truncate">{detail}</span>}
            </div>

            {serie && serie.some((valor) => valor > 0) && (
                <div className="mt-2 -mb-1">
                    <Sparkline valores={serie} color={color} />
                </div>
            )}
        </>
    );

    const className = 'stats-card block min-w-0 p-5';

    if (href) {
        return (
            <Link
                href={href}
                className={`${className} transition hover:-translate-y-0.5 hover:shadow-md`}
            >
                {content}
            </Link>
        );
    }

    return <article className={className}>{content}</article>;
}
