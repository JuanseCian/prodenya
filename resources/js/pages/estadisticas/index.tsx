import { Head, Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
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
import {
    FilaIndicadores,
    Indicador,
} from '@/components/estadisticas-indicadores';
import { crearComparador } from '@/components/estadisticas-kpi';
import EstadisticasMapa from '@/components/estadisticas-mapa';
import { StatsPage, StatsPanel } from '@/components/estadisticas-panel';
import EstadisticasShell from '@/components/estadisticas-shell';
import type { EstadisticasData } from '@/components/estadisticas-types';
import estadisticas from '@/routes/estadisticas';

function VerMas({ href }: { href: string }) {
    return (
        <Link
            href={href}
            className="inline-flex min-h-10 items-center gap-1 text-xs font-semibold text-[var(--bi-blue)] hover:underline sm:min-h-0"
        >
            Ver detalle <ArrowRight size={13} aria-hidden="true" />
        </Link>
    );
}

type Atencion = { value: number; label: string; href: string };

/**
 * Lo que requiere atención, en una línea de texto. Solo aparece cuando hay algo para mirar.
 */
function LineaAtencion({ items }: { items: Atencion[] }) {
    const conCasos = items.filter((item) => item.value > 0);

    if (conCasos.length === 0) {
        return null;
    }

    return (
        <p
            role="status"
            className="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-sm text-[var(--bi-muted)]"
        >
            <span className="font-medium text-[#9A3412]">
                Requiere atención:
            </span>
            {conCasos.map((item, indice) => (
                <span key={item.label}>
                    <Link
                        href={item.href}
                        className="text-[var(--bi-ink)] underline decoration-[var(--bi-line)] underline-offset-4 hover:decoration-current"
                    >
                        <strong className="font-semibold tabular-nums">
                            {item.value.toLocaleString('es-AR')}
                        </strong>{' '}
                        {item.label}
                    </Link>
                    {indice < conCasos.length - 1 && ' · '}
                </span>
            ))}
        </p>
    );
}

type VistaTerritorio = 'mapa' | 'barrios' | 'zonas';

const VISTAS_TERRITORIO: Record<
    VistaTerritorio,
    { etiqueta: string; descripcion: string }
> = {
    mapa: {
        etiqueta: 'Mapa',
        descripcion: 'Legajos e intervenciones por barrio',
    },
    barrios: { etiqueta: 'Barrios', descripcion: 'Legajos por barrio' },
    zonas: { etiqueta: 'Zonas', descripcion: 'Legajos por zona' },
};

function Territorio({ props }: { props: EstadisticasData }) {
    const mapaDisponible = props.mapaBarrios.disponible;
    const [vista, setVista] = useState<VistaTerritorio>(
        mapaDisponible ? 'mapa' : 'barrios',
    );
    const { alternar, esActivo } = useFiltroCruzado(props.filtros);
    const vistas = (Object.keys(VISTAS_TERRITORIO) as VistaTerritorio[]).filter(
        (opcion) => opcion !== 'mapa' || mapaDisponible,
    );

    return (
        <StatsPanel
            title="Distribución territorial"
            description={VISTAS_TERRITORIO[vista].descripcion}
            action={
                <div
                    className="inline-flex rounded-lg bg-[var(--bi-icon-bg)] p-0.5 text-xs font-semibold"
                    role="tablist"
                    aria-label="Vista territorial"
                >
                    {vistas.map((opcion) => (
                        <button
                            key={opcion}
                            type="button"
                            role="tab"
                            aria-selected={vista === opcion}
                            onClick={() => setVista(opcion)}
                            className={`min-h-9 rounded-md px-3 py-1 transition ${vista === opcion ? 'bg-[var(--bi-card)] text-[var(--bi-blue)] shadow-sm' : 'text-[var(--bi-muted)]'}`}
                        >
                            {VISTAS_TERRITORIO[opcion].etiqueta}
                        </button>
                    ))}
                </div>
            }
        >
            {vista === 'mapa' && mapaDisponible ? (
                <EstadisticasMapa
                    data={props.mapaBarrios}
                    onSelect={(barrioId) => alternar('barrio', barrioId)}
                    esActivo={(barrioId) => esActivo('barrio', barrioId)}
                />
            ) : vista === 'zonas' ? (
                <ListaRanking items={props.zonasBarrio} />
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
                title="Resumen"
                modulosDisponibles={props.modulosDisponibles}
                filtros={{ datos: props, campos: CAMPOS_CASOS }}
            >
                <StatsPage>
                    <LineaAtencion
                        items={[
                            {
                                value: props.kpis.casosRiesgoCritico,
                                label: 'en seguimiento con riesgo crítico',
                                href: estadisticas.legajos.url(),
                            },
                            {
                                value: props.kpis.casosSinAsignar,
                                label: 'en seguimiento sin profesional',
                                href: estadisticas.legajos.url(),
                            },
                            ...(tieneTareas
                                ? [
                                      {
                                          value: tareasPendientes,
                                          label: 'tareas del período sin completar',
                                          href: estadisticas.tareas.url(),
                                      },
                                  ]
                                : []),
                        ]}
                    />

                    <FilaIndicadores
                        etiqueta="Indicadores principales"
                        columnas={4}
                    >
                        <Indicador
                            label="En seguimiento"
                            value={props.kpis.enSeguimiento}
                            detail="Legajos abiertos hoy"
                            href={estadisticas.legajos.url()}
                        />
                        <Indicador
                            label="Aperturas"
                            value={props.kpis.aperturas}
                            detail={`${props.kpis.personasAltas.toLocaleString('es-AR')} personas incorporadas`}
                            delta={delta('aperturas')}
                            deltaLabel={deltaLabel}
                        />
                        <Indicador
                            label="Cierres"
                            value={props.kpis.cierres}
                            detail="En el período"
                            delta={delta('cierres')}
                            deltaLabel={deltaLabel}
                        />
                        <Indicador
                            label="Intervenciones"
                            value={props.kpis.intervenciones}
                            detail="En el período"
                            delta={delta('intervenciones')}
                            deltaLabel={deltaLabel}
                            href={estadisticas.intervenciones.url()}
                        />
                    </FilaIndicadores>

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
                        <StatsPanel title="Estado actual de los legajos">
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
                            description="Legajos activos en el período"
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

                    <section>
                        <Territorio props={props} />
                    </section>
                </StatsPage>
            </EstadisticasShell>
        </>
    );
}
