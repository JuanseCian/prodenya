import { router } from '@inertiajs/react';
import { RotateCcw, X } from 'lucide-react';
import { useState } from 'react';

import type { ReactNode } from 'react';

import type { EstadisticasData, Preset } from '@/components/estadisticas-types';

export type FiltroCampo =
    | 'estado'
    | 'problematica'
    | 'sub_problematica'
    | 'profesional'
    | 'responsable'
    | 'barrio'
    | 'poblacion'
    | 'edad'
    | 'genero'
    | 'tipo_intervencion'
    | 'tarea_estado'
    | 'agenda_estado';

const TODOS_LOS_CAMPOS: FiltroCampo[] = [
    'estado',
    'problematica',
    'sub_problematica',
    'profesional',
    'responsable',
    'barrio',
    'poblacion',
    'edad',
    'genero',
    'tipo_intervencion',
    'tarea_estado',
    'agenda_estado',
];

/** Filtros que aplican a las páginas de casos (resumen, legajos, problemáticas). */
export const CAMPOS_CASOS: FiltroCampo[] = [
    'estado',
    'problematica',
    'sub_problematica',
    'profesional',
    'barrio',
    'poblacion',
    'edad',
    'genero',
];

export type DatosFiltros = Pick<
    EstadisticasData,
    'filtros' | 'rango' | 'problematicas' | 'catalogos'
>;

type Filtros = EstadisticasData['filtros'];

const presetLabels: Record<Preset, string> = {
    hoy: 'Hoy',
    mes_actual: 'Mes',
    anio_actual: 'Año',
    personalizado: 'Rango',
};

const ESTADOS_LEGAJO = ['Abierto', 'Cerrado', 'Archivado'];
const ESTADOS_TAREA = ['pendiente', 'en_progreso', 'completada', 'cancelada'];
const ESTADOS_AGENDA = ['programado', 'realizado', 'cancelado'];

const capitalizar = (texto: string): string => {
    const limpio = texto.replaceAll('_', ' ');

    return limpio.charAt(0).toUpperCase() + limpio.slice(1);
};

/** Opciones y nombres legibles de cada filtro. */
function opcionesDe({
    problematicas,
    catalogos,
    filtros,
}: DatosFiltros): Record<FiltroCampo, { label: string; items: string[][] }> {
    return {
        sub_problematica: {
            label: 'Subproblemática',
            // Con una problemática elegida, solo se ofrecen sus subproblemáticas.
            items: catalogos.subProblematicas
                .filter(
                    (item) =>
                        filtros.problematica === null ||
                        item.problematica_id === filtros.problematica,
                )
                .map((item) => [String(item.id), item.nombre]),
        },
        estado: {
            label: 'Estado de legajo',
            items: ESTADOS_LEGAJO.map((estado) => [estado, estado]),
        },
        problematica: {
            label: 'Problemática',
            items: problematicas.map((item) => [String(item.id), item.nombre]),
        },
        profesional: {
            label: 'Profesional',
            items: catalogos.profesionales.map((item) => [
                String(item.id),
                item.name,
            ]),
        },
        responsable: {
            label: 'Responsable',
            items: catalogos.responsables.map((item) => [
                String(item.id),
                item.name,
            ]),
        },
        barrio: {
            label: 'Barrio',
            items: catalogos.barrios.map((item) => [
                String(item.id),
                item.nombre,
            ]),
        },
        poblacion: {
            label: 'Población',
            items: [
                ['menores', 'Menores de 18'],
                ['mayores18', 'Mayores de 18 (+18)'],
            ],
        },
        edad: {
            label: 'Edad',
            items: catalogos.edades.map((item) => [item.value, item.label]),
        },
        genero: {
            label: 'Género',
            items: catalogos.generos.map((item) => [item.value, item.label]),
        },
        tipo_intervencion: {
            label: 'Tipo de intervención',
            items: catalogos.tiposIntervencion.map((item) => [
                String(item.id),
                item.nombre,
            ]),
        },
        tarea_estado: {
            label: 'Estado de tarea',
            items: ESTADOS_TAREA.map((estado) => [estado, capitalizar(estado)]),
        },
        agenda_estado: {
            label: 'Estado de agenda',
            items: ESTADOS_AGENDA.map((estado) => [
                estado,
                capitalizar(estado),
            ]),
        },
    };
}

const texto = (valor: string | number | null | undefined): string =>
    valor === null || valor === undefined ? '' : String(valor);

/** Parámetros actuales de la URL, para cambiar uno sin perder el resto. */
function queryActual(): Record<string, string> {
    return Object.fromEntries(new URLSearchParams(window.location.search));
}

function visitar(query: Record<string, string>, opciones = {}): void {
    const limpio = Object.fromEntries(
        Object.entries(query).filter(([, valor]) => valor !== ''),
    );

    router.get(window.location.pathname, limpio, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
        ...opciones,
    });
}

/**
 * Filtro cruzado: hacer clic en un valor de un gráfico filtra todo el panel por
 * ese valor; volver a hacer clic lo quita.
 */
export function useFiltroCruzado(filtros: Filtros) {
    return {
        esActivo: (
            campo: FiltroCampo,
            valor: string | number | null | undefined,
        ) =>
            valor !== null &&
            valor !== undefined &&
            texto(filtros[campo]) === String(valor),
        alternar: (
            campo: FiltroCampo,
            valor: string | number | null | undefined,
        ) => {
            if (valor === null || valor === undefined) {
                return;
            }

            const query = queryActual();
            query[campo] =
                texto(filtros[campo]) === String(valor) ? '' : String(valor);

            if (campo === 'problematica') {
                query.sub_problematica = '';
            }

            visitar(query);
        },
    };
}

/** Chips de los filtros aplicados, encima del contenido. */
export function FiltrosActivos({ datos }: { datos: DatosFiltros }) {
    const opciones = opcionesDe(datos);
    const activos = TODOS_LOS_CAMPOS.filter(
        (campo) => texto(datos.filtros[campo]) !== '',
    );

    if (activos.length === 0) {
        return null;
    }

    const quitar = (campos: FiltroCampo[]): void => {
        const query = queryActual();
        campos.forEach((campo) => {
            query[campo] = '';
        });
        visitar(query);
    };

    return (
        <div
            className="flex flex-wrap items-center gap-2"
            aria-label="Filtros aplicados"
        >
            <span className="text-xs font-semibold tracking-wider text-[var(--bi-muted)] uppercase">
                Filtrado por
            </span>
            {activos.map((campo) => {
                const valor = texto(datos.filtros[campo]);
                const nombre =
                    opciones[campo].items.find(([id]) => id === valor)?.[1] ??
                    valor;

                return (
                    <span
                        key={campo}
                        className="inline-flex items-center gap-1 rounded-full bg-[var(--bi-blue-soft)] py-1 pr-1 pl-3 text-xs text-[var(--bi-blue)]"
                    >
                        <span className="opacity-75">
                            {opciones[campo].label}:
                        </span>
                        <strong className="font-semibold">{nombre}</strong>
                        <button
                            type="button"
                            onClick={() => quitar([campo])}
                            className="grid size-5 place-items-center rounded-full hover:bg-[var(--bi-blue)] hover:text-white"
                            aria-label={`Quitar filtro ${opciones[campo].label}`}
                        >
                            <X size={12} />
                        </button>
                    </span>
                );
            })}
            <button
                type="button"
                onClick={() => quitar(activos)}
                className="inline-flex items-center gap-1 px-1 text-xs font-medium text-[var(--bi-muted)] hover:text-[var(--bi-ink)]"
            >
                <RotateCcw size={12} aria-hidden="true" /> Quitar todos
            </button>
        </div>
    );
}

function Seccion({
    titulo,
    children,
}: {
    titulo: string;
    children: ReactNode;
}) {
    return (
        <section className="border-b border-[var(--bi-line)] px-5 py-4 last:border-b-0">
            <h3 className="mb-3 text-[0.7rem] font-bold tracking-wider text-[var(--bi-muted)] uppercase">
                {titulo}
            </h3>
            {children}
        </section>
    );
}

const controlClass =
    'h-9 w-full rounded-lg border border-[var(--bi-line)] bg-[var(--bi-body)] px-2.5 text-sm text-[var(--bi-ink)] outline-none transition focus:border-[var(--bi-blue)] focus:ring-2 focus:ring-[var(--bi-blue-soft)]';

/** Panel de segmentación (estilo Power BI): período, comparación y filtros de la página. */
export function PanelFiltros({
    datos,
    campos,
}: {
    datos: DatosFiltros;
    campos: FiltroCampo[];
}) {
    const { filtros, rango } = datos;
    const opciones = opcionesDe(datos);
    const [preset, setPreset] = useState<Preset>(filtros.preset);
    const [desde, setDesde] = useState(filtros.desde ?? rango.desde);
    const [hasta, setHasta] = useState(filtros.hasta ?? rango.hasta);
    const [aplicando, setAplicando] = useState(false);

    const aplicar = (cambios: Record<string, string>): void => {
        visitar(
            { ...queryActual(), ...cambios },
            {
                onStart: () => setAplicando(true),
                onFinish: () => setAplicando(false),
            },
        );
    };

    const elegirPreset = (valor: Preset): void => {
        setPreset(valor);

        if (valor !== 'personalizado') {
            aplicar({ preset: valor, desde: '', hasta: '' });
        }
    };

    return (
        <div aria-busy={aplicando}>
            <Seccion titulo="Período">
                <div className="grid grid-cols-4 gap-1 rounded-lg bg-[var(--bi-icon-bg)] p-1">
                    {(Object.keys(presetLabels) as Preset[]).map((valor) => (
                        <button
                            key={valor}
                            type="button"
                            onClick={() => elegirPreset(valor)}
                            aria-pressed={preset === valor}
                            className={`rounded-md px-1 py-1.5 text-xs font-semibold transition ${preset === valor ? 'bg-[var(--bi-card)] text-[var(--bi-blue)] shadow-sm' : 'text-[var(--bi-muted)] hover:text-[var(--bi-ink)]'}`}
                        >
                            {presetLabels[valor]}
                        </button>
                    ))}
                </div>
                {preset === 'personalizado' && (
                    <form
                        className="mt-3 grid gap-2"
                        onSubmit={(event) => {
                            event.preventDefault();
                            aplicar({ preset, desde, hasta });
                        }}
                    >
                        <label className="grid gap-1 text-xs text-[var(--bi-muted)]">
                            Desde
                            <input
                                type="date"
                                value={desde}
                                max={hasta}
                                onChange={(event) =>
                                    setDesde(event.target.value)
                                }
                                className={controlClass}
                            />
                        </label>
                        <label className="grid gap-1 text-xs text-[var(--bi-muted)]">
                            Hasta
                            <input
                                type="date"
                                value={hasta}
                                min={desde}
                                onChange={(event) =>
                                    setHasta(event.target.value)
                                }
                                className={controlClass}
                            />
                        </label>
                        <button
                            type="submit"
                            className="h-9 rounded-lg bg-[var(--bi-blue)] text-sm font-semibold text-white hover:opacity-90"
                        >
                            Aplicar rango
                        </button>
                    </form>
                )}
                <p className="mt-3 text-xs text-[var(--bi-muted)]">
                    {rango.descripcion}
                </p>
            </Seccion>

            <Seccion titulo="Comparar con">
                <select
                    value={filtros.comparar}
                    onChange={(event) =>
                        aplicar({
                            comparar:
                                event.target.value === 'ninguno'
                                    ? ''
                                    : event.target.value,
                        })
                    }
                    className={controlClass}
                    aria-label="Comparar con"
                >
                    <option value="ninguno">Sin comparación</option>
                    <option value="anterior">Período anterior</option>
                    <option value="anio_anterior">
                        Mismo período del año anterior
                    </option>
                </select>
            </Seccion>

            {campos.length > 0 && (
                <Seccion titulo="Filtros">
                    <div className="grid gap-3">
                        {campos.map((campo) => (
                            <label
                                key={campo}
                                className="grid gap-1 text-xs text-[var(--bi-muted)]"
                            >
                                {opciones[campo].label}
                                <select
                                    value={texto(filtros[campo])}
                                    onChange={(event) =>
                                        aplicar({
                                            [campo]: event.target.value,
                                            ...(campo === 'problematica'
                                                ? { sub_problematica: '' }
                                                : {}),
                                        })
                                    }
                                    className={controlClass}
                                >
                                    <option value="">Todos</option>
                                    {opciones[campo].items.map(
                                        ([valor, label]) => (
                                            <option key={valor} value={valor}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </label>
                        ))}
                    </div>
                    <button
                        type="button"
                        onClick={() =>
                            aplicar(
                                Object.fromEntries(
                                    TODOS_LOS_CAMPOS.map((campo) => [
                                        campo,
                                        '',
                                    ]),
                                ),
                            )
                        }
                        className="mt-4 inline-flex items-center gap-1.5 text-xs font-semibold text-[var(--bi-muted)] hover:text-[var(--bi-ink)]"
                    >
                        <RotateCcw size={12} aria-hidden="true" /> Limpiar
                        filtros
                    </button>
                </Seccion>
            )}
        </div>
    );
}
