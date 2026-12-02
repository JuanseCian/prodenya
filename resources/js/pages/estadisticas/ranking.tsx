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

const podiumStyles = [
    'border-[#D7B657] bg-[#FFF9E8] dark:border-[#8F7731] dark:bg-[#3C3520]',
    'border-[#B9C4CC] bg-[#F6F9FA] dark:border-[#65737D] dark:bg-[#273238]',
    'border-[#C78D64] bg-[#FFF5EE] dark:border-[#885F43] dark:bg-[#382A23]',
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
                    <div className="stats-glass flex items-start gap-3 px-4 py-3 text-sm text-muted-foreground">
                        <Trophy
                            className="mt-0.5 size-5 shrink-0 text-[#C5982E]"
                            aria-hidden="true"
                        />
                        <p>
                            <strong className="text-foreground">
                                {participantes}
                            </strong>{' '}
                            participantes activos · puntaje acumulado desde la
                            implementación, construido con movimientos
                            auditables de tareas, intervenciones y actas.
                        </p>
                    </div>

                    {ranking.length === 0 ? (
                        <div className="stats-glass border-dashed px-6 py-20 text-center text-sm text-muted-foreground">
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
                                            className={`rounded-2xl border p-5 ${podiumStyles[index]}`}
                                        >
                                            <div className="flex items-center justify-between">
                                                <span className="text-xs font-bold tracking-[0.13em] text-[#697586] uppercase dark:text-[#AFC2CC]">
                                                    Puesto {item.posicion}
                                                </span>
                                                <Icon className="size-5 text-[#B88928]" />
                                            </div>
                                            <div className="mt-5 flex items-center gap-3">
                                                <UserAvatar
                                                    name={item.nombre}
                                                    src={item.avatar}
                                                    className="size-12 bg-[#173247]"
                                                    fallbackClassName="bg-[#173247] text-sm text-white dark:bg-[#CDE8D6] dark:text-[#173247]"
                                                />
                                                <div className="min-w-0">
                                                    <h3 className="truncate font-semibold text-foreground">
                                                        {item.nombre}
                                                    </h3>
                                                    <p className="mt-1 text-xs text-muted-foreground">
                                                        {etiquetaRol(item.rol)}
                                                    </p>
                                                </div>
                                            </div>
                                            <p className="mt-6 text-3xl font-bold tracking-tight text-foreground">
                                                {item.puntos}{' '}
                                                <span className="text-sm font-semibold text-muted-foreground">
                                                    puntos
                                                </span>
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {item.movimientos} movimientos
                                                registrados
                                            </p>
                                        </article>
                                    );
                                })}
                            </section>

                            {restantes.length > 0 && (
                                <section
                                    className="stats-glass overflow-hidden"
                                    aria-label="Resto del ranking"
                                >
                                    <div className="border-b border-border px-5 py-4">
                                        <h2 className="font-semibold text-foreground">
                                            Resto del equipo
                                        </h2>
                                    </div>
                                    <div className="divide-y divide-border">
                                        {restantes.map((item) => (
                                            <div
                                                key={item.nombre}
                                                className="flex items-center gap-3 px-5 py-4"
                                            >
                                                <span className="w-8 text-center text-sm font-bold text-muted-foreground">
                                                    {item.posicion}
                                                </span>
                                                <UserAvatar
                                                    name={item.nombre}
                                                    src={item.avatar}
                                                    className="size-9"
                                                    fallbackClassName="bg-[#EAF2ED] text-xs text-[#39795B] dark:bg-[#2A4440] dark:text-[#A9D6B9]"
                                                />
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate text-sm font-semibold text-foreground">
                                                        {item.nombre}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {etiquetaRol(item.rol)}{' '}
                                                        · {item.movimientos}{' '}
                                                        movimientos
                                                    </p>
                                                </div>
                                                <strong className="text-sm text-foreground">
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
