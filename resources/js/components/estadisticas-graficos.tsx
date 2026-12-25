import { useId, useState } from 'react';
import {
    Area,
    AreaChart,
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    LabelList,
    Pie,
    PieChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

import type { Intervalo } from '@/components/estadisticas-types';
import { useIsMobile } from '@/hooks/use-mobile';

/** Paleta del panel (la misma de Comunidad). */
export const BI_COLORES = {
    azul: '#2563eb',
    celeste: '#60a5fa',
    verde: '#10b981',
    ambar: '#f59e0b',
    rojo: '#ef4444',
    violeta: '#8b5cf6',
    gris: '#94a3b8',
} as const;

const CATEGORICOS = [
    BI_COLORES.azul,
    BI_COLORES.verde,
    BI_COLORES.ambar,
    BI_COLORES.celeste,
    BI_COLORES.violeta,
    BI_COLORES.rojo,
    BI_COLORES.gris,
];

/** Colores con significado fijo para los estados que se repiten en el módulo. */
const COLORES_ESTADO: Record<string, string> = {
    abierto: BI_COLORES.azul,
    abiertos: BI_COLORES.azul,
    cerrado: BI_COLORES.verde,
    cerrados: BI_COLORES.verde,
    archivado: BI_COLORES.gris,
    archivados: BI_COLORES.gris,
    pendiente: BI_COLORES.ambar,
    en_progreso: BI_COLORES.celeste,
    completada: BI_COLORES.verde,
    cancelada: BI_COLORES.gris,
    programado: BI_COLORES.ambar,
    realizado: BI_COLORES.verde,
    cancelado: BI_COLORES.gris,
};

export function colorCategorico(index: number): string {
    return CATEGORICOS[index % CATEGORICOS.length];
}

export function colorDeEstado(nombre: string, index = 0): string {
    return COLORES_ESTADO[nombre.toLowerCase()] ?? colorCategorico(index);
}

/** "en_progreso" → "En progreso". */
export function etiquetaEstado(nombre: string): string {
    const texto = nombre.replaceAll('_', ' ').trim();

    return texto ? texto.charAt(0).toUpperCase() + texto.slice(1) : nombre;
}

const numero = (valor: number): string => valor.toLocaleString('es-AR');

/** Colores de ejes y grilla de los gráficos. */
const COLORES_EJES = {
    grilla: '#eef2f6',
    texto: '#64748b',
    pista: '#f1f5f9',
} as const;

function useColoresEjes() {
    return COLORES_EJES;
}

/** Tooltip oscuro, como el de Comunidad. */
type EntradaTooltip = {
    dataKey?: unknown;
    name?: unknown;
    value?: unknown;
    color?: string;
};

function Burbuja({
    active,
    payload,
    label,
}: {
    active?: boolean;
    payload?: ReadonlyArray<EntradaTooltip>;
    label?: unknown;
}) {
    if (!active || !payload?.length) {
        return null;
    }

    return (
        <div className="rounded-lg bg-[#0f172a] px-3 py-2 text-xs text-white shadow-lg">
            {label !== undefined && label !== '' && (
                <p className="mb-1 font-semibold">{String(label)}</p>
            )}
            {payload.map((item) => (
                <p
                    key={String(item.dataKey ?? item.name)}
                    className="flex items-center gap-2"
                >
                    <span
                        className="size-2 rounded-full"
                        style={{ backgroundColor: item.color }}
                    />
                    <span className="text-white/75">
                        {String(item.name ?? '')}
                    </span>
                    <strong className="ml-auto pl-3 tabular-nums">
                        {numero(Number(item.value ?? 0))}
                    </strong>
                </p>
            ))}
        </div>
    );
}

function SinDatos({ alto = 220 }: { alto?: number }) {
    const esMovil = useIsMobile();

    return (
        <div
            className="grid place-items-center px-2 text-center text-sm text-[var(--bi-muted)]"
            style={{ minHeight: esMovil ? 48 : Math.min(alto, 120) }}
        >
            Sin datos para el período y los filtros elegidos.
        </div>
    );
}

/** Tabla oculta con los mismos valores, para lectores de pantalla. */
function TablaAccesible({
    titulo,
    columnas,
    filas,
}: {
    titulo: string;
    columnas: string[];
    filas: Array<Array<string | number>>;
}) {
    return (
        <div className="sr-only">
            <table>
                <caption>{titulo}</caption>
                <thead>
                    <tr>
                        {columnas.map((columna) => (
                            <th key={columna} scope="col">
                                {columna}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {filas.map((fila, index) => (
                        <tr key={index}>
                            {fila.map((celda, columna) => (
                                <td key={columna}>{celda}</td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export type Serie = {
    label: string;
    values: number[];
    color: string;
};

/** Evolución en el tiempo: áreas con degradé, como el gráfico de tendencia de Comunidad. */
export function GraficoTendencia({
    intervalos,
    series,
    titulo,
    alto = 300,
}: {
    intervalos: Intervalo[];
    series: Serie[];
    titulo: string;
    alto?: number;
}) {
    const id = useId().replace(/:/g, '');
    const ejes = useColoresEjes();
    const esMovil = useIsMobile();
    const datos = intervalos.map((intervalo, index) => ({
        label: intervalo.label,
        ...Object.fromEntries(
            series.map((serie) => [serie.label, serie.values[index] ?? 0]),
        ),
    }));

    if (intervalos.length === 0) {
        return <SinDatos alto={alto} />;
    }

    return (
        <div>
            {series.length > 1 && (
                <ul className="mb-3 flex flex-wrap gap-4 text-xs text-[var(--bi-muted)]">
                    {series.map((serie) => (
                        <li
                            key={serie.label}
                            className="flex items-center gap-1.5"
                        >
                            <span
                                className="size-2.5 rounded-full"
                                style={{ backgroundColor: serie.color }}
                            />
                            {serie.label}
                        </li>
                    ))}
                </ul>
            )}
            <div
                style={{ height: esMovil ? Math.min(alto, 200) : alto }}
                aria-hidden="true"
            >
                <ResponsiveContainer width="100%" height="100%">
                    <AreaChart
                        data={datos}
                        margin={{ top: 8, right: 8, left: -12, bottom: 0 }}
                    >
                        <defs>
                            {series.map((serie, index) => (
                                <linearGradient
                                    key={serie.label}
                                    id={`${id}-${index}`}
                                    x1="0"
                                    y1="0"
                                    x2="0"
                                    y2="1"
                                >
                                    <stop
                                        offset="0%"
                                        stopColor={serie.color}
                                        stopOpacity={0.25}
                                    />
                                    <stop
                                        offset="100%"
                                        stopColor={serie.color}
                                        stopOpacity={0}
                                    />
                                </linearGradient>
                            ))}
                        </defs>
                        <CartesianGrid
                            vertical={false}
                            stroke={ejes.grilla}
                            strokeDasharray="5 5"
                        />
                        <XAxis
                            dataKey="label"
                            tickLine={false}
                            axisLine={false}
                            tick={{ fill: ejes.texto, fontSize: 12 }}
                            minTickGap={16}
                        />
                        <YAxis
                            allowDecimals={false}
                            tickLine={false}
                            axisLine={false}
                            tick={{ fill: ejes.texto, fontSize: 12 }}
                            width={44}
                        />
                        <Tooltip
                            content={(contenido) => <Burbuja {...contenido} />}
                            cursor={{ stroke: ejes.grilla, strokeWidth: 1 }}
                        />
                        {series.map((serie, index) => (
                            <Area
                                key={serie.label}
                                type="monotone"
                                dataKey={serie.label}
                                name={serie.label}
                                stroke={serie.color}
                                strokeWidth={2.5}
                                fill={`url(#${id}-${index})`}
                                dot={false}
                                activeDot={{
                                    r: 5,
                                    stroke: '#ffffff',
                                    strokeWidth: 2,
                                }}
                            />
                        ))}
                    </AreaChart>
                </ResponsiveContainer>
            </div>
            <TablaAccesible
                titulo={titulo}
                columnas={['Período', ...series.map((serie) => serie.label)]}
                filas={datos.map((fila) => [
                    fila.label,
                    ...series.map((serie) =>
                        Number(fila[serie.label as keyof typeof fila] ?? 0),
                    ),
                ])}
            />
        </div>
    );
}

export type ItemGrafico = {
    id?: number | string | null;
    nombre: string;
    total: number;
};

/**
 * Ranking en barras horizontales. Con `onSelect`, hacer clic en una barra
 * aplica el filtro cruzado; el ítem activo se resalta y los demás se atenúan.
 */
/**
 * Barras para el celular: el nombre completo arriba y la barra a todo el ancho debajo,
 * en lugar de la columna fija de nombres del gráfico de escritorio.
 */
function BarrasMovil({
    filas,
}: {
    filas: Array<{
        clave: string;
        nombre: string;
        total: number;
        segmentos: Array<{ valor: number; color: string }>;
        atenuada: boolean;
        onSelect?: () => void;
    }>;
}) {
    const maximo = Math.max(1, ...filas.map((fila) => fila.total));

    return (
        <ul className="grid gap-1">
            {filas.map((fila) => {
                const contenido = (
                    <>
                        <span className="flex items-baseline justify-between gap-3 text-xs">
                            <span className="min-w-0 text-[var(--bi-ink)]">
                                {fila.nombre}
                            </span>
                            <strong className="shrink-0 font-semibold text-[var(--bi-ink)] tabular-nums">
                                {numero(fila.total)}
                            </strong>
                        </span>
                        <span
                            className="mt-1.5 flex h-2.5 overflow-hidden rounded-full bg-[var(--bi-line)]"
                            aria-hidden="true"
                        >
                            {fila.segmentos.map((segmento, indice) => (
                                <span
                                    key={indice}
                                    className="h-full"
                                    style={{
                                        width: `${(segmento.valor / maximo) * 100}%`,
                                        backgroundColor: segmento.color,
                                    }}
                                />
                            ))}
                        </span>
                    </>
                );
                const clase = `block w-full rounded-md py-2 text-left transition-opacity ${fila.atenuada ? 'opacity-40' : ''}`;

                return (
                    <li key={fila.clave}>
                        {fila.onSelect ? (
                            <button
                                type="button"
                                onClick={fila.onSelect}
                                aria-label={`Filtrar por ${fila.nombre} (${numero(fila.total)})`}
                                className={`${clase} min-h-11 focus-visible:ring-2 focus-visible:ring-[var(--bi-blue)]/40 focus-visible:outline-none`}
                            >
                                {contenido}
                            </button>
                        ) : (
                            <div className={clase}>{contenido}</div>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}

export function GraficoBarras<T extends ItemGrafico>({
    items,
    titulo,
    color = BI_COLORES.azul,
    colorPor,
    formatear = (nombre) => nombre,
    limite = 8,
    onSelect,
    esActivo,
}: {
    items: T[];
    titulo: string;
    color?: string;
    colorPor?: (item: T, index: number) => string;
    formatear?: (nombre: string) => string;
    limite?: number;
    onSelect?: (item: T) => void;
    esActivo?: (item: T) => boolean;
}) {
    const ejes = useColoresEjes();
    const [verTodos, setVerTodos] = useState(false);
    const ordenados = items
        .filter((item) => item.total > 0)
        .sort((a, b) => b.total - a.total);
    const visibles = verTodos ? ordenados : ordenados.slice(0, limite);
    const hayActivo = esActivo ? visibles.some(esActivo) : false;
    const esMovil = useIsMobile();

    if (ordenados.length === 0) {
        return <SinDatos alto={160} />;
    }

    return (
        <div>
            {esMovil ? (
                <BarrasMovil
                    filas={visibles.map((item, index) => ({
                        clave: `${item.id ?? item.nombre}`,
                        nombre: formatear(item.nombre),
                        total: item.total,
                        segmentos: [
                            {
                                valor: item.total,
                                color: colorPor ? colorPor(item, index) : color,
                            },
                        ],
                        atenuada: hayActivo && !esActivo?.(item),
                        onSelect: onSelect ? () => onSelect(item) : undefined,
                    }))}
                />
            ) : (
                <div
                    style={{ height: visibles.length * 38 + 8 }}
                    aria-hidden="true"
                >
                    <ResponsiveContainer width="100%" height="100%">
                        <BarChart
                            data={visibles.map((item) => ({
                                ...item,
                                etiqueta: formatear(item.nombre),
                            }))}
                            layout="vertical"
                            margin={{ top: 0, right: 40, left: 0, bottom: 0 }}
                            barCategoryGap={8}
                        >
                            <XAxis type="number" hide allowDecimals={false} />
                            <YAxis
                                type="category"
                                dataKey="etiqueta"
                                width={150}
                                tickLine={false}
                                axisLine={false}
                                tick={{ fill: ejes.texto, fontSize: 12 }}
                                tickFormatter={(valor: string) =>
                                    valor.length > 22
                                        ? `${valor.slice(0, 21)}…`
                                        : valor
                                }
                            />
                            <Tooltip
                                content={(contenido) => (
                                    <Burbuja {...contenido} />
                                )}
                                cursor={{ fill: ejes.pista, opacity: 0.6 }}
                            />
                            <Bar
                                dataKey="total"
                                name="Total"
                                radius={[0, 6, 6, 0]}
                                barSize={18}
                                background={{ fill: ejes.pista, radius: 6 }}
                                cursor={onSelect ? 'pointer' : undefined}
                                onClick={
                                    onSelect
                                        ? (_, index) =>
                                              onSelect(visibles[index])
                                        : undefined
                                }
                            >
                                {visibles.map((item, index) => (
                                    <Cell
                                        key={`${item.id ?? item.nombre}`}
                                        fill={
                                            colorPor
                                                ? colorPor(item, index)
                                                : color
                                        }
                                        fillOpacity={
                                            hayActivo && !esActivo?.(item)
                                                ? 0.3
                                                : 1
                                        }
                                    />
                                ))}
                                <LabelList
                                    dataKey="total"
                                    position="right"
                                    fill={ejes.texto}
                                    fontSize={12}
                                    fontWeight={600}
                                    formatter={(valor: unknown) =>
                                        numero(Number(valor ?? 0))
                                    }
                                />
                            </Bar>
                        </BarChart>
                    </ResponsiveContainer>
                </div>
            )}

            {onSelect && !esMovil && (
                <ul className="sr-only">
                    {visibles.map((item) => (
                        <li key={`${item.id ?? item.nombre}`}>
                            <button
                                type="button"
                                onClick={() => onSelect(item)}
                            >
                                Filtrar por {formatear(item.nombre)} (
                                {numero(item.total)})
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <TablaAccesible
                titulo={titulo}
                columnas={['Nombre', 'Total']}
                filas={ordenados.map((item) => [
                    formatear(item.nombre),
                    item.total,
                ])}
            />

            {ordenados.length > limite && (
                <button
                    type="button"
                    onClick={() => setVerTodos((valor) => !valor)}
                    className="mt-1 inline-flex min-h-10 items-center text-xs font-semibold text-[var(--bi-blue)] hover:underline sm:mt-3 sm:min-h-0"
                >
                    {verTodos ? 'Ver menos' : `Ver los ${ordenados.length}`}
                </button>
            )}
        </div>
    );
}

/** Distribución en dona con el total al centro y leyenda clickeable. */
export function GraficoDona<T extends ItemGrafico>({
    items,
    titulo,
    centro,
    colorPor = (item, index) => colorDeEstado(item.nombre, index),
    formatear = etiquetaEstado,
    onSelect,
    esActivo,
}: {
    items: T[];
    titulo: string;
    centro: string;
    colorPor?: (item: T, index: number) => string;
    formatear?: (nombre: string) => string;
    onSelect?: (item: T) => void;
    esActivo?: (item: T) => boolean;
}) {
    const total = items.reduce((suma, item) => suma + item.total, 0);
    const hayActivo = esActivo ? items.some(esActivo) : false;

    if (total === 0) {
        return <SinDatos alto={220} />;
    }

    return (
        <div className="flex flex-col items-center gap-4 sm:flex-row sm:gap-5 lg:flex-col 2xl:flex-row">
            <div
                className="relative size-40 shrink-0 sm:size-48"
                aria-hidden="true"
            >
                <ResponsiveContainer width="100%" height="100%">
                    <PieChart>
                        <Pie
                            data={items.map((item) => ({
                                ...item,
                                etiqueta: formatear(item.nombre),
                            }))}
                            dataKey="total"
                            nameKey="etiqueta"
                            innerRadius="68%"
                            outerRadius="100%"
                            paddingAngle={2}
                            stroke="none"
                            cursor={onSelect ? 'pointer' : undefined}
                            onClick={
                                onSelect
                                    ? (_, index) => onSelect(items[index])
                                    : undefined
                            }
                        >
                            {items.map((item, index) => (
                                <Cell
                                    key={`${item.id ?? item.nombre}`}
                                    fill={colorPor(item, index)}
                                    fillOpacity={
                                        hayActivo && !esActivo?.(item) ? 0.3 : 1
                                    }
                                />
                            ))}
                        </Pie>
                        <Tooltip
                            content={(contenido) => <Burbuja {...contenido} />}
                        />
                    </PieChart>
                </ResponsiveContainer>
                <div className="pointer-events-none absolute inset-0 grid place-items-center text-center">
                    <div>
                        <p className="text-2xl font-bold tracking-tight tabular-nums">
                            {numero(total)}
                        </p>
                        <p className="text-xs text-[var(--bi-muted)]">
                            {centro}
                        </p>
                    </div>
                </div>
            </div>

            <ul className="w-full min-w-0 space-y-1">
                {items.map((item, index) => {
                    const porcentaje = Math.round((item.total / total) * 100);
                    const contenido = (
                        <>
                            <span
                                className="size-2.5 shrink-0 rounded-full"
                                style={{
                                    backgroundColor: colorPor(item, index),
                                }}
                            />
                            <span className="min-w-0 flex-1 truncate text-left">
                                {formatear(item.nombre)}
                            </span>
                            <span className="text-xs text-[var(--bi-muted)] tabular-nums">
                                {porcentaje}%
                            </span>
                            <strong className="w-12 text-right font-semibold tabular-nums">
                                {numero(item.total)}
                            </strong>
                        </>
                    );
                    const clase = `flex min-h-10 w-full items-center gap-2 rounded-lg px-2 py-1.5 text-sm sm:min-h-0 ${esActivo?.(item) ? 'bg-[var(--bi-blue-soft)]' : ''} ${hayActivo && !esActivo?.(item) ? 'opacity-50' : ''}`;

                    return (
                        <li key={`${item.id ?? item.nombre}`}>
                            {onSelect ? (
                                <button
                                    type="button"
                                    onClick={() => onSelect(item)}
                                    aria-pressed={esActivo?.(item) ?? false}
                                    className={`${clase} transition hover:bg-[var(--bi-icon-bg)]`}
                                >
                                    {contenido}
                                </button>
                            ) : (
                                <div className={clase}>{contenido}</div>
                            )}
                        </li>
                    );
                })}
            </ul>
            <TablaAccesible
                titulo={titulo}
                columnas={['Nombre', 'Total']}
                filas={items.map((item) => [
                    formatear(item.nombre),
                    item.total,
                ])}
            />
        </div>
    );
}

/** Mini tendencia para las tarjetas KPI. */
export function Sparkline({
    valores,
    color = BI_COLORES.azul,
}: {
    valores: number[];
    color?: string;
}) {
    const id = useId().replace(/:/g, '');

    if (valores.length < 2) {
        return null;
    }

    return (
        <div className="h-10" aria-hidden="true">
            <ResponsiveContainer width="100%" height="100%">
                <AreaChart
                    data={valores.map((valor, index) => ({ index, valor }))}
                    margin={{ top: 4, right: 0, left: 0, bottom: 0 }}
                >
                    <defs>
                        <linearGradient id={id} x1="0" y1="0" x2="0" y2="1">
                            <stop
                                offset="0%"
                                stopColor={color}
                                stopOpacity={0.25}
                            />
                            <stop
                                offset="100%"
                                stopColor={color}
                                stopOpacity={0}
                            />
                        </linearGradient>
                    </defs>
                    <Area
                        type="monotone"
                        dataKey="valor"
                        stroke={color}
                        strokeWidth={2}
                        fill={`url(#${id})`}
                        dot={false}
                        isAnimationActive={false}
                    />
                </AreaChart>
            </ResponsiveContainer>
        </div>
    );
}

/** Lista con barra de progreso fina, como "Barrios más activos" de Comunidad. */
export function ListaRanking<T extends ItemGrafico>({
    items,
    color = BI_COLORES.azul,
    limite = 8,
    onSelect,
    esActivo,
}: {
    items: T[];
    color?: string;
    limite?: number;
    onSelect?: (item: T) => void;
    esActivo?: (item: T) => boolean;
}) {
    const visibles = items
        .filter((item) => item.total > 0)
        .sort((a, b) => b.total - a.total)
        .slice(0, limite);
    const maximo = Math.max(...visibles.map((item) => item.total), 1);
    const hayActivo = esActivo ? visibles.some(esActivo) : false;

    if (visibles.length === 0) {
        return <SinDatos alto={160} />;
    }

    return (
        <ul className="space-y-3">
            {visibles.map((item) => {
                const activo = esActivo?.(item) ?? false;
                const contenido = (
                    <>
                        <span className="mb-1.5 flex items-center justify-between gap-3 text-sm">
                            <span
                                className={`min-w-0 truncate ${activo ? 'font-semibold' : 'text-[var(--bi-muted)]'}`}
                            >
                                {item.nombre}
                            </span>
                            <span className="shrink-0 rounded-full bg-[var(--bi-blue-soft)] px-2 py-0.5 text-xs font-bold text-[var(--bi-blue)] tabular-nums">
                                {numero(item.total)}
                            </span>
                        </span>
                        <span className="block h-1.5 overflow-hidden rounded-full bg-[var(--bi-icon-bg)]">
                            <span
                                className="block h-full rounded-full"
                                style={{
                                    width: `${(item.total / maximo) * 100}%`,
                                    backgroundColor: color,
                                    opacity: hayActivo && !activo ? 0.35 : 1,
                                }}
                            />
                        </span>
                    </>
                );

                return (
                    <li key={`${item.id ?? item.nombre}`}>
                        {onSelect ? (
                            <button
                                type="button"
                                onClick={() => onSelect(item)}
                                aria-pressed={activo}
                                className="block w-full rounded-lg py-1 text-left sm:py-0"
                            >
                                {contenido}
                            </button>
                        ) : (
                            contenido
                        )}
                    </li>
                );
            })}
        </ul>
    );
}

export type ItemDesglose = {
    id?: number | string | null;
    nombre: string;
    abiertos: number;
    cerrados: number;
};

/**
 * Barras horizontales apiladas: legajos (o intervenciones) en legajos abiertos y cerrados.
 * Con `onSelect`, hacer clic en una barra aplica el filtro cruzado.
 */
export function GraficoBarrasApiladas<T extends ItemDesglose>({
    items,
    titulo,
    limite = 8,
    onSelect,
    esActivo,
}: {
    items: T[];
    titulo: string;
    limite?: number;
    onSelect?: (item: T) => void;
    esActivo?: (item: T) => boolean;
}) {
    const ejes = useColoresEjes();
    const [verTodos, setVerTodos] = useState(false);
    const ordenados = items
        .filter((item) => item.abiertos + item.cerrados > 0)
        .sort((a, b) => b.abiertos + b.cerrados - (a.abiertos + a.cerrados));
    const visibles = verTodos ? ordenados : ordenados.slice(0, limite);
    const hayActivo = esActivo ? visibles.some(esActivo) : false;
    const esMovil = useIsMobile();

    if (ordenados.length === 0) {
        return <SinDatos alto={160} />;
    }

    const opacidad = (item: T) => (hayActivo && !esActivo?.(item) ? 0.3 : 1);
    const alClic = onSelect
        ? (_: unknown, index: number) => onSelect(visibles[index])
        : undefined;

    return (
        <div>
            <ul className="mb-3 flex flex-wrap gap-4 text-xs text-[var(--bi-muted)]">
                <li className="flex items-center gap-1.5">
                    <span
                        className="size-2.5 rounded-full"
                        style={{ backgroundColor: BI_COLORES.azul }}
                    />
                    En legajos abiertos
                </li>
                <li className="flex items-center gap-1.5">
                    <span
                        className="size-2.5 rounded-full"
                        style={{ backgroundColor: BI_COLORES.gris }}
                    />
                    En legajos cerrados
                </li>
            </ul>
            {esMovil ? (
                <BarrasMovil
                    filas={visibles.map((item) => ({
                        clave: `${item.id ?? item.nombre}`,
                        nombre: item.nombre,
                        total: item.abiertos + item.cerrados,
                        segmentos: [
                            { valor: item.abiertos, color: BI_COLORES.azul },
                            { valor: item.cerrados, color: BI_COLORES.gris },
                        ],
                        atenuada: hayActivo && !esActivo?.(item),
                        onSelect: onSelect ? () => onSelect(item) : undefined,
                    }))}
                />
            ) : (
                <div
                    style={{ height: visibles.length * 38 + 8 }}
                    aria-hidden="true"
                >
                    <ResponsiveContainer width="100%" height="100%">
                        <BarChart
                            data={visibles.map((item) => ({
                                ...item,
                                total: item.abiertos + item.cerrados,
                            }))}
                            layout="vertical"
                            margin={{ top: 0, right: 40, left: 0, bottom: 0 }}
                            barCategoryGap={8}
                        >
                            <XAxis type="number" hide allowDecimals={false} />
                            <YAxis
                                type="category"
                                dataKey="nombre"
                                width={150}
                                tickLine={false}
                                axisLine={false}
                                tick={{ fill: ejes.texto, fontSize: 12 }}
                                tickFormatter={(valor: string) =>
                                    valor.length > 22
                                        ? `${valor.slice(0, 21)}…`
                                        : valor
                                }
                            />
                            <Tooltip
                                content={(contenido) => (
                                    <Burbuja {...contenido} />
                                )}
                                cursor={{ fill: ejes.pista, opacity: 0.6 }}
                            />
                            <Bar
                                dataKey="abiertos"
                                name="Abiertos"
                                stackId="estado"
                                fill={BI_COLORES.azul}
                                barSize={18}
                                cursor={onSelect ? 'pointer' : undefined}
                                onClick={alClic}
                            >
                                {visibles.map((item) => (
                                    <Cell
                                        key={`a-${item.id ?? item.nombre}`}
                                        fillOpacity={opacidad(item)}
                                    />
                                ))}
                            </Bar>
                            <Bar
                                dataKey="cerrados"
                                name="Cerrados"
                                stackId="estado"
                                fill={BI_COLORES.gris}
                                radius={[0, 6, 6, 0]}
                                barSize={18}
                                cursor={onSelect ? 'pointer' : undefined}
                                onClick={alClic}
                            >
                                {visibles.map((item) => (
                                    <Cell
                                        key={`c-${item.id ?? item.nombre}`}
                                        fillOpacity={opacidad(item)}
                                    />
                                ))}
                                <LabelList
                                    dataKey="total"
                                    position="right"
                                    fill={ejes.texto}
                                    fontSize={12}
                                    fontWeight={600}
                                    formatter={(valor: unknown) =>
                                        numero(Number(valor ?? 0))
                                    }
                                />
                            </Bar>
                        </BarChart>
                    </ResponsiveContainer>
                </div>
            )}
            {onSelect && !esMovil && (
                <ul className="sr-only">
                    {visibles.map((item) => (
                        <li key={`${item.id ?? item.nombre}`}>
                            <button
                                type="button"
                                onClick={() => onSelect(item)}
                            >
                                Filtrar por {item.nombre}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <TablaAccesible
                titulo={titulo}
                columnas={['Nombre', 'Abiertos', 'Cerrados', 'Total']}
                filas={ordenados.map((item) => [
                    item.nombre,
                    item.abiertos,
                    item.cerrados,
                    item.abiertos + item.cerrados,
                ])}
            />
            {ordenados.length > limite && (
                <button
                    type="button"
                    onClick={() => setVerTodos((valor) => !valor)}
                    className="mt-1 inline-flex min-h-10 items-center text-xs font-semibold text-[var(--bi-blue)] hover:underline sm:mt-3 sm:min-h-0"
                >
                    {verTodos ? 'Ver menos' : `Ver los ${ordenados.length}`}
                </button>
            )}
        </div>
    );
}

export type FilaTabla = {
    id: number | string;
    nombre: string;
    abiertos: number;
    cerrados: number;
    total: number;
    intervencionesAbiertos: number;
    intervencionesCerrados: number;
    intervenciones: number;
};

/**
 * Matriz estilo Power BI: legajos e intervenciones de cada fila, en legajos abiertos y
 * cerrados, con una fila final con el total de todo junto.
 */
export function TablaDesglose({
    filas,
    total,
    titulo,
    columnaNombre,
    onSelect,
    activo,
}: {
    filas: FilaTabla[];
    total: Omit<FilaTabla, 'id' | 'nombre'>;
    titulo: string;
    columnaNombre: string;
    onSelect?: (fila: FilaTabla) => void;
    activo?: number | string | null;
}) {
    const conDatos = filas
        .filter((fila) => fila.total + fila.intervenciones > 0)
        .sort(
            (a, b) => b.total - a.total || b.intervenciones - a.intervenciones,
        );
    const celda = 'px-3 py-2.5 text-right tabular-nums';
    const esMovil = useIsMobile();

    if (conDatos.length === 0) {
        return <SinDatos alto={120} />;
    }

    if (esMovil) {
        const detalle = (fila: Omit<FilaTabla, 'id' | 'nombre'>) => (
            <span className="mt-1 grid grid-cols-2 gap-2 text-xs text-[var(--bi-muted)]">
                <span>
                    Legajos{' '}
                    <strong className="text-[var(--bi-ink)] tabular-nums">
                        {numero(fila.total)}
                    </strong>
                    <span className="block tabular-nums">
                        {numero(fila.abiertos)} ab. · {numero(fila.cerrados)}{' '}
                        cer.
                    </span>
                </span>
                <span>
                    Intervenciones{' '}
                    <strong className="text-[var(--bi-ink)] tabular-nums">
                        {numero(fila.intervenciones)}
                    </strong>
                    <span className="block tabular-nums">
                        {numero(fila.intervencionesAbiertos)} ab. ·{' '}
                        {numero(fila.intervencionesCerrados)} cer.
                    </span>
                </span>
            </span>
        );

        return (
            <div>
                <p className="sr-only">{titulo}</p>
                <ul className="divide-y divide-[var(--bi-line)]">
                    {conDatos.map((fila) => {
                        const esActiva =
                            activo !== undefined &&
                            activo !== null &&
                            fila.id === activo;
                        const contenido = (
                            <>
                                <span className="block text-sm font-medium text-[var(--bi-ink)]">
                                    {fila.nombre}
                                </span>
                                {detalle(fila)}
                            </>
                        );

                        return (
                            <li
                                key={fila.id}
                                className={
                                    esActiva ? 'bg-[var(--bi-blue-soft)]' : ''
                                }
                            >
                                {onSelect ? (
                                    <button
                                        type="button"
                                        onClick={() => onSelect(fila)}
                                        aria-pressed={esActiva}
                                        className="block min-h-11 w-full px-1 py-2.5 text-left focus-visible:ring-2 focus-visible:ring-[var(--bi-blue)]/40 focus-visible:outline-none"
                                    >
                                        {contenido}
                                    </button>
                                ) : (
                                    <div className="px-1 py-2.5">
                                        {contenido}
                                    </div>
                                )}
                            </li>
                        );
                    })}
                    <li className="rounded-lg bg-[var(--bi-icon-bg)] px-2 py-2.5">
                        <span className="block text-sm font-bold text-[var(--bi-ink)]">
                            Total
                        </span>
                        {detalle(total)}
                    </li>
                </ul>
            </div>
        );
    }

    return (
        <div className="-mx-2 overflow-x-auto">
            <table className="w-full min-w-[640px] text-sm">
                <caption className="sr-only">{titulo}</caption>
                <thead>
                    <tr className="text-xs text-[var(--bi-muted)]">
                        <th
                            scope="col"
                            rowSpan={2}
                            className="px-3 py-2 text-left align-bottom font-semibold"
                        >
                            {columnaNombre}
                        </th>
                        <th
                            scope="colgroup"
                            colSpan={3}
                            className="border-b border-[var(--bi-line)] px-3 py-1.5 text-center font-semibold"
                        >
                            Legajos
                        </th>
                        <th
                            scope="colgroup"
                            colSpan={3}
                            className="border-b border-[var(--bi-line)] px-3 py-1.5 text-center font-semibold"
                        >
                            Intervenciones
                        </th>
                    </tr>
                    <tr className="border-b border-[var(--bi-line)] text-xs text-[var(--bi-muted)]">
                        {[
                            'Abiertos',
                            'Cerrados',
                            'Total',
                            'Abiertos',
                            'Cerrados',
                            'Total',
                        ].map((columna, index) => (
                            <th
                                key={index}
                                scope="col"
                                className="px-3 py-2 text-right font-semibold"
                            >
                                {columna}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {conDatos.map((fila) => {
                        const esActiva =
                            activo !== undefined &&
                            activo !== null &&
                            fila.id === activo;

                        return (
                            <tr
                                key={fila.id}
                                className={`border-b border-[var(--bi-line)] ${esActiva ? 'bg-[var(--bi-blue-soft)]' : ''}`}
                            >
                                <th
                                    scope="row"
                                    className="px-3 py-2.5 text-left font-medium"
                                >
                                    {onSelect ? (
                                        <button
                                            type="button"
                                            onClick={() => onSelect(fila)}
                                            aria-pressed={esActiva}
                                            className="text-left hover:text-[var(--bi-blue)] hover:underline"
                                        >
                                            {fila.nombre}
                                        </button>
                                    ) : (
                                        fila.nombre
                                    )}
                                </th>
                                <td className={celda}>
                                    {numero(fila.abiertos)}
                                </td>
                                <td className={celda}>
                                    {numero(fila.cerrados)}
                                </td>
                                <td className={`${celda} font-semibold`}>
                                    {numero(fila.total)}
                                </td>
                                <td className={celda}>
                                    {numero(fila.intervencionesAbiertos)}
                                </td>
                                <td className={celda}>
                                    {numero(fila.intervencionesCerrados)}
                                </td>
                                <td className={`${celda} font-semibold`}>
                                    {numero(fila.intervenciones)}
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
                <tfoot>
                    <tr className="bg-[var(--bi-icon-bg)] font-bold">
                        <th scope="row" className="px-3 py-2.5 text-left">
                            Total
                        </th>
                        <td className={celda}>{numero(total.abiertos)}</td>
                        <td className={celda}>{numero(total.cerrados)}</td>
                        <td className={celda}>{numero(total.total)}</td>
                        <td className={celda}>
                            {numero(total.intervencionesAbiertos)}
                        </td>
                        <td className={celda}>
                            {numero(total.intervencionesCerrados)}
                        </td>
                        <td className={celda}>
                            {numero(total.intervenciones)}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    );
}
