import { Head } from '@inertiajs/react';
import { HeartPulse, Layers, UsersRound } from 'lucide-react';

import {
    BarsChart,
    CHART_COLORS,
    TrendChart,
} from '@/components/estadisticas-chart';
import EstadisticasFiltros, {
    CAMPOS_CASOS,
} from '@/components/estadisticas-filtros';
import { crearComparador, EstadisticaKpi } from '@/components/estadisticas-kpi';
import { StatsPage, StatsPanel } from '@/components/estadisticas-panel';
import EstadisticasShell from '@/components/estadisticas-shell';
import type { EstadisticasData } from '@/components/estadisticas-types';

export default function EstadisticasIntervenciones(props: EstadisticasData) {
    const { delta, label: deltaLabel } = crearComparador(props);
    const tiposUsados = props.intervencionesPorTipo.filter(
        (item) => item.total > 0,
    ).length;
    const profesionalesActivos = props.intervencionesPorProfesional.filter(
        (item) => item.total > 0,
    ).length;

    return (
        <>
            <Head title="Estadísticas de intervenciones" />
            <EstadisticasShell
                active="intervenciones"
                title="Intervenciones"
                periodo={props.rango.descripcion}
                modulosDisponibles={props.modulosDisponibles}
            >
                <StatsPage>
                    <EstadisticasFiltros
                        filtros={props.filtros}
                        rango={props.rango}
                        problematicas={props.problematicas}
                        catalogos={props.catalogos}
                        campos={[...CAMPOS_CASOS, 'tipo_intervencion']}
                    />

                    <section className="grid gap-3 sm:grid-cols-3">
                        <EstadisticaKpi
                            label="Intervenciones"
                            value={props.kpis.intervenciones}
                            detail="Registradas en el período"
                            icon={HeartPulse}
                            tone="green"
                            delta={delta('intervenciones')}
                            deltaLabel={deltaLabel}
                        />
                        <EstadisticaKpi
                            label="Tipos utilizados"
                            value={tiposUsados}
                            detail="Con al menos una intervención"
                            icon={Layers}
                            tone="blue"
                        />
                        <EstadisticaKpi
                            label="Profesionales activos"
                            value={profesionalesActivos}
                            detail="Con intervenciones en el período"
                            icon={UsersRound}
                            tone="neutral"
                        />
                    </section>

                    <StatsPanel
                        title="Evolución"
                        description="Intervenciones por fecha"
                    >
                        <TrendChart
                            intervals={props.intervalos}
                            values={props.intervencionesPorPeriodo}
                            label="Evolución de intervenciones"
                            series={[
                                {
                                    label: 'Intervenciones',
                                    values: props.intervencionesPorPeriodo,
                                    color: CHART_COLORS.positivo,
                                },
                            ]}
                        />
                    </StatsPanel>

                    <section className="grid gap-5 lg:grid-cols-2">
                        <StatsPanel title="Por tipo">
                            <BarsChart items={props.intervencionesPorTipo} />
                        </StatsPanel>
                        <StatsPanel title="Por profesional">
                            <BarsChart
                                items={props.intervencionesPorProfesional}
                                color={CHART_COLORS.primario}
                            />
                        </StatsPanel>
                    </section>
                </StatsPage>
            </EstadisticasShell>
        </>
    );
}
