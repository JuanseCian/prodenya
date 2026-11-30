import { Head } from '@inertiajs/react';
import { CheckCircle2, CircleDashed, ClipboardList } from 'lucide-react';

import {
    BarsChart,
    CHART_COLORS,
    colorPorEstado,
    etiquetaEstado,
    TrendChart,
} from '@/components/estadisticas-chart';
import EstadisticasFiltros from '@/components/estadisticas-filtros';
import { crearComparador, EstadisticaKpi } from '@/components/estadisticas-kpi';
import { StatsPage, StatsPanel } from '@/components/estadisticas-panel';
import EstadisticasShell from '@/components/estadisticas-shell';
import type { EstadisticasData } from '@/components/estadisticas-types';

export default function EstadisticasTareas(props: EstadisticasData) {
    const { delta, label: deltaLabel } = crearComparador(props);
    const pendientes =
        props.tareasPorEstado.find((item) => item.nombre === 'pendiente')
            ?.total ?? 0;
    const cumplimiento =
        props.kpis.tareas > 0
            ? Math.round(
                  (props.kpis.tareasCompletadas / props.kpis.tareas) * 100,
              )
            : 0;

    return (
        <>
            <Head title="Estadísticas de tareas" />
            <EstadisticasShell
                active="tareas"
                title="Tareas"
                periodo={props.rango.descripcion}
                modulosDisponibles={props.modulosDisponibles}
            >
                <StatsPage>
                    <EstadisticasFiltros
                        filtros={props.filtros}
                        rango={props.rango}
                        problematicas={props.problematicas}
                        catalogos={props.catalogos}
                        campos={[
                            'tarea_estado',
                            'responsable',
                            'profesional',
                            'problematica',
                        ]}
                    />

                    <section className="grid gap-3 sm:grid-cols-3">
                        <EstadisticaKpi
                            label="Tareas creadas"
                            value={props.kpis.tareas}
                            detail="En el período"
                            icon={ClipboardList}
                            tone="blue"
                            delta={delta('tareas')}
                            deltaLabel={deltaLabel}
                        />
                        <EstadisticaKpi
                            label="Completadas"
                            value={props.kpis.tareasCompletadas}
                            detail={`${cumplimiento}% de cumplimiento`}
                            icon={CheckCircle2}
                            tone="green"
                            delta={delta('tareasCompletadas')}
                            deltaLabel={deltaLabel}
                        />
                        <EstadisticaKpi
                            label="Pendientes"
                            value={pendientes}
                            detail="Requieren seguimiento"
                            icon={CircleDashed}
                            tone="orange"
                        />
                    </section>

                    <section className="grid gap-5 lg:grid-cols-[1.6fr_1fr]">
                        <StatsPanel
                            title="Evolución"
                            description="Tareas creadas por fecha"
                        >
                            <TrendChart
                                intervals={props.intervalos}
                                values={props.tareasPorPeriodo}
                                label="Evolución de tareas"
                                series={[
                                    {
                                        label: 'Tareas',
                                        values: props.tareasPorPeriodo,
                                        color: CHART_COLORS.primario,
                                    },
                                ]}
                            />
                        </StatsPanel>
                        <StatsPanel title="Por estado">
                            <BarsChart
                                items={props.tareasPorEstado}
                                colorFor={(item, index) =>
                                    colorPorEstado(item.nombre, index)
                                }
                                formatLabel={etiquetaEstado}
                            />
                        </StatsPanel>
                    </section>
                </StatsPage>
            </EstadisticasShell>
        </>
    );
}
