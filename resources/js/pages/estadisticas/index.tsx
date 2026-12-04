import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    ClipboardCheck,
    DoorClosed,
    FolderOpen,
    FolderPlus,
    HeartPulse,
    TriangleAlert,
    UserRoundX,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';

import {
    CAMPOS_CASOS,
    useFiltroCruzado,
} from '@/components/estadisticas-filtros';
import {
    BI_COLORES,
    GraficoBarras,
    GraficoDona,
    GraficoTendencia,
    ListaRanking,
    GraficoBarrasApiladas,
} from '@/components/estadisticas-graficos';
import { crearComparador, EstadisticaKpi } from '@/components/estadisticas-kpi';
import EstadisticasMapa from '@/components/estadisticas-mapa';
import { StatsPage, StatsPanel } from '@/components/estadisticas-panel';
import EstadisticasShell from '@/components/estadisticas-shell';
import type { EstadisticasData } from '@/components/estadisticas-types';
import estadisticas from '@/routes/estadisticas';

function VerMas({ href }: { href: string }) {
    return (
        <Link
            href={href}
            className="inline-flex items-center gap-1 text-xs font-semibold text-[var(--bi-blue)] hover:underline"
        >
            Ver detalle <ArrowRight size={13} aria-hidden="true" />
        </Link>
    );
}

/** Tarjeta de alerta: números que requieren acción, con color solo cuando hay casos. */
function Alerta({
    icon: Icon,
    value,
    label,
    href,
    color,
}: {
    icon: LucideIcon;
    value: number;
    label: string;
    href: string;
    color: string;
}) {
    const tono = value > 0 ? color : BI_COLORES.gris;

    return (
        <Link
            href={href}
            className="stats-card group flex items-center gap-4 border-l-4 p-4 transition hover:shadow-md"
            style={{ borderLeftColor: tono }}
        >
            <span
                className="grid size-11 shrink-0 place-items-center rounded-xl"
                style={{
                    color: tono,
                    backgroundColor: `color-mix(in srgb, ${tono} 12%, transparent)`,
                }}
            >
                <Icon size={20} aria-hidden="true" />
            </span>
            <span className="min-w-0">
                <strong className="block text-2xl leading-tight font-bold tabular-nums">
                    {value.toLocaleString('es-AR')}
                </strong>
                <span className="block truncate text-xs text-[var(--bi-muted)]">
                    {label}
                </span>
            </span>
            <ArrowRight
                size={15}
                className="ml-auto shrink-0 text-[var(--bi-muted)] opacity-0 transition group-hover:opacity-100"
                aria-hidden="true"
            />
        </Link>
    );
}

function Actividad({ data }: { data: EstadisticasData['actividadTimeline'] }) {
    const [todo, setTodo] = useState(false);
    const visibles = todo ? data : data.slice(0, 7);

    if (data.length === 0) {
        return (
            <p className="py-10 text-center text-sm text-[var(--bi-muted)]">
                No hay actividad registrada en el período.
            </p>
        );
    }

    return (
        <div>
            <ol
                className={`space-y-3.5 ${todo ? 'max-h-96 overflow-y-auto pr-1' : ''}`}
            >
                {visibles.map((item) => (
                    <li key={item.id} className="flex items-start gap-3">
                        <span className="mt-1 grid size-6 shrink-0 place-items-center rounded-full bg-[var(--bi-blue-soft)]">
                            <span className="size-1.5 rounded-full bg-[var(--bi-blue)]" />
                        </span>
                        <div className="min-w-0 flex-1">
                            <p className="truncate text-sm font-medium">
                                {item.evento || 'Actividad'}
                            </p>
                            <p className="text-xs text-[var(--bi-muted)]">
                                {item.tipo || 'Registro'}
                                {' · '}
                                {item.fecha
                                    ? new Date(item.fecha).toLocaleDateString(
                                          'es-AR',
                                          {
                                              day: 'numeric',
                                              month: 'short',
                                          },
                                      )
                                    : 'Sin fecha'}
                            </p>
                        </div>
                    </li>
                ))}
            </ol>
            {data.length > 7 && (
                <button
                    type="button"
                    onClick={() => setTodo((valor) => !valor)}
                    className="mt-4 text-xs font-semibold text-[var(--bi-blue)] hover:underline"
                >
                    {todo ? 'Ver menos' : `Ver ${data.length - 7} más`}
                </button>
            )}
        </div>
    );
}

function Territorio({ props }: { props: EstadisticasData }) {
    const mapaDisponible = props.mapaBarrios.disponible;
    const [vista, setVista] = useState<'mapa' | 'lista'>(
        mapaDisponible ? 'mapa' : 'lista',
    );
    const { alternar, esActivo } = useFiltroCruzado(props.filtros);

    return (
        <StatsPanel
            title="Distribución territorial"
            description="Legajos por barrio. Hacé clic en un barrio para filtrar el panel."
            action={
                mapaDisponible && (
                    <div
                        className="inline-flex rounded-lg bg-[var(--bi-icon-bg)] p-0.5 text-xs font-semibold"
                        role="tablist"
                        aria-label="Vista territorial"
                    >
                        {(['mapa', 'lista'] as const).map((opcion) => (
                            <button
                                key={opcion}
                                type="button"
                                role="tab"
                                aria-selected={vista === opcion}
                                onClick={() => setVista(opcion)}
                                className={`rounded-md px-3 py-1 transition ${vista === opcion ? 'bg-[var(--bi-card)] text-[var(--bi-blue)] shadow-sm' : 'text-[var(--bi-muted)]'}`}
                            >
                                {opcion === 'mapa' ? 'Mapa' : 'Barrios'}
                            </button>
                        ))}
                    </div>
                )
            }
        >
            {vista === 'mapa' && mapaDisponible ? (
                <EstadisticasMapa
                    data={props.mapaBarrios}
                    problematicas={props.problematicas}
                />
            ) : (
                <ListaRanking
                    items={props.barrios}
                    onSelect={(barrio) => alternar('barrio', barrio.id)}
                    esActivo={(barrio) => esActivo('barrio', barrio.id)}
                />
            )}
        </StatsPanel>
    );
}

export default function EstadisticasResumen(props: EstadisticasData) {
    const { delta, label: deltaLabel } = crearComparador(props);
    const { alternar, esActivo } = useFiltroCruzado(props.filtros);
    const tieneTareas = props.modulosDisponibles.includes('tareas');
    const tareasPendientes = Math.max(
        props.kpis.tareas - props.kpis.tareasCompletadas,
        0,
    );
    const estadoLegajos = [
        {
            id: 'Abierto',
            nombre: 'Abiertos',
            total: props.legajosPorEstado.abiertos,
        },
        {
            id: 'Cerrado',
            nombre: 'Cerrados',
            total: props.legajosPorEstado.cerrados,
        },
        {
            id: 'Archivado',
            nombre: 'Archivados',
            total: props.legajosPorEstado.archivados,
        },
    ];

    return (
        <>
            <Head title="Estadísticas" />
            <EstadisticasShell
                active="resumen"
                title="Dashboard"
                periodo={props.rango.descripcion}
                modulosDisponibles={props.modulosDisponibles}
                filtros={{ datos: props, campos: CAMPOS_CASOS }}
            >
                <StatsPage>
                    <section
                        aria-label="Requiere atención"
                        className={`grid gap-4 sm:grid-cols-2 ${tieneTareas ? 'xl:grid-cols-3' : ''}`}
                    >
                        <Alerta
                            icon={TriangleAlert}
                            value={props.kpis.casosRiesgoCritico}
                            label="En seguimiento con riesgo crítico"
                            href={estadisticas.legajos.url()}
                            color={BI_COLORES.rojo}
                        />
                        <Alerta
                            icon={UserRoundX}
                            value={props.kpis.casosSinAsignar}
                            label="En seguimiento sin profesional"
                            href={estadisticas.legajos.url()}
                            color={BI_COLORES.ambar}
                        />
                        {tieneTareas && (
                            <Alerta
                                icon={ClipboardCheck}
                                value={tareasPendientes}
                                label="Tareas del período sin completar"
                                href={estadisticas.tareas.url()}
                                color={BI_COLORES.ambar}
                            />
                        )}
                    </section>

                    <section
                        aria-label="Indicadores principales"
                        className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"
                    >
                        <EstadisticaKpi
                            label="En seguimiento"
                            value={props.kpis.enSeguimiento}
                            detail="Legajos abiertos hoy"
                            icon={FolderOpen}
                            href={estadisticas.legajos.url()}
                        />
                        <EstadisticaKpi
                            label="Aperturas"
                            value={props.kpis.aperturas}
                            detail={`${props.kpis.personasAltas.toLocaleString('es-AR')} personas incorporadas`}
                            icon={FolderPlus}
                            delta={delta('aperturas')}
                            deltaLabel={deltaLabel}
                            serie={props.legajosPorPeriodo}
                        />
                        <EstadisticaKpi
                            label="Cierres"
                            value={props.kpis.cierres}
                            detail="En el período"
                            icon={DoorClosed}
                            tone="green"
                            delta={delta('cierres')}
                            deltaLabel={deltaLabel}
                            serie={props.bajasPorPeriodo}
                        />
                        <EstadisticaKpi
                            label="Intervenciones"
                            value={props.kpis.intervenciones}
                            detail="En el período"
                            icon={HeartPulse}
                            tone="orange"
                            delta={delta('intervenciones')}
                            deltaLabel={deltaLabel}
                            serie={props.intervencionesPorPeriodo}
                            href={estadisticas.intervenciones.url()}
                        />
                    </section>

                    <section className="grid gap-6 lg:grid-cols-[2fr_1fr]">
                        <StatsPanel
                            title="Movimiento de legajos"
                            description="Aperturas y cierres en el período"
                        >
                            <GraficoTendencia
                                titulo="Movimiento de legajos"
                                intervalos={props.intervalos}
                                series={[
                                    {
                                        label: 'Aperturas',
                                        values: props.legajosPorPeriodo,
                                        color: BI_COLORES.azul,
                                    },
                                    {
                                        label: 'Cierres',
                                        values: props.bajasPorPeriodo,
                                        color: BI_COLORES.verde,
                                    },
                                ]}
                            />
                        </StatsPanel>
                        <StatsPanel
                            title="Estado actual de los legajos"
                            description="Clic en un estado para filtrar"
                        >
                            <GraficoDona
                                titulo="Estado actual de los legajos"
                                items={estadoLegajos}
                                centro="legajos"
                                onSelect={(item) => alternar('estado', item.id)}
                                esActivo={(item) => esActivo('estado', item.id)}
                            />
                        </StatsPanel>
                    </section>

                    <section className="grid gap-6 lg:grid-cols-2">
                        <StatsPanel
                            title="Problemáticas más frecuentes"
                            description="Legajos activos en el período, abiertos y cerrados · clic para filtrar"
                            action={
                                <VerMas
                                    href={estadisticas.problematicas.url()}
                                />
                            }
                        >
                            <GraficoBarrasApiladas
                                titulo="Problemáticas más frecuentes"
                                items={props.problematicas}
                                limite={6}
                                onSelect={(item) =>
                                    alternar('problematica', item.id)
                                }
                                esActivo={(item) =>
                                    esActivo('problematica', item.id)
                                }
                            />
                        </StatsPanel>
                        <StatsPanel
                            title="Intervenciones por tipo"
                            description="Clic en una barra para filtrar el panel"
                            action={
                                <VerMas
                                    href={estadisticas.intervenciones.url()}
                                />
                            }
                        >
                            <GraficoBarras
                                titulo="Intervenciones por tipo"
                                items={props.intervencionesPorTipo}
                                limite={6}
                                onSelect={(item) =>
                                    alternar('tipo_intervencion', item.id)
                                }
                                esActivo={(item) =>
                                    esActivo('tipo_intervencion', item.id)
                                }
                            />
                        </StatsPanel>
                    </section>

                    <section className="grid gap-6 lg:grid-cols-[1fr_2fr]">
                        <StatsPanel
                            title="Medidas de abrigo vigentes"
                            description="Institución y familia ampliada"
                            action={
                                <VerMas href={estadisticas.legajos.url()} />
                            }
                        >
                            <GraficoDona
                                titulo="Medidas de abrigo vigentes por ubicación"
                                items={[
                                    {
                                        id: 'institucion',
                                        nombre: 'Institución',
                                        total: props.medidasAbrigo.vigentes
                                            .institucion,
                                    },
                                    {
                                        id: 'familia_ampliada',
                                        nombre: 'Familia ampliada',
                                        total: props.medidasAbrigo.vigentes
                                            .familia_ampliada,
                                    },
                                ]}
                                centro="vigentes"
                                colorPor={(item) =>
                                    item.id === 'institucion'
                                        ? BI_COLORES.azul
                                        : BI_COLORES.verde
                                }
                                formatear={(nombre) => nombre}
                            />
                        </StatsPanel>
                        <StatsPanel
                            title="Subproblemáticas más frecuentes"
                            description="Clic en una barra para filtrar el panel"
                            action={
                                <VerMas
                                    href={estadisticas.problematicas.url()}
                                />
                            }
                        >
                            <GraficoBarras
                                titulo="Legajos por subproblemática"
                                items={props.subProblematicas}
                                color={BI_COLORES.ambar}
                                limite={6}
                                onSelect={(item) =>
                                    alternar('sub_problematica', item.id)
                                }
                                esActivo={(item) =>
                                    esActivo('sub_problematica', item.id)
                                }
                            />
                        </StatsPanel>
                    </section>

                    <section className="grid gap-6 lg:grid-cols-[2fr_1fr]">
                        <Territorio props={props} />
                        <StatsPanel title="Actividad reciente">
                            <Actividad data={props.actividadTimeline} />
                        </StatsPanel>
                    </section>
                </StatsPage>
            </EstadisticasShell>
        </>
    );
}
