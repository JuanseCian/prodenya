import { Head } from '@inertiajs/react';

import { EstadisticasDetalle } from '@/components/estadisticas-detalle';
import {
    CAMPOS_CASOS,
    useFiltroCruzado,
} from '@/components/estadisticas-filtros';
import {
    BI_COLORES,
    GraficoBarras,
    GraficoTendencia,
    GraficoBarrasApiladas,
} from '@/components/estadisticas-graficos';
import {
    FilaIndicadores,
    Indicador,
} from '@/components/estadisticas-indicadores';
import { crearComparador } from '@/components/estadisticas-kpi';
import { StatsPage, StatsPanel } from '@/components/estadisticas-panel';
import EstadisticasShell from '@/components/estadisticas-shell';
import type { EstadisticasData } from '@/components/estadisticas-types';

export default function EstadisticasIntervenciones(props: EstadisticasData) {
    const { delta, label: deltaLabel } = crearComparador(props);
    const { alternar, esActivo } = useFiltroCruzado(props.filtros);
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
                modulosDisponibles={props.modulosDisponibles}
                filtros={{
                    datos: props,
                    campos: [...CAMPOS_CASOS, 'tipo_intervencion'],
                }}
            >
                <StatsPage>
                    <FilaIndicadores etiqueta="Indicadores" columnas={3}>
                        <Indicador
                            label="Intervenciones"
                            value={props.kpis.intervenciones}
                            detail="Registradas en el período"
                            delta={delta('intervenciones')}
                            deltaLabel={deltaLabel}
                        />
                        <Indicador
                            label="Tipos utilizados"
                            value={tiposUsados}
                            detail="Con al menos una intervención"
                        />
                        <Indicador
                            label="Profesionales activos"
                            value={profesionalesActivos}
                            detail="Con intervenciones en el período"
                        />
                    </FilaIndicadores>

                    <EstadisticasDetalle
                        pagina="intervenciones"
                        datos={props}
                    />

                    <StatsPanel
                        title="Evolución"
                        description="Intervenciones registradas en el período"
                    >
                        <GraficoTendencia
                            titulo="Evolución de intervenciones"
                            intervalos={props.intervalos}
                            series={[
                                {
                                    label: 'Intervenciones',
                                    values: props.intervencionesPorPeriodo,
                                    color: BI_COLORES.azul,
                                },
                            ]}
                        />
                    </StatsPanel>

                    <StatsPanel
                        title="Por problemática"
                        description="Legajos abiertos y cerrados"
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
                                alternar('problematica', item.id)
                            }
                            esActivo={(item) =>
                                esActivo('problematica', item.id)
                            }
                        />
                    </StatsPanel>

                    <section className="grid gap-6 lg:grid-cols-2">
                        <StatsPanel title="Por tipo">
                            <GraficoBarras
                                titulo="Intervenciones por tipo"
                                items={props.intervencionesPorTipo}
                                onSelect={(item) =>
                                    alternar('tipo_intervencion', item.id)
                                }
                                esActivo={(item) =>
                                    esActivo('tipo_intervencion', item.id)
                                }
                            />
                        </StatsPanel>
                        <StatsPanel title="Por profesional">
                            <GraficoBarras
                                titulo="Intervenciones por profesional"
                                items={props.intervencionesPorProfesional}
                                color={BI_COLORES.verde}
                                onSelect={(item) =>
                                    alternar('profesional', item.id)
                                }
                                esActivo={(item) =>
                                    esActivo('profesional', item.id)
                                }
                            />
                        </StatsPanel>
                    </section>
                </StatsPage>
            </EstadisticasShell>
        </>
    );
}
