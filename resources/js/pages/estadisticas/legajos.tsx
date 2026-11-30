import { Head } from '@inertiajs/react';
import {
    DoorClosed,
    FolderOpen,
    FolderPlus,
    TriangleAlert,
} from 'lucide-react';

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
import { StatsPage, StatsPanel } from '@/components/estadisticas-panel';
import EstadisticasShell from '@/components/estadisticas-shell';
import type { EstadisticasData } from '@/components/estadisticas-types';

export default function EstadisticasLegajos(props: EstadisticasData) {
    const { delta, label: deltaLabel } = crearComparador(props);
    const estados = [
        { nombre: 'Abiertos', total: props.legajosPorEstado.abiertos },
        { nombre: 'Cerrados', total: props.legajosPorEstado.cerrados },
        { nombre: 'Archivados', total: props.legajosPorEstado.archivados },
    ];

    return (
        <>
            <Head title="Estadísticas de legajos" />
            <EstadisticasShell
                active="legajos"
                title="Legajos"
                periodo={props.rango.descripcion}
                modulosDisponibles={props.modulosDisponibles}
            >
                <StatsPage>
                    <EstadisticasFiltros
                        filtros={props.filtros}
                        rango={props.rango}
                        problematicas={props.problematicas}
                        catalogos={props.catalogos}
                        campos={CAMPOS_CASOS}
                    />

                    <section className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <EstadisticaKpi
                            label="En seguimiento"
                            value={props.kpis.enSeguimiento}
                            detail="Legajos abiertos hoy"
                            icon={FolderOpen}
                            tone="blue"
                        />
                        <EstadisticaKpi
                            label="Aperturas"
                            value={props.kpis.aperturas}
                            detail="En el período"
                            icon={FolderPlus}
                            tone="blue"
                            delta={delta('aperturas')}
                            deltaLabel={deltaLabel}
                        />
                        <EstadisticaKpi
                            label="Cierres"
                            value={props.kpis.cierres}
                            detail="En el período"
                            icon={DoorClosed}
                            tone="green"
                            delta={delta('cierres')}
                            deltaLabel={deltaLabel}
                        />
                        <EstadisticaKpi
                            label="Riesgo crítico"
                            value={props.kpis.casosRiesgoCritico}
                            detail={`${props.kpis.casosSinAsignar.toLocaleString('es-AR')} sin profesional asignado`}
                            icon={TriangleAlert}
                            tone="red"
                        />
                    </section>

                    <section className="grid gap-5 lg:grid-cols-[1.6fr_1fr]">
                        <StatsPanel
                            title="Aperturas y cierres"
                            description="Movimiento de legajos por fecha"
                        >
                            <TrendChart
                                intervals={props.intervalos}
                                values={props.legajosPorPeriodo}
                                label="Aperturas y cierres de legajos"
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
                            title="Estado actual"
                            description="Situación hoy, independiente del período"
                        >
                            <DonutChart items={estados} centerLabel="legajos" />
                        </StatsPanel>
                    </section>

                    <section className="grid gap-5 lg:grid-cols-2">
                        <StatsPanel
                            title="Problemáticas"
                            description="Legajos abiertos en el período"
                        >
                            <BarsChart
                                items={props.problematicas}
                                color={CHART_COLORS.atencion}
                                limit={6}
                            />
                        </StatsPanel>
                        <StatsPanel
                            title="Por barrio"
                            description="Legajos abiertos en el período"
                        >
                            <BarsChart
                                items={props.barrios}
                                color={CHART_COLORS.primario}
                                limit={6}
                            />
                        </StatsPanel>
                    </section>
                </StatsPage>
            </EstadisticasShell>
        </>
    );
}
