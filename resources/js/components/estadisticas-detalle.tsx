import { X } from 'lucide-react';
import { useId, useState } from 'react';

import { queryActual, visitar } from '@/components/estadisticas-filtros';
import {
    BI_COLORES,
    GraficoBarras,
    GraficoBarrasApiladas,
    GraficoTendencia,
} from '@/components/estadisticas-graficos';
import type { Serie } from '@/components/estadisticas-graficos';
import { EstadisticaKpi } from '@/components/estadisticas-kpi';
import { StatsPanel } from '@/components/estadisticas-panel';
import type {
    DetalleEstadistico,
    DetalleTema,
    EstadisticasData,
} from '@/components/estadisticas-types';

type Pagina = 'legajos' | 'intervenciones';

const claseBoton = (activo: boolean) =>
    `inline-flex h-11 shrink-0 items-center rounded-md px-3 text-xs font-semibold whitespace-nowrap transition sm:h-9 ${activo ? 'bg-[var(--bi-card)] text-[var(--bi-blue)] shadow-sm' : 'text-[var(--bi-muted)] hover:text-[var(--bi-ink)]'}`;

/**
 * «Ver en detalle»: elige un tema (o un tipo de intervención) y muestra su detalle debajo,
 * con el período y los filtros generales de la página.
 */
export function EstadisticasDetalle({
    pagina,
    datos,
}: {
    pagina: Pagina;
    datos: Pick<
        EstadisticasData,
        'temasDetalle' | 'detalle' | 'intervalos' | 'catalogos'
    >;
}) {
    const [cargando, setCargando] = useState(false);
    const idTipo = useId();
    const { temasDetalle, detalle } = datos;
    const activo = detalle?.tema ?? null;

    if (temasDetalle.length === 0) {
        return null;
    }

    const navegar = (cambios: Record<string, string>) => {
        setCargando(true);
        visitar(
            { ...queryActual(), ...cambios },
            { onFinish: () => setCargando(false) },
        );
    };
    const elegir = (tema: DetalleTema) =>
        navegar(
            activo === tema.value
                ? { detalle: '', detalle_tipo: '' }
                : { detalle: tema.value, detalle_tipo: '' },
        );

    return (
        <section className="grid gap-3" aria-label="Ver en detalle">
            <div className="flex min-w-0 items-center gap-3">
                <h2 className="hidden shrink-0 text-sm font-semibold text-[var(--bi-ink)] sm:block">
                    Ver en detalle
                </h2>
                <div
                    className="flex min-w-0 [scrollbar-width:none] gap-0.5 overflow-x-auto rounded-lg bg-[var(--bi-icon-bg)] p-0.5"
                    role="group"
                    aria-label="Ver en detalle"
                >
                    {temasDetalle.map((tema) => (
                        <button
                            key={tema.value}
                            type="button"
                            aria-pressed={activo === tema.value}
                            onClick={() => elegir(tema)}
                            className={claseBoton(activo === tema.value)}
                        >
                            {tema.label}
                        </button>
                    ))}
                </div>
            </div>

            {activo === 'tipo_intervencion' && (
                <div className="flex flex-wrap items-center gap-2">
                    <label
                        htmlFor={idTipo}
                        className="text-xs font-semibold text-[var(--bi-muted)]"
                    >
                        Tipo
                    </label>
                    <select
                        id={idTipo}
                        value={detalle?.tipo ? String(detalle.tipo) : ''}
                        onChange={(evento) =>
                            navegar({ detalle_tipo: evento.target.value })
                        }
                        className="h-11 w-full max-w-xs rounded-lg border border-[var(--bi-line)] bg-[var(--bi-card)] px-3 text-sm text-[var(--bi-ink)] sm:h-10"
                    >
                        <option value="">Elegí un tipo</option>
                        {datos.catalogos.tiposIntervencion.map((tipo) => (
                            <option key={tipo.id} value={tipo.id}>
                                {tipo.nombre}
                            </option>
                        ))}
                    </select>
                </div>
            )}

            {cargando ? (
                <div
                    className="grid animate-pulse gap-3 sm:grid-cols-4"
                    aria-busy="true"
                    aria-label="Cargando detalle"
                >
                    {[0, 1, 2, 3].map((indice) => (
                        <div
                            key={indice}
                            className="h-24 rounded-xl bg-[var(--bi-icon-bg)]"
                        />
                    ))}
                </div>
            ) : (
                detalle && (
                    <SeccionDetalle
                        pagina={pagina}
                        detalle={detalle}
                        intervalos={datos.intervalos}
                        cerrar={() =>
                            navegar({ detalle: '', detalle_tipo: '' })
                        }
                    />
                )
            )}
        </section>
    );
}

function SeccionDetalle({
    pagina,
    detalle,
    intervalos,
    cerrar,
}: {
    pagina: Pagina;
    detalle: DetalleEstadistico;
    intervalos: EstadisticasData['intervalos'];
    cerrar: () => void;
}) {
    return (
        <div className="stats-card grid gap-4 p-3 sm:gap-5 sm:p-5">
            <header className="flex items-center justify-between gap-3">
                <h3 className="text-base font-semibold text-[var(--bi-ink)]">
                    {detalle.titulo}
                </h3>
                <button
                    type="button"
                    onClick={cerrar}
                    aria-label="Cerrar detalle"
                    className="inline-flex h-10 items-center gap-1 rounded-lg px-2 text-xs font-semibold text-[var(--bi-muted)] hover:text-[var(--bi-ink)]"
                >
                    <X size={14} aria-hidden="true" />
                    Cerrar
                </button>
            </header>

            {!detalle.disponible ? (
                <p className="text-sm text-[var(--bi-muted)]">
                    {detalle.mensaje}
                </p>
            ) : pagina === 'legajos' ? (
                <DetalleLegajos detalle={detalle} intervalos={intervalos} />
            ) : (
                <DetalleIntervenciones
                    detalle={detalle}
                    intervalos={intervalos}
                />
            )}
        </div>
    );
}

type Disponible = Extract<DetalleEstadistico, { disponible: true }>;

function Kpis({
    items,
}: {
    items: Array<[string, number, 'blue' | 'green' | 'neutral']>;
}) {
    return (
        <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
            {items.map(([label, value, tone]) => (
                <EstadisticaKpi
                    key={label}
                    label={label}
                    value={value}
                    tone={tone}
                />
            ))}
        </div>
    );
}

function Evolucion({
    intervalos,
    series,
    titulo,
}: {
    intervalos: EstadisticasData['intervalos'];
    series: Serie[];
    titulo: string;
}) {
    return (
        <StatsPanel title="Evolución">
            <GraficoTendencia
                titulo={titulo}
                intervalos={intervalos}
                series={series}
                alto={240}
            />
        </StatsPanel>
    );
}

function DetalleLegajos({
    detalle,
    intervalos,
}: {
    detalle: Disponible;
    intervalos: EstadisticasData['intervalos'];
}) {
    const { kpis, evolucion } = detalle;

    return (
        <>
            <Kpis
                items={[
                    ['Legajos', kpis.total, 'blue'],
                    ['Abiertos', kpis.abiertos, 'blue'],
                    ['Cerrados', kpis.cerrados, 'green'],
                    ['Aperturas', kpis.aperturas ?? 0, 'neutral'],
                ]}
            />
            <div className="grid gap-4 lg:grid-cols-2">
                <StatsPanel
                    title={
                        detalle.tema === 'medidas_abrigo'
                            ? 'Por ubicación'
                            : 'Por subproblemática'
                    }
                >
                    <GraficoBarrasApiladas
                        titulo={`${detalle.titulo} por subproblemática`}
                        items={detalle.desglose ?? []}
                    />
                </StatsPanel>
                <Evolucion
                    titulo={`Evolución de ${detalle.titulo}`}
                    intervalos={intervalos}
                    series={[
                        {
                            label: 'Aperturas',
                            values: evolucion.aperturas ?? [],
                            color: BI_COLORES.azul,
                        },
                        {
                            label: 'Cierres',
                            values: evolucion.cierres ?? [],
                            color: BI_COLORES.verde,
                        },
                    ]}
                />
                <StatsPanel title="Por edad">
                    <GraficoBarrasApiladas
                        titulo={`${detalle.titulo} por edad`}
                        items={detalle.edades ?? []}
                    />
                </StatsPanel>
                <StatsPanel title="Por género">
                    <GraficoBarras
                        titulo={`${detalle.titulo} por género`}
                        items={detalle.generos ?? []}
                    />
                </StatsPanel>
                <StatsPanel title="Por barrio">
                    <GraficoBarras
                        titulo={`${detalle.titulo} por barrio`}
                        items={detalle.barrios ?? []}
                    />
                </StatsPanel>
                {detalle.profesionales && (
                    <StatsPanel title="Por profesional a cargo">
                        <GraficoBarras
                            titulo={`${detalle.titulo} por profesional a cargo`}
                            items={detalle.profesionales}
                        />
                    </StatsPanel>
                )}
            </div>
        </>
    );
}

function DetalleIntervenciones({
    detalle,
    intervalos,
}: {
    detalle: Disponible;
    intervalos: EstadisticasData['intervalos'];
}) {
    const { kpis, evolucion } = detalle;

    return (
        <>
            <Kpis
                items={[
                    ['Intervenciones', kpis.total, 'blue'],
                    ['Legajos alcanzados', kpis.legajos ?? 0, 'neutral'],
                    ['En legajos abiertos', kpis.abiertos, 'blue'],
                    ['En legajos cerrados', kpis.cerrados, 'green'],
                ]}
            />
            <div className="grid gap-4 lg:grid-cols-2">
                <Evolucion
                    titulo={`Evolución de ${detalle.titulo}`}
                    intervalos={intervalos}
                    series={[
                        {
                            label: 'Intervenciones',
                            values: evolucion.intervenciones ?? [],
                            color: BI_COLORES.azul,
                        },
                    ]}
                />
                {detalle.tipos && (
                    <StatsPanel title="Por tipo">
                        <GraficoBarras
                            titulo={`${detalle.titulo} por tipo de intervención`}
                            items={detalle.tipos}
                        />
                    </StatsPanel>
                )}
                {detalle.problematicas && (
                    <StatsPanel title="Por problemática">
                        <GraficoBarrasApiladas
                            titulo={`${detalle.titulo} por problemática`}
                            items={detalle.problematicas}
                        />
                    </StatsPanel>
                )}
                {detalle.barrios && (
                    <StatsPanel title="Por barrio">
                        <GraficoBarras
                            titulo={`${detalle.titulo} por barrio`}
                            items={detalle.barrios}
                        />
                    </StatsPanel>
                )}
                {detalle.profesionales && (
                    <StatsPanel title="Por profesional">
                        <GraficoBarras
                            titulo={`${detalle.titulo} por profesional`}
                            items={detalle.profesionales}
                        />
                    </StatsPanel>
                )}
            </div>
        </>
    );
}
