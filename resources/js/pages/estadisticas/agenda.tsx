import { Head } from '@inertiajs/react';
import { CalendarCheck, CalendarClock, CalendarDays } from 'lucide-react';

import {
    BarsChart,
    CATEGORICAL_COLORS,
    CHART_COLORS,
    colorPorEstado,
    DonutChart,
    etiquetaEstado,
    TrendChart,
} from '@/components/estadisticas-chart';
import EstadisticasFiltros from '@/components/estadisticas-filtros';
import { crearComparador, EstadisticaKpi } from '@/components/estadisticas-kpi';
import { StatsPage, StatsPanel } from '@/components/estadisticas-panel';
import EstadisticasShell from '@/components/estadisticas-shell';
import type { EstadisticasData } from '@/components/estadisticas-types';

export default function EstadisticasAgenda(props: EstadisticasData) {
    const { delta, label: deltaLabel } = crearComparador(props);
    const totalPorEstado = (estado: string): number =>
        props.agendaPorEstado.find((item) => item.nombre === estado)?.total ??
        0;

    return (
        <>
            <Head title="Estadísticas de agenda" />
            <EstadisticasShell
                active="agenda"
                title="Agenda"
                periodo={props.rango.descripcion}
                modulosDisponibles={props.modulosDisponibles}
            >
                <StatsPage>
                    <EstadisticasFiltros
                        filtros={props.filtros}
                        rango={props.rango}
                        problematicas={props.problematicas}
                        catalogos={props.catalogos}
                        campos={['agenda_estado', 'responsable']}
                    />

                    <section className="grid gap-3 sm:grid-cols-3">
                        <EstadisticaKpi
                            label="Eventos"
                            value={props.kpis.agenda}
                            detail="Visibles para tu rol"
                            icon={CalendarDays}
                            tone="blue"
                            delta={delta('agenda')}
                            deltaLabel={deltaLabel}
                        />
                        <EstadisticaKpi
                            label="Realizados"
                            value={totalPorEstado('realizado')}
                            detail="En el período"
                            icon={CalendarCheck}
                            tone="green"
                        />
                        <EstadisticaKpi
                            label="Programados"
                            value={totalPorEstado('programado')}
                            detail="Pendientes de realización"
                            icon={CalendarClock}
                            tone="orange"
                        />
                    </section>

                    <section className="grid gap-5 lg:grid-cols-[1.6fr_1fr]">
                        <StatsPanel
                            title="Evolución"
                            description="Eventos por fecha de inicio"
                        >
                            <TrendChart
                                intervals={props.intervalos}
                                values={props.agendaPorPeriodo}
                                label="Evolución de agenda"
                                series={[
                                    {
                                        label: 'Eventos',
                                        values: props.agendaPorPeriodo,
                                        color: CHART_COLORS.primario,
                                    },
                                ]}
                            />
                        </StatsPanel>
                        <StatsPanel title="Por estado">
                            <BarsChart
                                items={props.agendaPorEstado}
                                colorFor={(item, index) =>
                                    colorPorEstado(item.nombre, index)
                                }
                                formatLabel={etiquetaEstado}
                            />
                        </StatsPanel>
                    </section>

                    <section className="grid gap-5 lg:grid-cols-[1fr_1.6fr]">
                        <StatsPanel title="Por tipo">
                            <DonutChart
                                items={props.agendaPorTipo}
                                colorFor={(_, index) =>
                                    CATEGORICAL_COLORS[
                                        index % CATEGORICAL_COLORS.length
                                    ]
                                }
                                centerLabel="eventos"
                            />
                        </StatsPanel>
                        <StatsPanel title="Próximos y recientes">
                            {props.agendaTimeline.length === 0 ? (
                                <p className="py-10 text-center text-sm text-muted-foreground">
                                    No hay eventos en el período.
                                </p>
                            ) : (
                                <ol className="max-h-80 space-y-3 overflow-y-auto pr-1">
                                    {props.agendaTimeline.map((item) => (
                                        <li
                                            key={item.id}
                                            className="flex items-start gap-3"
                                        >
                                            <span
                                                className="mt-1.5 size-1.5 shrink-0 rounded-full"
                                                style={{
                                                    backgroundColor:
                                                        colorPorEstado(
                                                            String(
                                                                item.estado ??
                                                                    '',
                                                            ),
                                                            0,
                                                        ),
                                                }}
                                            />
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate text-sm text-foreground">
                                                    {item.titulo}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {etiquetaEstado(
                                                        String(item.tipo ?? ''),
                                                    )}
                                                    {' · '}
                                                    {etiquetaEstado(
                                                        String(
                                                            item.estado ?? '',
                                                        ),
                                                    )}
                                                    {item.fecha &&
                                                        ` · ${new Date(
                                                            item.fecha,
                                                        ).toLocaleDateString(
                                                            'es-AR',
                                                            {
                                                                day: 'numeric',
                                                                month: 'short',
                                                                hour: '2-digit',
                                                                minute: '2-digit',
                                                            },
                                                        )}`}
                                                </p>
                                            </div>
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </StatsPanel>
                    </section>
                </StatsPage>
            </EstadisticasShell>
        </>
    );
}
