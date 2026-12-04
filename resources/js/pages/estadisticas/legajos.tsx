import { Head } from '@inertiajs/react';
import {
    DoorClosed,
    FolderOpen,
    FolderPlus,
    TriangleAlert,
} from 'lucide-react';

import {
    CAMPOS_CASOS,
    useFiltroCruzado,
} from '@/components/estadisticas-filtros';
import {
    BI_COLORES,
    GraficoBarras,
    GraficoDona,
    GraficoTendencia,
    GraficoBarrasApiladas,
} from '@/components/estadisticas-graficos';
import { crearComparador, EstadisticaKpi } from '@/components/estadisticas-kpi';
import { StatsPage, StatsPanel } from '@/components/estadisticas-panel';
import EstadisticasShell from '@/components/estadisticas-shell';
import type { EstadisticasData } from '@/components/estadisticas-types';

export default function EstadisticasLegajos(props: EstadisticasData) {
    const { delta, label: deltaLabel } = crearComparador(props);
    const { alternar, esActivo } = useFiltroCruzado(props.filtros);
    const medidas = props.medidasAbrigo;
    const poblacion = [
        {
            id: 'menores',
            nombre: 'Menores de 18',
            ...props.legajosPorPoblacion.menores,
        },
        {
            id: 'mayores18',
            nombre: '+18',
            ...props.legajosPorPoblacion.mayores18,
        },
    ];
    const ubicaciones = (
        valores: Record<'institucion' | 'familia_ampliada', number>,
    ) => [
        {
            id: 'institucion',
            nombre: 'Institución',
            total: valores.institucion,
        },
        {
            id: 'familia_ampliada',
            nombre: 'Familia ampliada',
            total: valores.familia_ampliada,
        },
    ];
    const colorUbicacion = (item: { id: string }) =>
        item.id === 'institucion' ? BI_COLORES.azul : BI_COLORES.verde;
    const estados = [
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
            <Head title="Estadísticas de legajos" />
            <EstadisticasShell
                active="legajos"
                title="Legajos"
                periodo={props.rango.descripcion}
                modulosDisponibles={props.modulosDisponibles}
                filtros={{ datos: props, campos: CAMPOS_CASOS }}
            >
                <StatsPage>
                    <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <EstadisticaKpi
                            label="En seguimiento"
                            value={props.kpis.enSeguimiento}
                            detail="Legajos abiertos hoy"
                            icon={FolderOpen}
                        />
                        <EstadisticaKpi
                            label="Aperturas"
                            value={props.kpis.aperturas}
                            detail="En el período"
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
                            label="Riesgo crítico"
                            value={props.kpis.casosRiesgoCritico}
                            detail={`${props.kpis.casosSinAsignar.toLocaleString('es-AR')} sin profesional asignado`}
                            icon={TriangleAlert}
                            tone="red"
                        />
                    </section>

                    <section className="grid gap-6 lg:grid-cols-[2fr_1fr]">
                        <StatsPanel
                            title="Aperturas y cierres"
                            description="Movimiento de legajos en el período"
                        >
                            <GraficoTendencia
                                titulo="Aperturas y cierres de legajos"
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
                            title="Estado actual"
                            description="Clic en un estado para filtrar"
                        >
                            <GraficoDona
                                titulo="Estado actual de los legajos"
                                items={estados}
                                centro="legajos"
                                onSelect={(item) => alternar('estado', item.id)}
                                esActivo={(item) => esActivo('estado', item.id)}
                            />
                        </StatsPanel>
                        <StatsPanel
                            className="lg:col-span-2"
                            title="Abiertos y cerrados por edad"
                            description="Legajos activos del período, separados entre menores de 18 y +18"
                        >
                            <GraficoBarrasApiladas
                                titulo="Legajos abiertos y cerrados por edad"
                                items={poblacion}
                                onSelect={(item) =>
                                    alternar('poblacion', item.id)
                                }
                                esActivo={(item) =>
                                    esActivo('poblacion', item.id)
                                }
                            />
                        </StatsPanel>
                    </section>

                    <section className="grid gap-6 lg:grid-cols-2">
                        <StatsPanel
                            title="Problemáticas"
                            description="Legajos activos en el período, abiertos y cerrados"
                        >
                            <GraficoBarrasApiladas
                                titulo="Legajos por problemática"
                                items={props.problematicas}
                                onSelect={(item) =>
                                    alternar('problematica', item.id)
                                }
                                esActivo={(item) =>
                                    esActivo('problematica', item.id)
                                }
                            />
                        </StatsPanel>
                        <StatsPanel
                            title="Por barrio"
                            description="Legajos abiertos en el período"
                        >
                            <GraficoBarras
                                titulo="Legajos por barrio"
                                items={props.barrios}
                                onSelect={(item) => alternar('barrio', item.id)}
                                esActivo={(item) => esActivo('barrio', item.id)}
                            />
                        </StatsPanel>
                    </section>

                    <section
                        aria-labelledby="medidas-abrigo"
                        className="grid gap-6"
                    >
                        <h2
                            id="medidas-abrigo"
                            className="text-sm font-bold tracking-wider text-[var(--bi-muted)] uppercase"
                        >
                            Medidas de abrigo
                        </h2>
                        <div className="grid gap-6 lg:grid-cols-3">
                            <StatsPanel
                                title="Vigentes hoy"
                                description="Por ubicación"
                            >
                                <GraficoDona
                                    titulo="Medidas de abrigo vigentes por ubicación"
                                    items={ubicaciones(medidas.vigentes)}
                                    centro="vigentes"
                                    colorPor={colorUbicacion}
                                    formatear={(nombre) => nombre}
                                />
                            </StatsPanel>
                            <StatsPanel
                                title="Iniciadas en el período"
                                description="Por ubicación"
                            >
                                <GraficoDona
                                    titulo="Medidas de abrigo iniciadas en el período por ubicación"
                                    items={ubicaciones(medidas.iniciadas)}
                                    centro="medidas"
                                    colorPor={colorUbicacion}
                                    formatear={(nombre) => nombre}
                                />
                            </StatsPanel>
                            <StatsPanel
                                title="Duración"
                                description="Medidas iniciadas en el período"
                            >
                                <GraficoBarras
                                    titulo="Medidas de abrigo por duración"
                                    items={medidas.porDuracion}
                                    color={BI_COLORES.violeta}
                                />
                            </StatsPanel>
                        </div>
                        <StatsPanel
                            title="Evolución"
                            description="Medidas iniciadas por ubicación"
                        >
                            <GraficoTendencia
                                titulo="Evolución de medidas de abrigo"
                                intervalos={props.intervalos}
                                series={[
                                    {
                                        label: 'Institución',
                                        values: medidas.porPeriodo.institucion,
                                        color: BI_COLORES.azul,
                                    },
                                    {
                                        label: 'Familia ampliada',
                                        values: medidas.porPeriodo
                                            .familia_ampliada,
                                        color: BI_COLORES.verde,
                                    },
                                ]}
                            />
                        </StatsPanel>
                    </section>
                </StatsPage>
            </EstadisticasShell>
        </>
    );
}
