import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { StatsPage, StatsPanel } from '@/components/estadisticas-panel';
import EstadisticasShell from '@/components/estadisticas-shell';
import type { EstadisticasModulo } from '@/components/estadisticas-shell';
import {
    conSigno,
    etiquetaRol,
    SelectorPeriodoPuntaje,
} from '@/components/puntaje-periodo';
import type { PeriodoPuntaje } from '@/components/puntaje-periodo';
import estadisticas from '@/routes/estadisticas';

type RankingItem = {
    id: number;
    posicion: number;
    nombre: string;
    avatar: string | null;
    rol: string | null;
    puntos: number;
    sumados: number;
    restados: number;
    anterior: number;
    url: string;
};

type RechazoPendiente = {
    id: number;
    legajo: string | null;
    url: string | null;
    destinatario: string | null;
    motivo: string | null;
    fecha: string | null;
    urlValorar: string;
};

type Props = {
    ranking: RankingItem[];
    periodo: PeriodoPuntaje;
    rechazosPendientes: RechazoPendiente[];
    reglas: { concepto: string; puntos: string }[];
    modulosDisponibles: EstadisticasModulo[];
};

const fecha = new Intl.DateTimeFormat('es-AR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
});

function Variacion({ actual, anterior }: { actual: number; anterior: number }) {
    const diferencia = actual - anterior;

    return (
        <span
            className={
                diferencia > 0
                    ? 'text-[#2F6B4F]'
                    : diferencia < 0
                      ? 'text-[#B42318]'
                      : 'text-[var(--bi-muted)]'
            }
            title={`Período anterior: ${anterior}`}
        >
            {diferencia === 0 ? '=' : conSigno(diferencia)}
            <span className="sr-only"> respecto del período anterior</span>
        </span>
    );
}

function RechazosParaRevisar({ items }: { items: RechazoPendiente[] }) {
    const [enviando, setEnviando] = useState<number | null>(null);

    const valorar = (
        item: RechazoPendiente,
        valoracion: 'valido' | 'invalido',
    ) =>
        router.patch(
            item.urlValorar,
            { valoracion },
            {
                preserveScroll: true,
                onStart: () => setEnviando(item.id),
                onFinish: () => setEnviando(null),
            },
        );

    return (
        <StatsPanel
            title="Rechazos para revisar"
            description="Rechazos con motivo «Otro»: no suman ni restan hasta que se valoran."
        >
            <ul className="divide-y divide-[var(--bi-line)]">
                {items.map((item) => (
                    <li
                        key={item.id}
                        className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center"
                    >
                        <div className="min-w-0 flex-1 text-sm">
                            <p className="text-[var(--bi-ink)]">
                                {item.destinatario ?? 'Sin datos'}
                                {item.legajo && item.url && (
                                    <>
                                        {' · '}
                                        <Link
                                            href={item.url}
                                            className="font-medium text-[var(--bi-blue)] underline-offset-2 hover:underline"
                                        >
                                            {item.legajo}
                                        </Link>
                                    </>
                                )}
                                {item.fecha && (
                                    <span className="text-[var(--bi-muted)]">
                                        {' · '}
                                        {fecha.format(new Date(item.fecha))}
                                    </span>
                                )}
                            </p>
                            <p className="mt-0.5 text-[var(--bi-muted)]">
                                {item.motivo}
                            </p>
                        </div>
                        <div className="flex gap-2">
                            {(['valido', 'invalido'] as const).map((opcion) => (
                                <button
                                    key={opcion}
                                    type="button"
                                    disabled={enviando === item.id}
                                    onClick={() => valorar(item, opcion)}
                                    className="inline-flex min-h-11 items-center rounded-md border border-[var(--bi-line)] px-3 text-sm font-medium text-[var(--bi-ink)] transition hover:bg-[var(--bi-body)] disabled:opacity-60 sm:min-h-8"
                                >
                                    {opcion === 'valido'
                                        ? 'Válido'
                                        : 'No válido'}
                                </button>
                            ))}
                        </div>
                    </li>
                ))}
            </ul>
        </StatsPanel>
    );
}

export default function Ranking({
    ranking,
    periodo,
    rechazosPendientes,
    reglas,
    modulosDisponibles,
}: Props) {
    const urlPara = (valor: PeriodoPuntaje['periodo'], dia?: string) =>
        estadisticas.ranking.url({
            query: { periodo: valor, ...(dia ? { fecha: dia } : {}) },
        });

    return (
        <>
            <Head title="Puntaje" />
            <EstadisticasShell
                active="ranking"
                title="Puntaje"
                modulosDisponibles={modulosDisponibles}
            >
                <StatsPage>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <SelectorPeriodoPuntaje
                            periodo={periodo}
                            urlPara={urlPara}
                        />
                        <a
                            href="#como-se-calcula"
                            className="text-sm text-[var(--bi-muted)] underline-offset-4 hover:text-[var(--bi-ink)] hover:underline"
                        >
                            Cómo se calcula
                        </a>
                    </div>

                    {rechazosPendientes.length > 0 && (
                        <RechazosParaRevisar items={rechazosPendientes} />
                    )}

                    {ranking.length === 0 ? (
                        <p className="stats-card px-6 py-16 text-center text-sm text-[var(--bi-muted)]">
                            No hay integrantes para mostrar.
                        </p>
                    ) : (
                        <section
                            className="stats-card overflow-hidden"
                            aria-label={`Puntaje de ${periodo.etiqueta}`}
                        >
                            <table className="w-full text-sm max-sm:hidden">
                                <thead>
                                    <tr className="border-b border-[var(--bi-line)] text-left text-xs text-[var(--bi-muted)]">
                                        <th className="w-12 px-4 py-2.5 font-medium">
                                            #
                                        </th>
                                        <th className="px-4 py-2.5 font-medium">
                                            Persona
                                        </th>
                                        <th className="px-4 py-2.5 font-medium">
                                            Rol
                                        </th>
                                        <th className="px-4 py-2.5 text-right font-medium">
                                            Puntos
                                        </th>
                                        <th className="px-4 py-2.5 text-right font-medium">
                                            Sumados
                                        </th>
                                        <th className="px-4 py-2.5 text-right font-medium">
                                            Restados
                                        </th>
                                        <th className="px-4 py-2.5 text-right font-medium">
                                            vs. anterior
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-[var(--bi-line)]">
                                    {ranking.map((item) => (
                                        <tr
                                            key={item.id}
                                            className="transition hover:bg-[var(--bi-body)]"
                                        >
                                            <td className="px-4 py-3 text-[var(--bi-muted)] tabular-nums">
                                                {item.posicion}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Link
                                                    href={item.url}
                                                    className="font-medium text-[var(--bi-ink)] underline-offset-4 hover:underline"
                                                >
                                                    {item.nombre}
                                                </Link>
                                            </td>
                                            <td className="px-4 py-3 text-[var(--bi-muted)]">
                                                {etiquetaRol(item.rol)}
                                            </td>
                                            <td className="px-4 py-3 text-right font-semibold text-[var(--bi-ink)] tabular-nums">
                                                {item.puntos}
                                            </td>
                                            <td className="px-4 py-3 text-right text-[var(--bi-muted)] tabular-nums">
                                                {conSigno(item.sumados)}
                                            </td>
                                            <td className="px-4 py-3 text-right text-[var(--bi-muted)] tabular-nums">
                                                {conSigno(item.restados)}
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">
                                                <Variacion
                                                    actual={item.puntos}
                                                    anterior={item.anterior}
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>

                            <ul className="divide-y divide-[var(--bi-line)] sm:hidden">
                                {ranking.map((item) => (
                                    <li key={item.id}>
                                        <Link
                                            href={item.url}
                                            className="flex min-h-14 items-center gap-3 px-4 py-3"
                                        >
                                            <span className="w-6 text-sm text-[var(--bi-muted)] tabular-nums">
                                                {item.posicion}
                                            </span>
                                            <span className="min-w-0 flex-1">
                                                <span className="block truncate text-sm font-medium text-[var(--bi-ink)]">
                                                    {item.nombre}
                                                </span>
                                                <span className="block text-xs text-[var(--bi-muted)] tabular-nums">
                                                    {etiquetaRol(item.rol)} ·{' '}
                                                    {conSigno(item.sumados)} /{' '}
                                                    {conSigno(item.restados)}
                                                </span>
                                            </span>
                                            <span className="text-right text-sm tabular-nums">
                                                <strong className="block font-semibold text-[var(--bi-ink)]">
                                                    {item.puntos}
                                                </strong>
                                                <span className="text-xs">
                                                    <Variacion
                                                        actual={item.puntos}
                                                        anterior={item.anterior}
                                                    />
                                                </span>
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}

                    <section id="como-se-calcula" className="scroll-mt-20">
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
                    </section>
                </StatsPage>
            </EstadisticasShell>
        </>
    );
}
