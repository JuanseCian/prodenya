import { Head } from '@inertiajs/react';
import { Crown, Medal, Trophy } from 'lucide-react';

import { StatsPage } from '@/components/estadisticas-panel';
import EstadisticasShell from '@/components/estadisticas-shell';
import type { EstadisticasModulo } from '@/components/estadisticas-shell';
import { UserAvatar } from '@/components/user-avatar';

type RankingItem = {
    posicion: number;
    nombre: string;
    avatar: string | null;
    profesion: string | null;
    rol: string | null;
    puntos: number;
    movimientos: number;
};

type Props = {
    ranking: RankingItem[];
    participantes: number;
    modulosDisponibles: EstadisticasModulo[];
};

/** Oro, plata y bronce en el borde superior de cada tarjeta del podio. */
const podiumStyles = [
    'border-t-[#D7B657]',
    'border-t-[#B9C4CC]',
    'border-t-[#C78D64]',
];

const podiumIcons = [Crown, Medal, Medal];

function etiquetaRol(rol: string | null): string {
    return rol ? rol.charAt(0).toUpperCase() + rol.slice(1) : 'Equipo';
}

export default function Ranking({
    ranking,
    participantes,
    modulosDisponibles,
}: Props) {
    const podium = ranking.slice(0, 3);
    const restantes = ranking.slice(3);

    return (
        <>
            <Head title="Ranking de gestión" />
            <EstadisticasShell
                active="ranking"
                title="Ranking de gestión"
                modulosDisponibles={modulosDisponibles}
            >
                <StatsPage>
                    <div className="stats-card flex items-start gap-3 px-5 py-4 text-sm text-[var(--bi-muted)]">
                        <Trophy
                            className="mt-0.5 size-5 shrink-0 text-[#C5982E]"
                            aria-hidden="true"
                        />
                        <p>
                            <strong className="text-[var(--bi-ink)]">
                                {participantes}
                            </strong>{' '}
                            participantes activos · puntaje acumulado desde la
                            implementación, construido con movimientos
                            auditables de tareas, intervenciones y actas.
                        </p>
                    </div>

                    {ranking.length === 0 ? (
                        <div className="stats-card px-6 py-20 text-center text-sm text-[var(--bi-muted)]">
                            Todavía no hay usuarios operativos para mostrar.
                        </div>
                    ) : (
                        <>
                            <section
                                className="grid gap-4 md:grid-cols-3"
                                aria-label="Podio del ranking"
                            >
                                {podium.map((item, index) => {
                                    const Icon = podiumIcons[index];

                                    return (
                                        <article
                                            key={item.nombre}
                                            className={`stats-card border-t-4 p-6 ${podiumStyles[index]}`}
                                        >
                                            <div className="flex items-center justify-between">
                                                <span className="text-xs font-bold tracking-[0.13em] text-[var(--bi-muted)] uppercase">
                                                    Puesto {item.posicion}
                                                </span>
                                                <Icon className="size-5 text-[#B88928]" />
                                            </div>
                                            <div className="mt-5 flex items-center gap-3">
                                                <UserAvatar
                                                    name={item.nombre}
                                                    src={item.avatar}
                                                    className="size-12"
                                                    fallbackClassName="bg-[var(--bi-blue-soft)] text-sm font-bold text-[var(--bi-blue)]"
                                                />
                                                <div className="min-w-0">
                                                    <h3 className="truncate font-semibold text-[var(--bi-ink)]">
                                                        {item.nombre}
                                                    </h3>
                                                    <p className="mt-1 text-xs text-[var(--bi-muted)]">
                                                        {etiquetaRol(item.rol)}
                                                    </p>
                                                </div>
                                            </div>
                                            <p className="mt-6 text-3xl font-bold tracking-tight text-[var(--bi-ink)]">
                                                {item.puntos}{' '}
                                                <span className="text-sm font-semibold text-[var(--bi-muted)]">
                                                    puntos
                                                </span>
                                            </p>
                                            <p className="mt-1 text-xs text-[var(--bi-muted)]">
                                                {item.movimientos} movimientos
                                                registrados
                                            </p>
                                        </article>
                                    );
                                })}
                            </section>

                            {restantes.length > 0 && (
                                <section
                                    className="stats-card overflow-hidden"
                                    aria-label="Resto del ranking"
                                >
                                    <div className="border-b border-[var(--bi-line)] px-5 py-4">
                                        <h2 className="text-[0.95rem] font-bold">
                                            Resto del equipo
                                        </h2>
                                    </div>
                                    <div className="divide-y divide-[var(--bi-line)]">
                                        {restantes.map((item) => (
                                            <div
                                                key={item.nombre}
                                                className="flex items-center gap-3 px-5 py-4"
                                            >
                                                <span className="w-8 text-center text-sm font-bold text-[var(--bi-muted)]">
                                                    {item.posicion}
                                                </span>
                                                <UserAvatar
                                                    name={item.nombre}
                                                    src={item.avatar}
                                                    className="size-9"
                                                    fallbackClassName="bg-[var(--bi-blue-soft)] text-xs font-bold text-[var(--bi-blue)]"
                                                />
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate text-sm font-semibold text-[var(--bi-ink)]">
                                                        {item.nombre}
                                                    </p>
                                                    <p className="text-xs text-[var(--bi-muted)]">
                                                        {etiquetaRol(item.rol)}{' '}
                                                        · {item.movimientos}{' '}
                                                        movimientos
                                                    </p>
                                                </div>
                                                <strong className="text-sm text-[var(--bi-ink)]">
                                                    {item.puntos} pts.
                                                </strong>
                                            </div>
                                        ))}
                                    </div>
                                </section>
                            )}
                        </>
                    )}
                </StatsPage>
            </EstadisticasShell>
        </>
    );
}
