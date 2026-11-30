import { useState } from 'react';

import type { Intervalo, NombreTotal } from '@/components/estadisticas-types';

type ChartSeries = {
    label: string;
    values: number[];
    color: string;
};

/**
 * Paleta única del módulo de estadísticas. Usa los tokens del tema para que
 * el modo oscuro tome automáticamente las variantes de `.dark`.
 */
export const CHART_COLORS = {
    primario: 'var(--chart-1)',
    positivo: 'var(--chart-2)',
    secundario: 'var(--chart-3)',
    atencion: 'var(--chart-4)',
    critico: 'var(--chart-5)',
    neutro: 'var(--muted-foreground)',
} as const;

/** Orden categórico: maximiza la distancia entre colores consecutivos. */
export const CATEGORICAL_COLORS = [
    CHART_COLORS.primario,
    CHART_COLORS.positivo,
    CHART_COLORS.atencion,
    CHART_COLORS.critico,
    CHART_COLORS.secundario,
    CHART_COLORS.neutro,
];

/** Colores con significado fijo para estados que se repiten en el módulo. */
export const ESTADO_COLORS: Record<string, string> = {
    abierto: CHART_COLORS.primario,
    abiertos: CHART_COLORS.primario,
    apertura: CHART_COLORS.primario,
    cerrado: CHART_COLORS.positivo,
    cerrados: CHART_COLORS.positivo,
    cierre: CHART_COLORS.positivo,
    completada: CHART_COLORS.positivo,
    realizado: CHART_COLORS.positivo,
    pendiente: CHART_COLORS.atencion,
    programado: CHART_COLORS.atencion,
    en_progreso: CHART_COLORS.primario,
    cancelada: CHART_COLORS.neutro,
    cancelado: CHART_COLORS.neutro,
    archivado: CHART_COLORS.neutro,
    archivados: CHART_COLORS.neutro,
};

export function colorPorEstado(nombre: string, index: number): string {
    return (
        ESTADO_COLORS[nombre.toLowerCase()] ??
        CATEGORICAL_COLORS[index % CATEGORICAL_COLORS.length]
    );
}

export function etiquetaEstado(nombre: string): string {
    const texto = nombre.replaceAll('_', ' ');

    return texto.charAt(0).toUpperCase() + texto.slice(1);
}

function EmptyState({ message = 'No hay datos para este período.' }) {
    return (
        <div className="grid min-h-40 place-items-center rounded-xl border border-dashed border-border px-5 text-center text-sm text-muted-foreground">
            {message}
        </div>
    );
}

export function TrendChart({
    intervals,
    values,
    label = 'Evolución',
    series,
    height = 240,
}: {
    intervals: Intervalo[];
    values: number[];
    label?: string;
    series?: ChartSeries[];
    height?: number;
}) {
    const [activeIndex, setActiveIndex] = useState<number | null>(null);

    if (intervals.length === 0) {
        return <EmptyState />;
    }

    const chartSeries =
        series && series.length > 0
            ? series
            : [{ label, values, color: CHART_COLORS.primario }];
    const width = 760;
    const padding = { top: 16, right: 16, bottom: 30, left: 36 };
    const chartHeight = height - padding.top - padding.bottom;
    const chartWidth = width - padding.left - padding.right;
    const maximum = Math.max(...chartSeries.flatMap((item) => item.values), 1);
    const step =
        intervals.length > 1 ? chartWidth / (intervals.length - 1) : chartWidth;
    const labelStep = Math.max(1, Math.ceil(intervals.length / 6));
    const showDots = intervals.length <= 31;
    const valuesSummary = chartSeries
        .flatMap((item) =>
            intervals.map(
                (interval, index) =>
                    `${item.label}, ${interval.label}: ${item.values[index] ?? 0}`,
            ),
        )
        .join('. ');

    const xFor = (index: number): number =>
        intervals.length > 1 ? padding.left + index * step : width / 2;
    const yFor = (value: number): number =>
        height - padding.bottom - (value / maximum) * chartHeight;

    return (
        <div onMouseLeave={() => setActiveIndex(null)}>
            <div className="mb-3 flex min-h-5 flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
                {chartSeries.length > 1 &&
                    chartSeries.map((item) => (
                        <span
                            key={item.label}
                            className="inline-flex items-center gap-1.5"
                        >
                            <span
                                className="h-0.5 w-3 rounded-full"
                                style={{ backgroundColor: item.color }}
                            />
                            {item.label}
                        </span>
                    ))}
                {activeIndex !== null && (
                    <span className="ml-auto font-medium text-foreground tabular-nums">
                        {intervals[activeIndex].label}
                        {chartSeries.map((item) => (
                            <span
                                className="ml-3 text-muted-foreground"
                                key={item.label}
                            >
                                {chartSeries.length > 1
                                    ? `${item.label}: `
                                    : ''}
                                <strong className="text-foreground">
                                    {item.values[activeIndex] ?? 0}
                                </strong>
                            </span>
                        ))}
                    </span>
                )}
            </div>
            <svg
                viewBox={`0 0 ${width} ${height}`}
                className="h-auto w-full"
                role="img"
                aria-label={`${label}. ${valuesSummary}`}
            >
                {[0, 0.5, 1].map((fraction) => {
                    const y = height - padding.bottom - fraction * chartHeight;

                    return (
                        <g key={fraction}>
                            <line
                                x1={padding.left}
                                x2={width - padding.right}
                                y1={y}
                                y2={y}
                                stroke="var(--stats-chart-grid)"
                                strokeDasharray={
                                    fraction === 0 ? undefined : '3 6'
                                }
                            />
                            <text
                                x={padding.left - 8}
                                y={y + 4}
                                textAnchor="end"
                                fill="var(--stats-chart-label)"
                                fontSize="11"
                            >
                                {Math.round(maximum * fraction)}
                            </text>
                        </g>
                    );
                })}

                {chartSeries.map((item) => (
                    <g key={item.label}>
                        <polyline
                            points={item.values
                                .map(
                                    (value, index) =>
                                        `${xFor(index)},${yFor(value)}`,
                                )
                                .join(' ')}
                            fill="none"
                            stroke={item.color}
                            strokeLinecap="round"
                            strokeLinejoin="round"
                            strokeWidth="2.25"
                        />
                        {showDots &&
                            item.values.map((value, index) => (
                                <circle
                                    key={`${item.label}-${intervals[index]?.key ?? index}`}
                                    cx={xFor(index)}
                                    cy={yFor(value)}
                                    r="2.5"
                                    fill="var(--stats-surface)"
                                    stroke={item.color}
                                    strokeWidth="1.75"
                                />
                            ))}
                    </g>
                ))}

                {activeIndex !== null && (
                    <g aria-hidden="true">
                        <line
                            x1={xFor(activeIndex)}
                            x2={xFor(activeIndex)}
                            y1={padding.top}
                            y2={height - padding.bottom}
                            stroke="var(--stats-chart-label)"
                            strokeDasharray="3 5"
                        />
                        {chartSeries.map((item) => (
                            <circle
                                key={item.label}
                                cx={xFor(activeIndex)}
                                cy={yFor(item.values[activeIndex] ?? 0)}
                                r="4.5"
                                fill="var(--stats-surface)"
                                stroke={item.color}
                                strokeWidth="2.25"
                            />
                        ))}
                    </g>
                )}

                {intervals.map((interval, index) => {
                    const previousX =
                        intervals.length > 1
                            ? padding.left + (index - 0.5) * step
                            : 0;
                    const nextX =
                        intervals.length > 1
                            ? padding.left + (index + 0.5) * step
                            : width;

                    return (
                        <rect
                            key={`focus-${interval.key}`}
                            x={Math.max(padding.left, previousX)}
                            y={padding.top}
                            width={
                                Math.min(width - padding.right, nextX) -
                                Math.max(padding.left, previousX)
                            }
                            height={chartHeight}
                            fill="transparent"
                            role="button"
                            tabIndex={0}
                            aria-label={`${interval.label}: ${chartSeries.map((item) => `${item.label} ${item.values[index] ?? 0}`).join(', ')}`}
                            onFocus={() => setActiveIndex(index)}
                            onBlur={() => setActiveIndex(null)}
                            onMouseEnter={() => setActiveIndex(index)}
                        />
                    );
                })}

                {intervals.map((interval, index) => {
                    if (
                        index % labelStep !== 0 &&
                        index !== intervals.length - 1
                    ) {
                        return null;
                    }

                    if (
                        index !== intervals.length - 1 &&
                        intervals.length - 1 - index < labelStep / 2
                    ) {
                        return null;
                    }

                    return (
                        <text
                            key={interval.key}
                            x={xFor(index)}
                            y={height - 8}
                            textAnchor="middle"
                            fill="var(--stats-chart-label)"
                            fontSize="11"
                        >
                            {interval.label}
                        </text>
                    );
                })}
            </svg>
        </div>
    );
}

export function BarsChart({
    items,
    color = CHART_COLORS.positivo,
    colorFor,
    limit = 8,
    formatLabel,
}: {
    items: NombreTotal[];
    color?: string;
    colorFor?: (item: NombreTotal, index: number) => string;
    limit?: number;
    formatLabel?: (nombre: string) => string;
}) {
    const [expanded, setExpanded] = useState(false);
    const withData = items.filter((item) => item.total > 0);
    const visibleItems = expanded ? withData : withData.slice(0, limit);
    const hiddenCount = withData.length - visibleItems.length;
    const maximum = Math.max(...withData.map((item) => item.total), 1);

    if (withData.length === 0) {
        return <EmptyState />;
    }

    return (
        <div>
            <ul className="space-y-3" aria-label="Distribución por categoría">
                {visibleItems.map((item, index) => {
                    const barColor = colorFor ? colorFor(item, index) : color;

                    return (
                        <li key={item.nombre}>
                            <div className="mb-1 flex items-baseline justify-between gap-3 text-sm">
                                <span className="min-w-0 truncate text-foreground/85">
                                    {formatLabel
                                        ? formatLabel(item.nombre)
                                        : item.nombre}
                                </span>
                                <strong className="shrink-0 font-semibold text-foreground tabular-nums">
                                    {item.total.toLocaleString('es-AR')}
                                </strong>
                            </div>
                            <div className="h-1.5 overflow-hidden rounded-full bg-muted">
                                <div
                                    className="h-full rounded-full"
                                    style={{
                                        width: `${(item.total / maximum) * 100}%`,
                                        backgroundColor: barColor,
                                    }}
                                />
                            </div>
                        </li>
                    );
                })}
            </ul>
            {(hiddenCount > 0 || expanded) && withData.length > limit && (
                <button
                    type="button"
                    onClick={() => setExpanded((value) => !value)}
                    className="mt-4 text-xs font-semibold text-primary hover:underline"
                >
                    {expanded ? 'Ver menos' : `Ver ${hiddenCount} más`}
                </button>
            )}
        </div>
    );
}

export function DonutChart({
    items,
    colorFor = colorPorEstado,
    formatLabel = etiquetaEstado,
    centerLabel = 'Total',
}: {
    items: NombreTotal[];
    colorFor?: (nombre: string, index: number) => string;
    formatLabel?: (nombre: string) => string;
    centerLabel?: string;
}) {
    const total = items.reduce((sum, item) => sum + item.total, 0);

    if (items.length === 0 || total === 0) {
        return <EmptyState />;
    }

    const segments = items.map((item, index) => ({
        ...item,
        color: colorFor(item.nombre, index),
        length: (item.total / total) * 100,
        offset: items
            .slice(0, index)
            .reduce((sum, previous) => sum + (previous.total / total) * 100, 0),
    }));

    return (
        <div className="flex flex-wrap items-center gap-6">
            <div className="relative size-32 shrink-0">
                <svg
                    viewBox="0 0 42 42"
                    className="size-full -rotate-90"
                    role="img"
                    aria-label={`Distribución: ${items.map((item) => `${formatLabel(item.nombre)} ${item.total}`).join(', ')}`}
                >
                    <circle
                        cx="21"
                        cy="21"
                        r="15.9"
                        fill="none"
                        stroke="var(--stats-chart-grid)"
                        strokeWidth="5"
                    />
                    {segments.map((segment) => (
                        <circle
                            key={segment.nombre}
                            cx="21"
                            cy="21"
                            r="15.9"
                            fill="none"
                            stroke={segment.color}
                            strokeWidth="5"
                            strokeDasharray={`${segment.length} ${100 - segment.length}`}
                            strokeDashoffset={-segment.offset}
                        />
                    ))}
                </svg>
                <div className="absolute inset-0 grid place-content-center text-center">
                    <strong className="text-xl leading-none font-semibold text-foreground tabular-nums">
                        {total.toLocaleString('es-AR')}
                    </strong>
                    <span className="mt-1 text-[0.7rem] text-muted-foreground">
                        {centerLabel}
                    </span>
                </div>
            </div>
            <ul className="min-w-[160px] flex-1 space-y-2 text-sm">
                {segments.map((segment) => (
                    <li
                        key={segment.nombre}
                        className="flex items-center justify-between gap-4"
                    >
                        <span className="flex min-w-0 items-center gap-2">
                            <span
                                className="size-2.5 shrink-0 rounded-full"
                                style={{ backgroundColor: segment.color }}
                            />
                            <span className="truncate text-foreground/85">
                                {formatLabel(segment.nombre)}
                            </span>
                        </span>
                        <span className="shrink-0 tabular-nums">
                            <strong className="font-semibold text-foreground">
                                {segment.total.toLocaleString('es-AR')}
                            </strong>
                            <span className="ml-1.5 text-xs text-muted-foreground">
                                {Math.round(segment.length)}%
                            </span>
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}
