import { Link, usePage } from '@inertiajs/react';
import {
    CalendarDays,
    CalendarRange,
    ClipboardCheck,
    FileSpreadsheet,
    FolderOpen,
    HeartPulse,
    LayoutDashboard,
    LogOut,
    Menu,
    Moon,
    PanelLeftClose,
    PanelLeftOpen,
    Printer,
    SlidersHorizontal,
    Sun,
    TriangleAlert,
    Trophy,
    X,
} from 'lucide-react';
import { useState } from 'react';
import '@fontsource-variable/inter';

import type { ReactNode } from 'react';

import {
    FiltrosActivos,
    PanelFiltros,
} from '@/components/estadisticas-filtros';
import type {
    DatosFiltros,
    FiltroCampo,
} from '@/components/estadisticas-filtros';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useAppearance } from '@/hooks/use-appearance';
import { estadisticas as estadisticasRoute } from '@/routes';
import estadisticas from '@/routes/estadisticas';

export type EstadisticasModulo =
    | 'resumen'
    | 'legajos'
    | 'problematicas'
    | 'intervenciones'
    | 'tareas'
    | 'agenda'
    | 'ranking';

const modulos: Array<{
    key: EstadisticasModulo;
    label: string;
    href: string;
    icon: typeof LayoutDashboard;
}> = [
    {
        key: 'resumen',
        label: 'Resumen',
        href: estadisticasRoute().url,
        icon: LayoutDashboard,
    },
    {
        key: 'legajos',
        label: 'Legajos',
        href: estadisticas.legajos.url(),
        icon: FolderOpen,
    },
    {
        key: 'problematicas',
        label: 'Problemáticas',
        href: estadisticas.problematicas.url(),
        icon: TriangleAlert,
    },
    {
        key: 'intervenciones',
        label: 'Intervenciones',
        href: estadisticas.intervenciones.url(),
        icon: HeartPulse,
    },
    {
        key: 'tareas',
        label: 'Tareas',
        href: estadisticas.tareas.url(),
        icon: ClipboardCheck,
    },
    {
        key: 'agenda',
        label: 'Agenda',
        href: estadisticas.agenda.url(),
        icon: CalendarDays,
    },
    {
        key: 'ranking',
        label: 'Ranking de gestión',
        href: estadisticas.ranking.url(),
        icon: Trophy,
    },
];

const CLAVE_SIDEBAR = 'prodenya.estadisticas.sidebar';
const CLAVE_FILTROS = 'prodenya.estadisticas.filtros';

const leer = (clave: string, defecto: boolean): boolean => {
    if (typeof window === 'undefined') {
        return defecto;
    }

    try {
        const valor = window.localStorage.getItem(clave);

        return valor === null ? defecto : valor === '1';
    } catch {
        return defecto;
    }
};

const guardar = (clave: string, valor: boolean): void => {
    try {
        window.localStorage.setItem(clave, valor ? '1' : '0');
    } catch {
        // Sin almacenamiento local, la preferencia dura solo la sesión.
    }
};

/**
 * Estructura del panel de estadísticas, con el mismo lenguaje visual que el de Comunidad:
 * sidebar clara con íconos en círculo, encabezado con ruta y acciones, y panel de filtros a la derecha.
 */
export default function EstadisticasShell({
    active,
    title,
    periodo,
    modulosDisponibles,
    filtros,
    children,
}: {
    active: EstadisticasModulo;
    title: string;
    periodo?: string;
    modulosDisponibles?: EstadisticasModulo[];
    /** Datos y campos del panel de filtros; las páginas sin filtros (Ranking) lo omiten. */
    filtros?: { datos: DatosFiltros; campos: FiltroCampo[] };
    children: ReactNode;
}) {
    const { url } = usePage();
    const queryString = url.includes('?') ? url.slice(url.indexOf('?')) : '';
    const [colapsada, setColapsada] = useState(() =>
        leer(CLAVE_SIDEBAR, false),
    );
    const [menuMovil, setMenuMovil] = useState(false);
    const [panelFiltros, setPanelFiltros] = useState(() =>
        leer(CLAVE_FILTROS, true),
    );
    const [hojaFiltros, setHojaFiltros] = useState(false);
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const oscuro = resolvedAppearance === 'dark';

    const visibles = modulos.filter(
        (modulo) =>
            !modulosDisponibles || modulosDisponibles.includes(modulo.key),
    );

    const alternarSidebar = (): void => {
        if (window.matchMedia('(min-width: 1024px)').matches) {
            setColapsada((valor) => {
                guardar(CLAVE_SIDEBAR, !valor);

                return !valor;
            });

            return;
        }

        setMenuMovil(true);
    };

    const alternarFiltros = (): void => {
        if (window.matchMedia('(min-width: 1280px)').matches) {
            setPanelFiltros((valor) => {
                guardar(CLAVE_FILTROS, !valor);

                return !valor;
            });

            return;
        }

        setHojaFiltros(true);
    };

    /** Acción de la sidebar con el mismo formato que los módulos: ícono en círculo y texto. */
    const claseAccion = `group flex w-full items-center gap-3 rounded-l-3xl py-1 pl-3.5 text-left text-[0.88rem] font-medium whitespace-nowrap text-[var(--bi-icon)] transition hover:text-[var(--bi-blue)] ml-3`;
    const circuloAccion =
        'grid size-[34px] shrink-0 place-items-center rounded-full bg-[var(--bi-icon-bg)] transition group-hover:bg-[var(--bi-icon-hover)] group-hover:text-[var(--bi-blue)]';
    const textoColapsable = colapsada ? 'lg:hidden' : '';

    return (
        <div className="stats-module-shell min-h-dvh lg:flex">
            <button
                type="button"
                onClick={() => setMenuMovil(true)}
                className="stats-no-print fixed top-3 left-3 z-[45] grid size-11 place-items-center rounded-xl border border-[var(--bi-line)] bg-[var(--bi-sidebar)] text-[var(--bi-icon)] shadow-sm lg:hidden"
                aria-label="Abrir el menú de estadísticas"
            >
                <Menu size={19} />
            </button>
            <div
                className={`stats-no-print fixed inset-0 z-[46] bg-slate-950/40 transition-opacity lg:hidden ${menuMovil ? 'opacity-100' : 'pointer-events-none opacity-0'}`}
                onClick={() => setMenuMovil(false)}
                aria-hidden="true"
            />

            <aside
                className={`stats-no-print fixed inset-y-0 left-0 z-[47] flex w-[260px] flex-col border-r border-[var(--bi-line)] bg-[var(--bi-sidebar)] py-3 transition-[width,transform] duration-300 lg:sticky lg:top-0 lg:z-20 lg:h-dvh lg:shrink-0 lg:translate-x-0 ${colapsada ? 'lg:w-[78px]' : 'lg:w-[260px]'} ${menuMovil ? 'translate-x-0 shadow-2xl' : '-translate-x-full'}`}
                aria-label="Módulos de estadísticas"
            >
                <div
                    className={`mb-3 flex min-h-[50px] items-center gap-2.5 border-b border-[var(--bi-line)] px-4 pb-3 ${colapsada ? 'lg:flex-col lg:px-2' : ''}`}
                >
                    <span className="grid size-10 shrink-0 place-items-center rounded-full border border-sky-200 bg-sky-50 p-1.5 dark:border-sky-900 dark:bg-sky-950">
                        <img
                            src="/assets/img/SN.png"
                            alt=""
                            className="size-full object-contain"
                        />
                    </span>
                    <span className={`min-w-0 ${textoColapsable}`}>
                        <strong className="block text-base font-bold text-[var(--bi-blue)]">
                            PRODENYA
                        </strong>
                        <span className="block text-[0.68rem] font-medium text-[var(--bi-muted)]">
                            Estadísticas
                        </span>
                    </span>
                    <button
                        type="button"
                        onClick={alternarSidebar}
                        className={`hidden size-8 place-items-center rounded-lg text-[var(--bi-muted)] transition hover:bg-[var(--bi-icon-bg)] hover:text-[var(--bi-blue)] lg:grid ${colapsada ? '' : 'ml-auto'}`}
                        aria-label={
                            colapsada ? 'Expandir el menú' : 'Contraer el menú'
                        }
                        title={
                            colapsada ? 'Expandir el menú' : 'Contraer el menú'
                        }
                    >
                        {colapsada ? (
                            <PanelLeftOpen size={17} />
                        ) : (
                            <PanelLeftClose size={17} />
                        )}
                    </button>
                    <button
                        type="button"
                        className="ml-auto grid size-11 place-items-center rounded-md text-[var(--bi-muted)] lg:hidden"
                        onClick={() => setMenuMovil(false)}
                        aria-label="Cerrar el menú de estadísticas"
                    >
                        <X size={18} />
                    </button>
                </div>

                <nav className="flex flex-1 flex-col gap-1 overflow-y-auto">
                    {visibles.map((modulo) => {
                        const Icon = modulo.icon;
                        const activo = active === modulo.key;

                        return (
                            <Link
                                key={modulo.key}
                                href={modulo.href}
                                onClick={() => setMenuMovil(false)}
                                title={colapsada ? modulo.label : undefined}
                                aria-current={activo ? 'page' : undefined}
                                className={`group relative flex items-center gap-3 rounded-l-3xl py-1.5 text-[0.92rem] font-medium whitespace-nowrap transition ${activo ? 'ml-0 bg-[var(--bi-blue-soft)] pl-4 font-semibold text-[var(--bi-blue)]' : 'ml-3 pl-3.5 text-[var(--bi-icon)] hover:text-[var(--bi-blue)]'}`}
                            >
                                {activo && (
                                    <span className="absolute inset-y-1.5 left-0 w-1 rounded-r bg-[var(--bi-blue)]" />
                                )}
                                <span
                                    className={`grid size-[38px] shrink-0 place-items-center rounded-full transition ${activo ? 'bg-[var(--bi-blue)] text-white shadow-[0_4px_12px_rgba(30,112,228,0.3)]' : 'bg-[var(--bi-icon-bg)] text-[var(--bi-icon)] group-hover:bg-[var(--bi-icon-hover)] group-hover:text-[var(--bi-blue)]'}`}
                                >
                                    <Icon
                                        size={18}
                                        strokeWidth={1.8}
                                        aria-hidden="true"
                                    />
                                </span>
                                <span className={textoColapsable}>
                                    {modulo.label}
                                </span>
                            </Link>
                        );
                    })}
                </nav>

                <div
                    className="flex flex-col gap-0.5 border-t border-[var(--bi-line)] pt-3"
                    aria-label="Acciones"
                >
                    {filtros && (
                        <>
                            <button
                                type="button"
                                onClick={alternarFiltros}
                                aria-pressed={panelFiltros}
                                title={colapsada ? 'Filtros' : undefined}
                                className={claseAccion}
                            >
                                <span className={circuloAccion}>
                                    <SlidersHorizontal
                                        size={16}
                                        aria-hidden="true"
                                    />
                                </span>
                                <span className={textoColapsable}>Filtros</span>
                            </button>
                            <a
                                href={`${estadisticas.exportar.url()}${queryString}`}
                                title={
                                    colapsada ? 'Exportar a Excel' : undefined
                                }
                                className={claseAccion}
                            >
                                <span
                                    className={`${circuloAccion} text-emerald-600`}
                                >
                                    <FileSpreadsheet
                                        size={16}
                                        aria-hidden="true"
                                    />
                                </span>
                                <span className={textoColapsable}>
                                    Exportar a Excel
                                </span>
                            </a>
                        </>
                    )}
                    <button
                        type="button"
                        onClick={() => window.print()}
                        title={colapsada ? 'Imprimir' : undefined}
                        className={claseAccion}
                    >
                        <span className={circuloAccion}>
                            <Printer size={16} aria-hidden="true" />
                        </span>
                        <span className={textoColapsable}>Imprimir</span>
                    </button>
                    <button
                        type="button"
                        onClick={() =>
                            updateAppearance(oscuro ? 'light' : 'dark')
                        }
                        title={
                            colapsada
                                ? oscuro
                                    ? 'Modo claro'
                                    : 'Modo oscuro'
                                : undefined
                        }
                        className={claseAccion}
                    >
                        <span className={circuloAccion}>
                            {oscuro ? (
                                <Sun size={16} aria-hidden="true" />
                            ) : (
                                <Moon size={16} aria-hidden="true" />
                            )}
                        </span>
                        <span className={textoColapsable}>
                            {oscuro ? 'Modo claro' : 'Modo oscuro'}
                        </span>
                    </button>

                    <div className="mt-2 px-3">
                        <a
                            href="/"
                            title={colapsada ? 'Volver al inicio' : undefined}
                            className={`flex items-center gap-2 rounded-xl bg-[#A84635]/10 px-3 py-2.5 text-sm font-semibold text-[#A84635] transition hover:bg-[#A84635]/15 dark:text-[#f0a493] ${colapsada ? 'lg:justify-center lg:px-0' : ''}`}
                        >
                            <LogOut size={16} aria-hidden="true" />
                            <span className={textoColapsable}>
                                Volver al inicio
                            </span>
                        </a>
                    </div>
                </div>
            </aside>

            <div className="flex min-w-0 flex-1">
                <main className="min-w-0 flex-1 pb-[calc(6rem+env(safe-area-inset-bottom))] lg:pb-0">
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 pt-4 pl-16 sm:px-6 sm:pt-6 sm:pl-16 lg:px-8 lg:pl-8">
                        <h1 className="min-h-11 content-center text-2xl font-bold tracking-tight text-[var(--bi-ink)]">
                            {title}
                        </h1>
                        {filtros && (
                            <button
                                type="button"
                                onClick={() => setHojaFiltros(true)}
                                className="stats-no-print ml-auto inline-flex min-h-11 items-center gap-2 rounded-xl border border-[var(--bi-line)] bg-[var(--bi-card)] px-3.5 text-sm font-semibold text-[var(--bi-ink)] xl:hidden"
                            >
                                <SlidersHorizontal
                                    size={16}
                                    className="text-[var(--bi-blue)]"
                                    aria-hidden="true"
                                />
                                Filtros
                            </button>
                        )}
                        {periodo && (
                            <span className="inline-flex items-center gap-1.5 rounded-lg border border-[var(--bi-line)] bg-[var(--bi-card)] px-2.5 py-1 text-xs font-semibold text-[var(--bi-ink)]">
                                <CalendarRange
                                    size={13}
                                    className="text-[var(--bi-blue)]"
                                    aria-hidden="true"
                                />
                                {periodo}
                            </span>
                        )}
                    </div>
                    {filtros && (
                        <div className="px-4 pt-4 sm:px-6 lg:px-8 [&:empty]:hidden">
                            <FiltrosActivos datos={filtros.datos} />
                        </div>
                    )}
                    {children}
                </main>

                {filtros && panelFiltros && (
                    <aside
                        className="stats-no-print hidden w-[300px] shrink-0 border-l border-[var(--bi-line)] bg-[var(--bi-sidebar)] xl:sticky xl:top-0 xl:block xl:h-dvh xl:overflow-y-auto"
                        aria-label="Filtros"
                    >
                        <div className="flex items-center justify-between border-b border-[var(--bi-line)] px-5 py-3.5">
                            <h2 className="flex items-center gap-2 text-sm font-bold">
                                <SlidersHorizontal
                                    size={15}
                                    className="text-[var(--bi-blue)]"
                                    aria-hidden="true"
                                />
                                Filtros
                            </h2>
                            <button
                                type="button"
                                onClick={alternarFiltros}
                                className="grid size-9 place-items-center rounded-md text-[var(--bi-muted)] hover:bg-[var(--bi-icon-bg)]"
                                aria-label="Ocultar el panel de filtros"
                            >
                                <X size={15} />
                            </button>
                        </div>
                        <PanelFiltros
                            datos={filtros.datos}
                            campos={filtros.campos}
                        />
                    </aside>
                )}
            </div>

            {filtros && (
                <Sheet open={hojaFiltros} onOpenChange={setHojaFiltros}>
                    <SheetContent className="stats-module-shell flex flex-col gap-0 overflow-y-auto p-0 sm:max-w-sm">
                        <SheetHeader className="border-b border-[var(--bi-line)]">
                            <SheetTitle>Filtros</SheetTitle>
                            <SheetDescription>
                                Los cambios se aplican al instante.
                            </SheetDescription>
                        </SheetHeader>
                        <PanelFiltros
                            datos={filtros.datos}
                            campos={filtros.campos}
                        />
                    </SheetContent>
                </Sheet>
            )}
        </div>
    );
}
