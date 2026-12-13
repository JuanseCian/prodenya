import { Head, router } from '@inertiajs/react';
import {
    FolderCheck,
    FolderOpen,
    Folders,
    HeartPulse,
    MousePointerClick,
    X,
} from 'lucide-react';
import { useState } from 'react';

import {
    CAMPOS_CASOS,
    useFiltroCruzado,
} from '@/components/estadisticas-filtros';
import type { FiltroCampo } from '@/components/estadisticas-filtros';
import {
    BI_COLORES,
    GraficoBarrasApiladas,
    GraficoTendencia,
    TablaDesglose,
} from '@/components/estadisticas-graficos';
import { EstadisticaKpi } from '@/components/estadisticas-kpi';
import { StatsPage, StatsPanel } from '@/components/estadisticas-panel';
import EstadisticasShell from '@/components/estadisticas-shell';
import type { EstadisticasData } from '@/components/estadisticas-types';
import estadisticas from '@/routes/estadisticas';

/** La problemática se elige desde el ranking, no desde el panel de filtros. */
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
    delete query.sub_problematica;

    if (problematica) {
        query.problematica = String(problematica);
    }

    return estadisticas.problematicas.url({ query });
}

const numero = (valor: number): string => valor.toLocaleString('es-AR');

export default function EstadisticasProblematicas(props: EstadisticasData) {
    const totales = props.totalesProblematicas;
    const seleccionada = props.problematicaSeleccionada;
    const { alternar, esActivo } = useFiltroCruzado(props.filtros);

    // Selección optimista: se marca al instante mientras llegan los datos.
    const [pendiente, setPendiente] = useState<number | null | undefined>(
        undefined,
    );
    const cargando = pendiente !== undefined;
    const activaId = cargando ? pendiente : (seleccionada?.id ?? null);
    const activa =
        props.problematicas.find((item) => item.id === activaId) ?? null;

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

    const subProblematicas = activa
        ? props.subProblematicas.filter(
              (item) => item.problematica_id === activa.id,
          )
        : props.subProblematicas.map((item) => ({
              ...item,
              nombre: `${item.nombre} (${item.problematica ?? ''})`,
          }));
    const totalSubs = subProblematicas.reduce(
        (suma, item) => ({
            abiertos: suma.abiertos + item.abiertos,
            cerrados: suma.cerrados + item.cerrados,
            total: suma.total + item.total,
            intervencionesAbiertos:
                suma.intervencionesAbiertos + item.intervencionesAbiertos,
            intervencionesCerrados:
                suma.intervencionesCerrados + item.intervencionesCerrados,
            intervenciones: suma.intervenciones + item.intervenciones,
        }),
        {
            abiertos: 0,
            cerrados: 0,
            total: 0,
            intervencionesAbiertos: 0,
            intervencionesCerrados: 0,
            intervenciones: 0,
        },
    );

    return (
        <>
            <Head title="Estadísticas de problemáticas" />
            <EstadisticasShell
                active="problematicas"
                title="Problemáticas"
                periodo={props.rango.descripcion}
                modulosDisponibles={props.modulosDisponibles}
                filtros={{ datos: props, campos: CAMPOS }}
            >
                <StatsPage>
                    <section
                        aria-label="Totales"
                        className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"
                    >
                        <EstadisticaKpi
                            label="Legajos activos"
                            value={totales.legajos}
                            detail="En algún momento del período"
                            icon={Folders}
                        />
                        <EstadisticaKpi
                            label="Abiertos"
                            value={totales.abiertos}
                            detail="Siguen en seguimiento"
                            icon={FolderOpen}
                        />
                        <EstadisticaKpi
                            label="Cerrados"
                            value={totales.cerrados}
                            detail="Incluye archivados"
                            icon={FolderCheck}
                            tone="neutral"
                        />
                        <EstadisticaKpi
                            label="Intervenciones"
                            value={totales.intervenciones}
                            detail={`${numero(totales.intervencionesAbiertos)} en abiertos · ${numero(totales.intervencionesCerrados)} en cerrados`}
                            icon={HeartPulse}
                            tone="orange"
                        />
                    </section>

                    <section className="grid gap-6 lg:grid-cols-[1fr_1.3fr] lg:items-start">
                        <StatsPanel
                            title="Legajos por problemática"
                            description="Activos en el período · clic para ver el detalle de una problemática"
                        >
                            <GraficoBarrasApiladas
                                titulo="Legajos por problemática, abiertos y cerrados"
                                items={props.problematicas}
                                limite={14}
                                onSelect={(item) =>
                                    seleccionar(
                                        activaId === item.id ? null : item.id,
                                    )
                                }
                                esActivo={(item) => activaId === item.id}
                            />
                        </StatsPanel>

                        <StatsPanel
                            title={
                                activa?.nombre ?? 'Evolución por problemática'
                            }
                            description={
                                activa
                                    ? `${numero(activa.total)} legajos activos (${numero(activa.abiertos)} abiertos, ${numero(activa.cerrados)} cerrados) · ${numero(activa.intervenciones)} intervenciones`
                                    : 'Elegí una problemática del ranking'
                            }
                            action={
                                activa && (
                                    <button
                                        type="button"
                                        onClick={() => seleccionar(null)}
                                        className="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-semibold text-[var(--bi-muted)] transition hover:bg-[var(--bi-icon-bg)]"
                                    >
                                        <X size={13} aria-hidden="true" />
                                        Quitar selección
                                    </button>
                                )
                            }
                        >
                            <div
                                className={`min-h-72 transition-opacity duration-300 ${cargando ? 'opacity-50' : 'opacity-100'}`}
                                aria-busy={cargando}
                            >
                                {seleccionada ? (
                                    <GraficoTendencia
                                        titulo={`Aperturas con ${seleccionada.nombre}`}
                                        intervalos={props.intervalos}
                                        series={[
                                            {
                                                label: 'Aperturas',
                                                values: props.legajosPorPeriodo,
                                                color: BI_COLORES.ambar,
                                            },
                                        ]}
                                    />
                                ) : (
                                    <div className="grid min-h-72 place-items-center text-center">
                                        <div>
                                            <span className="mx-auto grid size-12 place-items-center rounded-full bg-[var(--bi-blue-soft)] text-[var(--bi-blue)]">
                                                <MousePointerClick
                                                    size={22}
                                                    aria-hidden="true"
                                                />
                                            </span>
                                            <p className="mt-3 text-sm font-semibold">
                                                Elegí una problemática
                                            </p>
                                            <p className="mt-1 text-xs text-[var(--bi-muted)]">
                                                Vas a ver su evolución, sus
                                                subproblemáticas y sus
                                                intervenciones.
                                            </p>
                                        </div>
                                    </div>
                                )}
                            </div>
                        </StatsPanel>
                    </section>

                    <section className="grid gap-6 lg:grid-cols-2">
                        <StatsPanel
                            title="Intervenciones por problemática"
                            description="Intervenciones del período, según el legajo esté abierto o cerrado"
                        >
                            <GraficoBarrasApiladas
                                titulo="Intervenciones por problemática, en legajos abiertos y cerrados"
                                items={props.problematicas.map((item) => ({
                                    ...item,
                                    abiertos: item.intervencionesAbiertos,
                                    cerrados: item.intervencionesCerrados,
                                }))}
                                limite={14}
                                onSelect={(item) =>
                                    seleccionar(
                                        activaId === item.id ? null : item.id,
                                    )
                                }
                                esActivo={(item) => activaId === item.id}
                            />
                        </StatsPanel>
                        <StatsPanel
                            title={
                                activa
                                    ? `Subproblemáticas de ${activa.nombre}`
                                    : 'Subproblemáticas más frecuentes'
                            }
                            description="Legajos activos · clic en una barra para filtrar el panel"
                        >
                            <GraficoBarrasApiladas
                                titulo="Legajos por subproblemática, abiertos y cerrados"
                                items={subProblematicas}
                                limite={10}
                                onSelect={(item) =>
                                    alternar('sub_problematica', item.id)
                                }
                                esActivo={(item) =>
                                    esActivo('sub_problematica', item.id)
                                }
                            />
                        </StatsPanel>
                    </section>

                    <StatsPanel
                        title="Resumen por problemática"
                        description="Legajos activos en el período e intervenciones del período, abiertos, cerrados y total"
                    >
                        <TablaDesglose
                            titulo="Resumen por problemática"
                            columnaNombre="Problemática"
                            filas={props.problematicas}
                            total={{
                                abiertos: totales.abiertos,
                                cerrados: totales.cerrados,
                                total: totales.legajos,
                                intervencionesAbiertos:
                                    totales.intervencionesAbiertos,
                                intervencionesCerrados:
                                    totales.intervencionesCerrados,
                                intervenciones: totales.intervenciones,
                            }}
                            onSelect={(fila) =>
                                seleccionar(
                                    activaId === fila.id
                                        ? null
                                        : Number(fila.id),
                                )
                            }
                            activo={activaId}
                        />
                    </StatsPanel>

                    {activa && (
                        <StatsPanel
                            title={`Resumen de ${activa.nombre} por subproblemática`}
                            description="Clic en una subproblemática para filtrar el panel"
                        >
                            <TablaDesglose
                                titulo={`Resumen de ${activa.nombre} por subproblemática`}
                                columnaNombre="Subproblemática"
                                filas={subProblematicas}
                                total={totalSubs}
                                onSelect={(fila) =>
                                    alternar('sub_problematica', fila.id)
                                }
                                activo={props.filtros.sub_problematica}
                            />
                        </StatsPanel>
                    )}
                </StatsPage>
            </EstadisticasShell>
        </>
    );
}
