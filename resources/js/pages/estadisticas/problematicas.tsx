import { Head, router } from '@inertiajs/react';
import { MousePointerClick, X } from 'lucide-react';
import { useState } from 'react';

import { CHART_COLORS, TrendChart } from '@/components/estadisticas-chart';
import EstadisticasFiltros, {
    CAMPOS_CASOS,
} from '@/components/estadisticas-filtros';
import type { FiltroCampo } from '@/components/estadisticas-filtros';
import { StatsPage, StatsPanel } from '@/components/estadisticas-panel';
import EstadisticasShell from '@/components/estadisticas-shell';
import type { EstadisticasData } from '@/components/estadisticas-types';
import estadisticas from '@/routes/estadisticas';

/** La problemática se elige desde la lista, no desde el panel de filtros. */
const CAMPOS: FiltroCampo[] = CAMPOS_CASOS.filter(
    (campo) => campo !== 'problematica',
);

/** Al cambiar de problemática sólo se recarga lo que muestra el detalle. */
const PROPS_DEL_DETALLE = [
    'problematicaSeleccionada',
    'legajosPorPeriodo',
    'intervalos',
    'filtros',
];

function urlPara(
    filtros: EstadisticasData['filtros'],
    problematica: number | null,
): string {
    const query: Record<string, string> = {};

    Object.entries(filtros).forEach(([key, value]) => {
        if (value !== null && value !== '' && value !== 'ninguno') {
            query[key] = String(value);
        }
    });

    delete query.problematica;

    if (problematica) {
        query.problematica = String(problematica);
    }

    return estadisticas.problematicas.url({ query });
}

export default function EstadisticasProblematicas(props: EstadisticasData) {
    const conCasos = props.problematicas.filter((item) => item.total > 0);
    const maximo = Math.max(...conCasos.map((item) => item.total), 1);
    const seleccionada = props.problematicaSeleccionada;

    // Selección optimista: se marca al instante mientras llegan los datos.
    const [pendiente, setPendiente] = useState<number | null | undefined>(
        undefined,
    );
    const cargando = pendiente !== undefined;
    const activaId = cargando ? pendiente : (seleccionada?.id ?? null);
    const activa = conCasos.find((item) => item.id === activaId) ?? null;

    const seleccionar = (id: number | null): void => {
        setPendiente(id);
        router.get(
            urlPara(props.filtros, id),
            {},
            {
                only: PROPS_DEL_DETALLE,
                preserveState: true,
                preserveScroll: true,
                onFinish: () => setPendiente(undefined),
            },
        );
    };

    return (
        <>
            <Head title="Estadísticas de problemáticas" />
            <EstadisticasShell
                active="problematicas"
                title="Problemáticas"
                periodo={props.rango.descripcion}
                modulosDisponibles={props.modulosDisponibles}
            >
                <StatsPage>
                    <EstadisticasFiltros
                        filtros={props.filtros}
                        rango={props.rango}
                        problematicas={props.problematicas}
                        catalogos={props.catalogos}
                        campos={CAMPOS}
                    />

                    <section className="grid gap-5 lg:grid-cols-[1fr_1.3fr] lg:items-start">
                        <StatsPanel
                            title="Ranking de problemáticas"
                            description={`${conCasos.length} con casos en el período`}
                        >
                            {conCasos.length === 0 ? (
                                <p className="py-10 text-center text-sm text-muted-foreground">
                                    No hay problemáticas con casos en el
                                    período.
                                </p>
                            ) : (
                                <ul className="-mx-2 max-h-[32rem] space-y-0.5 overflow-y-auto">
                                    {conCasos.map((problematica) => {
                                        const esActiva =
                                            activaId === problematica.id;

                                        return (
                                            <li key={problematica.id}>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        seleccionar(
                                                            esActiva
                                                                ? null
                                                                : problematica.id,
                                                        )
                                                    }
                                                    aria-pressed={esActiva}
                                                    className={`block w-full rounded-lg px-2 py-2 text-left transition-colors duration-300 ease-out ${esActiva ? 'bg-secondary' : 'hover:bg-muted/60'}`}
                                                >
                                                    <span className="flex items-baseline justify-between gap-3 text-sm">
                                                        <span
                                                            className={`min-w-0 truncate transition-colors duration-300 ${esActiva ? 'font-semibold text-foreground' : 'text-foreground/85'}`}
                                                        >
                                                            {
                                                                problematica.nombre
                                                            }
                                                        </span>
                                                        <strong className="shrink-0 font-semibold text-foreground tabular-nums">
                                                            {problematica.total.toLocaleString(
                                                                'es-AR',
                                                            )}
                                                        </strong>
                                                    </span>
                                                    <span className="mt-1 block h-1.5 overflow-hidden rounded-full bg-muted">
                                                        <span
                                                            className="block h-full rounded-full transition-[width,opacity] duration-500 ease-out"
                                                            style={{
                                                                width: `${(problematica.total / maximo) * 100}%`,
                                                                backgroundColor:
                                                                    CHART_COLORS.atencion,
                                                                opacity:
                                                                    activaId ===
                                                                        null ||
                                                                    esActiva
                                                                        ? 1
                                                                        : 0.45,
                                                            }}
                                                        />
                                                    </span>
                                                </button>
                                            </li>
                                        );
                                    })}
                                </ul>
                            )}
                        </StatsPanel>

                        <StatsPanel
                            title={
                                activa?.nombre ?? 'Evolución por problemática'
                            }
                            description={
                                activa
                                    ? `${activa.total.toLocaleString('es-AR')} legajos abiertos en el período`
                                    : 'Seleccioná una problemática del ranking'
                            }
                            action={
                                activa && (
                                    <button
                                        type="button"
                                        onClick={() => seleccionar(null)}
                                        className="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                    >
                                        <X size={13} aria-hidden="true" />
                                        Quitar selección
                                    </button>
                                )
                            }
                        >
                            <div
                                className={`min-h-64 transition-opacity duration-300 ease-out ${cargando ? 'opacity-50' : 'opacity-100'}`}
                                aria-busy={cargando}
                            >
                                {/* Mientras carga se atenúa el contenido anterior; al llegar, el nuevo entra con un fundido. */}
                                {seleccionada ? (
                                    <div
                                        key={seleccionada.id}
                                        className="stats-fade-in"
                                    >
                                        <TrendChart
                                            intervals={props.intervalos}
                                            values={props.legajosPorPeriodo}
                                            label={`Aperturas con ${seleccionada.nombre}`}
                                            series={[
                                                {
                                                    label: 'Aperturas',
                                                    values: props.legajosPorPeriodo,
                                                    color: CHART_COLORS.atencion,
                                                },
                                            ]}
                                        />
                                    </div>
                                ) : (
                                    <div
                                        key="vacio"
                                        className="stats-fade-in grid min-h-64 place-items-center text-center"
                                    >
                                        <div>
                                            <MousePointerClick
                                                className="mx-auto text-muted-foreground"
                                                size={22}
                                                aria-hidden="true"
                                            />
                                            <p className="mt-3 text-sm font-medium text-foreground">
                                                Elegí una problemática
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                Vas a ver su evolución en el
                                                período.
                                            </p>
                                        </div>
                                    </div>
                                )}
                            </div>
                        </StatsPanel>
                    </section>
                </StatsPage>
            </EstadisticasShell>
        </>
    );
}
