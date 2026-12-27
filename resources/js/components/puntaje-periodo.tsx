import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';

export type PeriodoPuntaje = {
    periodo: 'mes' | 'trimestre' | 'anio';
    fecha: string;
    etiqueta: string;
    anterior: string;
    siguiente: string | null;
};

const OPCIONES: { valor: PeriodoPuntaje['periodo']; label: string }[] = [
    { valor: 'mes', label: 'Mes' },
    { valor: 'trimestre', label: 'Trimestre' },
    { valor: 'anio', label: 'Año' },
];

/**
 * Elige mes, trimestre o año, y navega al período anterior o siguiente.
 * `urlPara` arma la dirección de la página con el período pedido.
 */
export function SelectorPeriodoPuntaje({
    periodo,
    urlPara,
}: {
    periodo: PeriodoPuntaje;
    urlPara: (periodo: PeriodoPuntaje['periodo'], fecha?: string) => string;
}) {
    const flecha =
        'grid size-11 place-items-center rounded-md text-[var(--bi-muted)] transition hover:bg-[var(--bi-body)] hover:text-[var(--bi-ink)] sm:size-8';

    return (
        <div className="flex flex-wrap items-center gap-2">
            <div
                role="group"
                aria-label="Período"
                className="inline-flex rounded-md border border-[var(--bi-line)] bg-[var(--bi-card)] p-0.5"
            >
                {OPCIONES.map((opcion) => (
                    <Link
                        key={opcion.valor}
                        href={urlPara(opcion.valor, periodo.fecha)}
                        preserveScroll
                        aria-current={
                            periodo.periodo === opcion.valor
                                ? 'true'
                                : undefined
                        }
                        className={`inline-flex min-h-10 items-center rounded px-3 text-sm transition sm:min-h-8 ${
                            periodo.periodo === opcion.valor
                                ? 'bg-[var(--bi-blue-soft)] font-semibold text-[var(--bi-blue)]'
                                : 'text-[var(--bi-muted)] hover:text-[var(--bi-ink)]'
                        }`}
                    >
                        {opcion.label}
                    </Link>
                ))}
            </div>

            <div className="flex items-center">
                <Link
                    href={urlPara(periodo.periodo, periodo.anterior)}
                    preserveScroll
                    aria-label="Período anterior"
                    className={flecha}
                >
                    <ChevronLeft size={16} aria-hidden="true" />
                </Link>
                <span className="min-w-32 text-center text-sm font-medium text-[var(--bi-ink)]">
                    {periodo.etiqueta}
                </span>
                {periodo.siguiente ? (
                    <Link
                        href={urlPara(periodo.periodo, periodo.siguiente)}
                        preserveScroll
                        aria-label="Período siguiente"
                        className={flecha}
                    >
                        <ChevronRight size={16} aria-hidden="true" />
                    </Link>
                ) : (
                    <span
                        aria-hidden="true"
                        className={`${flecha} opacity-30 hover:bg-transparent`}
                    >
                        <ChevronRight size={16} />
                    </span>
                )}
            </div>
        </div>
    );
}

export function conSigno(puntos: number): string {
    return puntos > 0
        ? `+${puntos}`
        : puntos < 0
          ? `−${Math.abs(puntos)}`
          : '0';
}

export function etiquetaRol(rol: string | null): string {
    return rol ? rol.charAt(0).toUpperCase() + rol.slice(1) : 'Equipo';
}
