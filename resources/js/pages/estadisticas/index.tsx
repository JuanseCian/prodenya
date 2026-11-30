import { useGSAP } from '@gsap/react';
import { Head, Link } from '@inertiajs/react';
import { gsap } from 'gsap';
import '@fontsource-variable/manrope';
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
import { useRef, useState } from 'react';


import {
    BarsChart,
    CHART_COLORS,
    DonutChart,
    TrendChart,
} from '@/components/estadisticas-chart';
import EstadisticasFiltros, {
    CAMPOS_CASOS,
} from '@/components/estadisticas-filtros';
import { crearComparador, EstadisticaKpi } from '@/components/estadisticas-kpi';
import EstadisticasMapa from '@/components/estadisticas-mapa';
import { StatsPage, StatsPanel } from '@/components/estadisticas-panel';
import EstadisticasShell from '@/components/estadisticas-shell';
import type { EstadisticasData } from '@/components/estadisticas-types';
import estadisticas from '@/routes/estadisticas';

gsap.registerPlugin(useGSAP);

function VerMas({
    href,
    label = 'Ver detalle',
}: {
    href: string;
    label?: string;
}) {
    return (
        <Link
            href={href}
            className="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline"
        >
            {label} <ArrowRight size={13} aria-hidden="true" />
        </Link>
    );
}

function AtencionItem({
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
    const activo = value > 0;

    return (
        <Link
            href={href}
            className="group flex min-w-0 items-center gap-3 rounded-xl px-3 py-2.5 transition hover:bg-card/80"
        >
            <span
                className="grid size-9 shrink-0 place-items-center rounded-lg"
                style={{
                    color: activo ? color : 'var(--muted-foreground)',
                    backgroundColor: `color-mix(in srgb, ${activo ? color : 'var(--muted-foreground)'} 13%, transparent)`,
                }}
            >
                <Icon size={17} aria-hidden="true" />
            </span>
            <span className="min-w-0">
                <strong className="block text-lg leading-tight font-semibold text-foreground tabular-nums">
                    {value.toLocaleString('es-AR')}
                </strong>
                <span className="block truncate text-xs text-muted-foreground">
                    {label}
                </span>
            </span>
            <ArrowRight
                size={14}
                className="ml-auto shrink-0 text-muted-foreground opacity-0 transition group-hover:opacity-100"
                aria-hidden="true"
            />
        </Link>
    );
}

function ActivityList({
    data,
}: {
    data: EstadisticasData['actividadTimeline'];
}) {
    const [expanded, setExpanded] = useState(false);
    const visibles = expanded ? data : data.slice(0, 6);

    if (data.length === 0) {
        return (
            <p className="py-10 text-center text-sm text-muted-foreground">
                No hay actividad registrada en el período.
            </p>
        );
    }

    return (
        <div>
            <ol
                className={`space-y-3 ${expanded ? 'max-h-96 overflow-y-auto pr-1' : ''}`}
            >
                {visibles.map((item) => (
                    <li key={item.id} className="flex items-start gap-3">
                        <span className="mt-1.5 size-1.5 shrink-0 rounded-full bg-primary" />
                        <div className="min-w-0 flex-1">
                            <p className="truncate text-sm text-foreground">
                                {item.evento || 'Actividad'}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {item.tipo || 'Registro'}
                                {' · '}
                                {item.fecha
                                    ? new Date(item.fecha).toLocaleDateString(
                                          'es-AR',
                                          { day: 'numeric', month: 'short' },
                                      )
                                    : 'Sin fecha'}
                            </p>
                        </div>
                    </li>
                ))}
            </ol>
            {data.length > 6 && (
                <button
                    type="button"
                    onClick={() => setExpanded((value) => !value)}
                    className="mt-4 text-xs font-semibold text-primary hover:underline"
                >
                    {expanded ? 'Ver menos' : `Ver ${data.length - 6} más`}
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

    return (
        <StatsPanel
            title="Distribución territorial"
            description="Casos agregados por zona. No se muestran domicilios ni personas."
            action={
                mapaDisponible && (
                    <div
                        className="inline-flex rounded-lg bg-muted p-0.5 text-xs font-medium"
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
                                className={`rounded-md px-3 py-1 transition ${vista === opcion ? 'bg-card text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'}`}
                            >
                                {opcion === 'mapa' ? 'Mapa' : 'Por barrio'}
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
                <BarsChart
                    items={props.barrios}
                    color={CHART_COLORS.primario}
                    limit={10}
                />
            )}
        </StatsPanel>
    );
}

export default function EstadisticasResumen(props: EstadisticasData) {
    const dashboardRef = useRef<HTMLDivElement>(null);
    const { delta, label: deltaLabel } = crearComparador(props);
    const tieneTareas = props.modulosDisponibles.includes('tareas');
    const tareasPendientes = Math.max(
        props.kpis.tareas - props.kpis.tareasCompletadas,
        0,
    );
    const estadoLegajos = [
        { nombre: 'Abiertos', total: props.legajosPorEstado.abiertos },
        { nombre: 'Cerrados', total: props.legajosPorEstado.cerrados },
        { nombre: 'Archivados', total: props.legajosPorEstado.archivados },
    ];

    useGSAP(
        () => {
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                return;
            }

            gsap.fromTo(
                gsap.utils.toArray<HTMLElement>('[data-stats-enter]'),
                { autoAlpha: 0, y: 12 },
                {
                    autoAlpha: 1,
                    y: 0,
                    clearProps: 'all',
                    duration: 0.45,
                    ease: 'power3.out',
                    stagger: 0.06,
                },
            );
        },
        { scope: dashboardRef },
    );

    return (
        <>
            <Head title="Estadísticas" />
            <EstadisticasShell
                active="resumen"
                title="Resumen"
                periodo={props.rango.descripcion}
                modulosDisponibles={props.modulosDisponibles}
            >
                <div ref={dashboardRef}>
                    <StatsPage>
                        <EstadisticasFiltros
                            filtros={props.filtros}
                            rango={props.rango}
                            problematicas={props.problematicas}
                            catalogos={props.catalogos}
                            campos={CAMPOS_CASOS}
                        />

                        <section
                            data-stats-enter
                            aria-label="Requiere atención"
                            className="stats-glass grid gap-1 p-2 sm:grid-cols-2 lg:grid-cols-[auto_1fr_1fr_1fr] lg:items-center"
                        >
                            <p className="hidden px-3 text-xs font-semibold text-muted-foreground lg:block">
                                Requiere
                                <br />
                                atención
                            </p>
                            <AtencionItem
                                icon={TriangleAlert}
                                value={props.kpis.casosRiesgoCritico}
                                label="En seguimiento con riesgo crítico"
                                href={estadisticas.legajos.url()}
                                color={CHART_COLORS.critico}
                            />
                            <AtencionItem
                                icon={UserRoundX}
                                value={props.kpis.casosSinAsignar}
                                label="En seguimiento sin profesional"
                                href={estadisticas.legajos.url()}
                                color={CHART_COLORS.atencion}
                            />
                            {tieneTareas && (
                                <AtencionItem
                                    icon={ClipboardCheck}
                                    value={tareasPendientes}
                                    label="Tareas del período sin completar"
                                    href={estadisticas.tareas.url()}
                                    color={CHART_COLORS.atencion}
                                />
                            )}
                        </section>

                        <section
                            data-stats-enter
                            aria-label="Indicadores principales"
                            className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                        >
                            <EstadisticaKpi
                                label="En seguimiento"
                                value={props.kpis.enSeguimiento}
                                detail="Legajos abiertos hoy"
                                icon={FolderOpen}
                                tone="blue"
                                href={estadisticas.legajos.url()}
                            />
                            <EstadisticaKpi
                                label="Aperturas"
                                value={props.kpis.aperturas}
                                detail={`${props.kpis.personasAltas.toLocaleString('es-AR')} personas incorporadas`}
                                icon={FolderPlus}
                                tone="blue"
                                delta={delta('aperturas')}
                                deltaLabel={deltaLabel}
                            />
                            <EstadisticaKpi
                                label="Cierres"
                                value={props.kpis.cierres}
                                detail="Legajos cerrados en el período"
                                icon={DoorClosed}
                                tone="green"
                                delta={delta('cierres')}
                                deltaLabel={deltaLabel}
                            />
                            <EstadisticaKpi
                                label="Intervenciones"
                                value={props.kpis.intervenciones}
                                detail="Registradas en el período"
                                icon={HeartPulse}
                                tone="green"
                                delta={delta('intervenciones')}
                                deltaLabel={deltaLabel}
                                href={estadisticas.intervenciones.url()}
                            />
                        </section>

                        <section
                            data-stats-enter
                            className="grid gap-5 lg:grid-cols-[1.6fr_1fr]"
                        >
                            <StatsPanel
                                title="Movimiento de legajos"
                                description="Aperturas y cierres por fecha"
                            >
                                <TrendChart
                                    intervals={props.intervalos}
                                    values={props.legajosPorPeriodo}
                                    label="Movimiento de legajos"
                                    series={[
                                        {
                                            label: 'Aperturas',
                                            values: props.legajosPorPeriodo,
                                            color: CHART_COLORS.primario,
                                        },
                                        {
                                            label: 'Cierres',
                                            values: props.bajasPorPeriodo,
                                            color: CHART_COLORS.positivo,
                                        },
                                    ]}
                                />
                            </StatsPanel>
                            <StatsPanel
                                title="Estado actual de los legajos"
                                description="Situación hoy, independiente del período"
                            >
                                <DonutChart
                                    items={estadoLegajos}
                                    centerLabel="legajos"
                                />
                            </StatsPanel>
                        </section>

                        <section
                            data-stats-enter
                            className="grid gap-5 lg:grid-cols-2"
                        >
                            <StatsPanel
                                title="Problemáticas más frecuentes"
                                description="Legajos abiertos en el período"
                                action={
                                    <VerMas
                                        href={estadisticas.problematicas.url()}
                                    />
                                }
                            >
                                <BarsChart
                                    items={props.problematicas}
                                    color={CHART_COLORS.atencion}
                                    limit={5}
                                />
                            </StatsPanel>
                            <StatsPanel
                                title="Intervenciones por tipo"
                                action={
                                    <VerMas
                                        href={estadisticas.intervenciones.url()}
                                    />
                                }
                            >
                                <BarsChart
                                    items={props.intervencionesPorTipo}
                                    limit={5}
                                />
                            </StatsPanel>
                        </section>

                        <section
                            data-stats-enter
                            className="grid gap-5 lg:grid-cols-[1.6fr_1fr]"
                        >
                            <Territorio props={props} />
                            <StatsPanel title="Actividad reciente">
                                <ActivityList data={props.actividadTimeline} />
                            </StatsPanel>
                        </section>
                    </StatsPage>
                </div>
            </EstadisticasShell>
        </>
    );
}
