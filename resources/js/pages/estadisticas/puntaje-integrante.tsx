import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';

import {
    BI_COLORES,
    GraficoTendencia,
} from '@/components/estadisticas-graficos';
import {
    FilaIndicadores,
    Indicador,
} from '@/components/estadisticas-indicadores';
import { variacion } from '@/components/estadisticas-kpi';
import { StatsPage, StatsPanel } from '@/components/estadisticas-panel';
import EstadisticasShell from '@/components/estadisticas-shell';
import type { EstadisticasModulo } from '@/components/estadisticas-shell';
import type { Intervalo } from '@/components/estadisticas-types';
import {
    conSigno,
    etiquetaRol,
    SelectorPeriodoPuntaje,
} from '@/components/puntaje-periodo';
import type { PeriodoPuntaje } from '@/components/puntaje-periodo';
import { UserAvatar } from '@/components/user-avatar';
import estadisticas from '@/routes/estadisticas';

type Concepto = {
    evento: string;
    concepto: string;
    cantidad: number;
    puntos: number;
};

type Movimiento = {
    id: number;
    fecha: string | null;
    concepto: string;
    descripcion: string;
    puntos: number;
    legajo: { numero: string; url: string } | null;
};

type Props = {
    integrante: {
        nombre: string;
        avatar: string | null;
        profesion: string | null;
        rol: string | null;
        posicion: number;
        participantes: number;
    };
    periodo: PeriodoPuntaje;
    resumen: {
        total: number;
        sumados: number;
        restados: number;
        anterior: number;
        movimientos: number;
        historico: number;
        promedioEquipo: number;
    };
    conceptos: Concepto[];
    evolucion: { intervalos: Intervalo[]; puntos: number[] };
    ultimos: Movimiento[];
    reglas: { concepto: string; puntos: string }[];
    urlVolver: string;
    modulosDisponibles: EstadisticasModulo[];
};

const fecha = new Intl.DateTimeFormat('es-AR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
});

function TablaConceptos({
    titulo,
    filas,
}: {
    titulo: string;
    filas: Concepto[];
}) {
    return (
        <table className="w-full text-sm">
            <caption className="pb-1 text-left text-xs font-medium text-[var(--bi-muted)]">
                {titulo}
            </caption>
            <tbody className="divide-y divide-[var(--bi-line)]">
                {filas.map((fila) => (
                    <tr key={fila.evento}>
                        <td className="py-2 pr-2 text-[var(--bi-ink)]">
                            {fila.concepto}
                        </td>
                        <td className="py-2 pl-3 text-right text-[var(--bi-muted)] tabular-nums">
                            {fila.cantidad}
                        </td>
                        <td className="w-14 py-2 pl-3 text-right font-semibold text-[var(--bi-ink)] tabular-nums">
                            {conSigno(fila.puntos)}
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

export default function PuntajeIntegrante({
    integrante,
    periodo,
    resumen,
    conceptos,
    evolucion,
    ultimos,
    reglas,
    urlVolver,
    modulosDisponibles,
}: Props) {
    const diferenciaPromedio = resumen.total - resumen.promedioEquipo;
    const suman = conceptos.filter((fila) => fila.puntos > 0);
    const restan = conceptos.filter((fila) => fila.puntos < 0);
    const urlPara = (valor: PeriodoPuntaje['periodo'], dia?: string) =>
        `${window.location.pathname}?${new URLSearchParams({
            periodo: valor,
            ...(dia ? { fecha: dia } : {}),
        }).toString()}`;

    return (
        <>
            <Head title={`Puntaje · ${integrante.nombre}`} />
            <EstadisticasShell
                active="ranking"
                title="Puntaje"
                modulosDisponibles={modulosDisponibles}
            >
                <StatsPage>
                    <Link
                        href={urlVolver || estadisticas.ranking.url()}
                        className="inline-flex min-h-11 items-center gap-1.5 self-start text-sm text-[var(--bi-muted)] hover:text-[var(--bi-ink)] sm:min-h-0"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Volver a Puntaje
                    </Link>

                    <section className="flex flex-wrap items-center gap-4">
                        <UserAvatar
                            name={integrante.nombre}
                            src={integrante.avatar}
                            className="size-11"
                            fallbackClassName="bg-[var(--bi-blue-soft)] text-sm font-semibold text-[var(--bi-blue)]"
                        />
                        <div className="min-w-0 flex-1">
                            <h2 className="text-lg font-semibold break-words text-[var(--bi-ink)]">
                                {integrante.nombre}
                            </h2>
                            <p className="mt-0.5 text-sm text-[var(--bi-muted)]">
                                {etiquetaRol(integrante.rol)}
                                {integrante.profesion
                                    ? ` · ${integrante.profesion}`
                                    : ''}
                            </p>
                        </div>
                        <p className="text-sm text-[var(--bi-muted)]">
                            Puesto{' '}
                            <strong className="font-semibold text-[var(--bi-ink)]">
                                {integrante.posicion}
                            </strong>{' '}
                            de {integrante.participantes}
                        </p>
                    </section>

                    <SelectorPeriodoPuntaje
                        periodo={periodo}
                        urlPara={urlPara}
                    />

                    <FilaIndicadores
                        etiqueta={`Puntaje de ${periodo.etiqueta}`}
                        columnas={4}
                    >
                        <Indicador
                            label="Puntos del período"
                            value={resumen.total}
                            delta={variacion(resumen.total, resumen.anterior)}
                            deltaLabel="vs. período anterior"
                            detail={`${resumen.historico.toLocaleString('es-AR')} en total`}
                        />
                        <Indicador
                            label="Sumados"
                            value={conSigno(resumen.sumados)}
                            detail={`${resumen.movimientos} movimientos`}
                        />
                        <Indicador
                            label="Restados"
                            value={conSigno(resumen.restados)}
                        />
                        <Indicador
                            label="Promedio del equipo"
                            value={resumen.promedioEquipo}
                            detail={
                                diferenciaPromedio === 0
                                    ? 'Igual al promedio'
                                    : `${conSigno(diferenciaPromedio)} respecto del promedio`
                            }
                        />
                    </FilaIndicadores>

                    <StatsPanel title="Evolución mensual">
                        <GraficoTendencia
                            titulo="Puntos por mes"
                            intervalos={evolucion.intervalos}
                            series={[
                                {
                                    label: 'Puntos',
                                    values: evolucion.puntos,
                                    color: BI_COLORES.azul,
                                },
                            ]}
                            alto={260}
                        />
                    </StatsPanel>

                    <div className="grid min-w-0 gap-4 lg:grid-cols-2">
                        <StatsPanel title="De dónde salen los puntos">
                            {conceptos.length === 0 ? (
                                <p className="py-8 text-center text-sm text-[var(--bi-muted)]">
                                    Sin movimientos en el período.
                                </p>
                            ) : (
                                <div className="grid gap-4">
                                    {suman.length > 0 && (
                                        <TablaConceptos
                                            titulo="Suman"
                                            filas={suman}
                                        />
                                    )}
                                    {restan.length > 0 && (
                                        <TablaConceptos
                                            titulo="Restan"
                                            filas={restan}
                                        />
                                    )}
                                </div>
                            )}
                        </StatsPanel>

                        <StatsPanel title="Movimientos del período">
                            {ultimos.length === 0 ? (
                                <p className="py-8 text-center text-sm text-[var(--bi-muted)]">
                                    Sin movimientos en el período.
                                </p>
                            ) : (
                                <ul className="divide-y divide-[var(--bi-line)]">
                                    {ultimos.map((movimiento) => (
                                        <li
                                            key={movimiento.id}
                                            className="flex items-start gap-3 py-3"
                                        >
                                            <div className="min-w-0 flex-1">
                                                <p className="text-sm font-medium text-[var(--bi-ink)]">
                                                    {movimiento.concepto}
                                                </p>
                                                <p className="mt-0.5 text-xs text-[var(--bi-muted)]">
                                                    {movimiento.fecha
                                                        ? fecha.format(
                                                              new Date(
                                                                  movimiento.fecha,
                                                              ),
                                                          )
                                                        : 'Sin fecha'}
                                                    {movimiento.legajo && (
                                                        <>
                                                            {' · '}
                                                            <Link
                                                                href={
                                                                    movimiento
                                                                        .legajo
                                                                        .url
                                                                }
                                                                className="font-medium text-[var(--bi-blue)] underline-offset-2 hover:underline"
                                                            >
                                                                {
                                                                    movimiento
                                                                        .legajo
                                                                        .numero
                                                                }
                                                            </Link>
                                                        </>
                                                    )}
                                                </p>
                                            </div>
                                            <strong
                                                className={`shrink-0 text-sm tabular-nums ${movimiento.puntos < 0 ? 'text-[#B42318]' : 'text-[var(--bi-ink)]'}`}
                                            >
                                                {conSigno(movimiento.puntos)}
                                            </strong>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </StatsPanel>
                    </div>

                    <StatsPanel title="Cómo se calcula">
                        <dl className="grid gap-x-8 text-sm sm:grid-cols-2">
                            {reglas.map((regla) => (
                                <div
                                    key={regla.concepto}
                                    className="flex items-baseline justify-between gap-3 border-b border-[var(--bi-line)] py-2"
                                >
                                    <dt className="text-[var(--bi-ink)]">
                                        {regla.concepto}
                                    </dt>
                                    <dd className="shrink-0 font-semibold text-[var(--bi-ink)] tabular-nums">
                                        {regla.puntos}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </StatsPanel>
                </StatsPage>
            </EstadisticasShell>
        </>
    );
}
