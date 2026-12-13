import { Head } from '@inertiajs/react';
import { CalendarCheck, CalendarClock, CalendarDays } from 'lucide-react';

import { useFiltroCruzado } from '@/components/estadisticas-filtros';
import {
    BI_COLORES,
    colorCategorico,
    colorDeEstado,
    etiquetaEstado,
    GraficoBarras,
    GraficoDona,
    GraficoTendencia,
} from '@/components/estadisticas-graficos';
import { crearComparador, EstadisticaKpi } from '@/components/estadisticas-kpi';
import { StatsPage, StatsPanel } from '@/components/estadisticas-panel';
import EstadisticasShell from '@/components/estadisticas-shell';
import type { EstadisticasData } from '@/components/estadisticas-types';

export default function EstadisticasAgenda(props: EstadisticasData) {
    const { delta, label: deltaLabel } = crearComparador(props);
    const { alternar, esActivo } = useFiltroCruzado(props.filtros);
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
                filtros={{
                    datos: props,
                    campos: ['agenda_estado', 'responsable'],
                }}
            >
                <StatsPage>
                    <section className="grid gap-4 sm:grid-cols-3">
                        <EstadisticaKpi
                            label="Eventos"
                            value={props.kpis.agenda}
                            detail="Visibles para tu rol"
                            icon={CalendarDays}
                            delta={delta('agenda')}
                            deltaLabel={deltaLabel}
                            serie={props.agendaPorPeriodo}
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

                    <section className="grid gap-6 lg:grid-cols-[2fr_1fr]">
                        <StatsPanel
                            title="Evolución"
                            description="Eventos por fecha de inicio"
                        >
                            <GraficoTendencia
                                titulo="Evolución de agenda"
                                intervalos={props.intervalos}
                                series={[
                                    {
                                        label: 'Eventos',
                                        values: props.agendaPorPeriodo,
                                        color: BI_COLORES.azul,
                                    },
                                ]}
                            />
                        </StatsPanel>
                        <StatsPanel
                            title="Por estado"
                            description="Clic en un estado para filtrar"
                        >
                            <GraficoDona
                                titulo="Eventos por estado"
                                items={props.agendaPorEstado}
                                centro="eventos"
                                onSelect={(item) =>
                                    alternar('agenda_estado', item.nombre)
                                }
                                esActivo={(item) =>
                                    esActivo('agenda_estado', item.nombre)
                                }
                            />
                        </StatsPanel>
                    </section>

                    <section className="grid gap-6 lg:grid-cols-[1fr_1.6fr]">
                        <StatsPanel title="Por tipo">
                            <GraficoBarras
                                titulo="Eventos por tipo"
                                items={props.agendaPorTipo}
                                colorPor={(_, index) => colorCategorico(index)}
                                formatear={etiquetaEstado}
                            />
                        </StatsPanel>
                        <StatsPanel title="Próximos y recientes">
                            {props.agendaTimeline.length === 0 ? (
                                <p className="py-10 text-center text-sm text-[var(--bi-muted)]">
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
                                                className="mt-1.5 size-2 shrink-0 rounded-full"
                                                style={{
                                                    backgroundColor:
                                                        colorDeEstado(
                                                            String(
                                                                item.estado ??
                                                                    '',
                                                            ),
                                                        ),
                                                }}
                                            />
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate text-sm font-medium">
                                                    {item.titulo}
                                                </p>
                                                <p className="text-xs text-[var(--bi-muted)]">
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
