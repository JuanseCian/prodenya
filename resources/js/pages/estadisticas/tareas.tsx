import { Head } from '@inertiajs/react';

import { useFiltroCruzado } from '@/components/estadisticas-filtros';
import {
    BI_COLORES,
    GraficoDona,
    GraficoTendencia,
} from '@/components/estadisticas-graficos';
import { crearComparador, EstadisticaKpi } from '@/components/estadisticas-kpi';
import { StatsPage, StatsPanel } from '@/components/estadisticas-panel';
import EstadisticasShell from '@/components/estadisticas-shell';
import type { EstadisticasData } from '@/components/estadisticas-types';

export default function EstadisticasTareas(props: EstadisticasData) {
    const { delta, label: deltaLabel } = crearComparador(props);
    const { alternar, esActivo } = useFiltroCruzado(props.filtros);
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
                modulosDisponibles={props.modulosDisponibles}
                filtros={{
                    datos: props,
                    campos: [
                        'tarea_estado',
                        'responsable',
                        'profesional',
                        'problematica',
                        'barrio',
                    ],
                }}
            >
                <StatsPage>
                    <section className="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 [&>*:first-child]:col-span-2 sm:[&>*:first-child]:col-span-1">
                        <EstadisticaKpi
                            label="Tareas creadas"
                            value={props.kpis.tareas}
                            detail="En el período"
                            delta={delta('tareas')}
                            deltaLabel={deltaLabel}
                            serie={props.tareasPorPeriodo}
                        />
                        <EstadisticaKpi
                            label="Completadas"
                            value={props.kpis.tareasCompletadas}
                            detail={`${cumplimiento}% de cumplimiento`}
                            tone="green"
                            delta={delta('tareasCompletadas')}
                            deltaLabel={deltaLabel}
                        />
                        <EstadisticaKpi
                            label="Pendientes"
                            value={pendientes}
                            detail="Requieren seguimiento"
                            tone="orange"
                        />
                    </section>

                    <section className="grid gap-6 lg:grid-cols-[2fr_1fr]">
                        <StatsPanel
                            title="Evolución"
                            description="Tareas creadas en el período"
                        >
                            <GraficoTendencia
                                titulo="Evolución de tareas"
                                intervalos={props.intervalos}
                                series={[
                                    {
                                        label: 'Tareas',
                                        values: props.tareasPorPeriodo,
                                        color: BI_COLORES.azul,
                                    },
                                ]}
                            />
                        </StatsPanel>
                        <StatsPanel
                            title="Por estado"
                            description="Seleccioná un estado para filtrar"
                        >
                            <GraficoDona
                                titulo="Tareas por estado"
                                items={props.tareasPorEstado}
                                centro="tareas"
                                onSelect={(item) =>
                                    alternar('tarea_estado', item.nombre)
                                }
                                esActivo={(item) =>
                                    esActivo('tarea_estado', item.nombre)
                                }
                            />
                        </StatsPanel>
                    </section>
                </StatsPage>
            </EstadisticasShell>
        </>
    );
}
