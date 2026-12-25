import { router } from '@inertiajs/react';
import {
    CalendarRange,
    Check,
    ChevronDown,
    RotateCcw,
    Search,
    SlidersHorizontal,
    X,
} from 'lucide-react';
import { useCallback, useEffect, useId, useRef, useState } from 'react';
import type { RefObject } from 'react';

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
    'filtros' | 'rango' | 'problematicas' | 'catalogos' | 'exportacion'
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
export function queryActual(): Record<string, string> {
    return Object.fromEntries(new URLSearchParams(window.location.search));
}

export function visitar(query: Record<string, string>, opciones = {}): void {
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

const controlClass =
    'h-11 sm:h-10 w-full rounded-lg border border-[var(--bi-line)] bg-[var(--bi-card)] px-3 text-sm text-[var(--bi-ink)] outline-none transition focus:border-[var(--bi-blue)] focus:ring-2 focus:ring-[var(--bi-blue-soft)]';

const cambiosDe = (
    campo: FiltroCampo,
    valor: string,
): Record<string, string> => ({
    [campo]: valor,
    ...(campo === 'problematica' ? { sub_problematica: '' } : {}),
});

/** Aplica cambios a la consulta actual y avisa mientras se recargan los datos. */
function useAplicar() {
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

    return { aplicando, aplicar };
}

/** Filtros con valor elegido, en el orden de la página. */
function camposActivos(filtros: Filtros, campos: FiltroCampo[]): FiltroCampo[] {
    return campos.filter((campo) => texto(filtros[campo]) !== '');
}

const limpiarTodos = (): Record<string, string> => ({
    comparar: '',
    ...Object.fromEntries(TODOS_LOS_CAMPOS.map((campo) => [campo, ''])),
});

/** Sin mayúsculas ni acentos, para buscar "nicolas" y encontrar "Nicolás". */
const normalizar = (valor: string): string =>
    valor
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase();

/** Filtros con listas largas: se elige escribiendo. */
const CAMPOS_CON_BUSQUEDA: FiltroCampo[] = [
    'barrio',
    'problematica',
    'sub_problematica',
];

/** Cerrar algo flotante al hacer clic afuera o con Escape. */
function useCerrarAlSalir(
    abierto: boolean,
    cerrar: () => void,
): RefObject<HTMLDivElement | null> {
    const ref = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!abierto) {
            return;
        }

        const alClic = (evento: MouseEvent): void => {
            if (!ref.current?.contains(evento.target as Node)) {
                cerrar();
            }
        };
        const alTeclear = (evento: KeyboardEvent): void => {
            if (evento.key === 'Escape') {
                cerrar();
            }
        };

        document.addEventListener('mousedown', alClic);
        document.addEventListener('keydown', alTeclear);

        return () => {
            document.removeEventListener('mousedown', alClic);
            document.removeEventListener('keydown', alTeclear);
        };
    }, [abierto, cerrar]);

    return ref;
}

/**
 * Selector con búsqueda (patrón combobox): se escribe para filtrar la lista y se elige
 * con el mouse o con las flechas y Enter.
 */
function Buscador({
    etiqueta,
    items,
    valor,
    onCambiar,
}: {
    etiqueta: string;
    items: string[][];
    valor: string;
    onCambiar: (valor: string) => void;
}) {
    const id = useId();
    const [abierto, setAbierto] = useState(false);
    const [consulta, setConsulta] = useState('');
    const [resaltado, setResaltado] = useState(0);
    const cerrar = useCallback(() => {
        setAbierto(false);
        setConsulta('');
    }, []);
    const ref = useCerrarAlSalir(abierto, cerrar);
    const seleccionado = items.find(([clave]) => clave === valor)?.[1] ?? '';
    const opciones = [
        ['', 'Todos'],
        ...items.filter(([, nombre]) =>
            normalizar(nombre).includes(normalizar(consulta)),
        ),
    ].slice(0, 80);

    const elegir = (clave: string): void => {
        cerrar();

        if (clave !== valor) {
            onCambiar(clave);
        }
    };

    return (
        <div ref={ref} className="relative">
            <label
                htmlFor={`${id}-input`}
                className="mb-1 block text-xs font-medium text-[var(--bi-muted)]"
            >
                {etiqueta}
            </label>
            <div className="relative">
                <Search
                    size={15}
                    className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-[var(--bi-muted)]"
                    aria-hidden="true"
                />
                <input
                    id={`${id}-input`}
                    type="text"
                    role="combobox"
                    aria-expanded={abierto}
                    aria-controls={`${id}-lista`}
                    aria-autocomplete="list"
                    aria-activedescendant={
                        abierto ? `${id}-op-${resaltado}` : undefined
                    }
                    autoComplete="off"
                    value={abierto ? consulta : seleccionado}
                    placeholder={abierto ? 'Escribí para buscar' : 'Todos'}
                    onFocus={() => {
                        setAbierto(true);
                        setResaltado(0);
                    }}
                    onChange={(evento) => {
                        setConsulta(evento.target.value);
                        setAbierto(true);
                        setResaltado(0);
                    }}
                    onKeyDown={(evento) => {
                        if (evento.key === 'ArrowDown') {
                            evento.preventDefault();
                            setAbierto(true);
                            setResaltado((i) =>
                                Math.min(i + 1, opciones.length - 1),
                            );
                        } else if (evento.key === 'ArrowUp') {
                            evento.preventDefault();
                            setResaltado((i) => Math.max(i - 1, 0));
                        } else if (evento.key === 'Enter' && abierto) {
                            evento.preventDefault();
                            elegir(opciones[resaltado]?.[0] ?? valor);
                        } else if (evento.key === 'Tab') {
                            cerrar();
                        }
                    }}
                    className={`${controlClass} pl-9 ${valor ? 'pr-9 font-semibold' : ''}`}
                />
                {valor && !abierto && (
                    <button
                        type="button"
                        onClick={() => onCambiar('')}
                        className="absolute top-1/2 right-1.5 grid size-7 -translate-y-1/2 place-items-center rounded-md text-[var(--bi-muted)] hover:bg-[var(--bi-icon-bg)] hover:text-[var(--bi-ink)]"
                        aria-label={`Quitar filtro ${etiqueta}`}
                    >
                        <X size={14} />
                    </button>
                )}
            </div>
            {abierto && (
                <ul
                    id={`${id}-lista`}
                    role="listbox"
                    aria-label={etiqueta}
                    className="absolute inset-x-0 top-full z-30 mt-1 max-h-64 overflow-y-auto rounded-lg border border-[var(--bi-line)] bg-[var(--bi-card)] py-1 shadow-lg"
                >
                    {opciones.length === 1 && consulta !== '' && (
                        <li className="px-3 py-2 text-sm text-[var(--bi-muted)]">
                            Sin resultados
                        </li>
                    )}
                    {opciones.map(([clave, nombre], index) => (
                        <li
                            key={clave || 'todos'}
                            id={`${id}-op-${index}`}
                            role="option"
                            aria-selected={clave === valor}
                            onMouseDown={(evento) => evento.preventDefault()}
                            onMouseEnter={() => setResaltado(index)}
                            onClick={() => elegir(clave)}
                            className={`flex cursor-pointer items-center justify-between gap-2 px-3 py-2 text-sm ${index === resaltado ? 'bg-[var(--bi-blue-soft)] text-[var(--bi-blue)]' : 'text-[var(--bi-ink)]'} ${clave === '' ? 'text-[var(--bi-muted)]' : ''}`}
                        >
                            <span className="truncate">{nombre}</span>
                            {clave === valor && (
                                <Check size={14} aria-hidden="true" />
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

/** Selector nativo con etiqueta, para listas cortas. */
function Selector({
    etiqueta,
    items,
    valor,
    vacio = 'Todos',
    onCambiar,
}: {
    etiqueta: string;
    items: string[][];
    valor: string;
    vacio?: string;
    onCambiar: (valor: string) => void;
}) {
    const id = useId();

    return (
        <div>
            <label
                htmlFor={id}
                className="mb-1 block text-xs font-medium text-[var(--bi-muted)]"
            >
                {etiqueta}
            </label>
            <select
                id={id}
                value={valor}
                onChange={(evento) => onCambiar(evento.target.value)}
                className={`${controlClass} ${valor ? 'font-semibold' : ''}`}
            >
                <option value="">{vacio}</option>
                {items.map(([clave, nombre]) => (
                    <option key={clave} value={clave}>
                        {nombre}
                    </option>
                ))}
            </select>
        </div>
    );
}

const fechaCorta = (iso: string): string => {
    const [anio, mes, dia] = iso.split('-');

    return `${dia}/${mes}/${anio.slice(2)}`;
};

/**
 * Período como botones segmentados. "Rango" abre una tarjeta flotante con las fechas,
 * así la barra no cambia de tamaño.
 */
function SelectorPeriodo({
    datos,
    aplicar,
}: {
    datos: DatosFiltros;
    aplicar: (cambios: Record<string, string>) => void;
}) {
    const { filtros, rango } = datos;
    const [rangoAbierto, setRangoAbierto] = useState(false);
    const [desde, setDesde] = useState(filtros.desde ?? rango.desde);
    const [hasta, setHasta] = useState(filtros.hasta ?? rango.hasta);
    const cerrar = useCallback(() => setRangoAbierto(false), []);
    const ref = useCerrarAlSalir(rangoAbierto, cerrar);
    const conRango = filtros.preset === 'personalizado';

    return (
        <div ref={ref} className="relative">
            <div
                className="flex h-11 items-center gap-0.5 rounded-lg bg-[var(--bi-icon-bg)] p-0.5 sm:h-10 sm:p-1"
                role="group"
                aria-label="Período"
                title={rango.descripcion}
            >
                {(Object.keys(presetLabels) as Preset[]).map((valor) => {
                    const activo = filtros.preset === valor;
                    const esRango = valor === 'personalizado';

                    return (
                        <button
                            key={valor}
                            type="button"
                            onClick={() =>
                                esRango
                                    ? setRangoAbierto((abierto) => !abierto)
                                    : aplicar({
                                          preset: valor,
                                          desde: '',
                                          hasta: '',
                                      })
                            }
                            aria-pressed={activo}
                            aria-expanded={esRango ? rangoAbierto : undefined}
                            className={`inline-flex h-full items-center gap-1 rounded-md px-2 text-xs font-semibold whitespace-nowrap transition sm:px-3 ${activo ? 'bg-[var(--bi-card)] text-[var(--bi-blue)] shadow-sm' : 'text-[var(--bi-muted)] hover:text-[var(--bi-ink)]'}`}
                        >
                            {esRango && conRango
                                ? `${fechaCorta(rango.desde)} – ${fechaCorta(rango.hasta)}`
                                : presetLabels[valor]}
                            {esRango && (
                                <CalendarRange
                                    size={13}
                                    aria-hidden="true"
                                    className="shrink-0"
                                />
                            )}
                        </button>
                    );
                })}
            </div>
            {rangoAbierto && (
                <form
                    className="absolute top-full left-0 z-30 mt-2 grid w-64 gap-3 rounded-xl border border-[var(--bi-line)] bg-[var(--bi-card)] p-4 shadow-lg"
                    onSubmit={(evento) => {
                        evento.preventDefault();
                        cerrar();
                        aplicar({ preset: 'personalizado', desde, hasta });
                    }}
                    aria-label="Elegir rango de fechas"
                >
                    <label className="grid gap-1 text-xs font-medium text-[var(--bi-muted)]">
                        Desde
                        <input
                            type="date"
                            value={desde}
                            max={hasta}
                            onChange={(evento) => setDesde(evento.target.value)}
                            className={controlClass}
                        />
                    </label>
                    <label className="grid gap-1 text-xs font-medium text-[var(--bi-muted)]">
                        Hasta
                        <input
                            type="date"
                            value={hasta}
                            min={desde}
                            onChange={(evento) => setHasta(evento.target.value)}
                            className={controlClass}
                        />
                    </label>
                    <button
                        type="submit"
                        className="h-10 rounded-lg bg-[var(--bi-blue)] text-sm font-semibold text-white hover:opacity-90"
                    >
                        Aplicar rango
                    </button>
                </form>
            )}
        </div>
    );
}

const COMPARAR: string[][] = [
    ['anterior', 'Período anterior'],
    ['anio_anterior', 'Mismo período del año anterior'],
];

/** Filtro aplicado como etiqueta, con una × para quitarlo. */
function Etiqueta({
    nombre,
    valor,
    onQuitar,
}: {
    nombre: string;
    valor: string;
    onQuitar: () => void;
}) {
    return (
        <span className="inline-flex h-8 max-w-full items-center gap-1 rounded-full bg-[var(--bi-blue-soft)] pr-1 pl-3 text-xs text-[var(--bi-blue)]">
            <span className="shrink-0 opacity-80">{nombre}:</span>
            <strong className="truncate font-semibold">{valor}</strong>
            <button
                type="button"
                onClick={onQuitar}
                className="grid size-6 shrink-0 place-items-center rounded-full hover:bg-[var(--bi-blue)] hover:text-white"
                aria-label={`Quitar filtro ${nombre}`}
            >
                <X size={12} />
            </button>
        </span>
    );
}

/**
 * Barra de filtros arriba del contenido: período, filtros aplicados como etiquetas y un
 * botón "Filtros" que despliega el resto. Cada cambio se aplica al instante.
 */
export function BarraFiltros({
    datos,
    campos,
}: {
    datos: DatosFiltros;
    campos: FiltroCampo[];
}) {
    const id = useId();
    const { filtros } = datos;
    const opciones = opcionesDe(datos);
    const { aplicando, aplicar } = useAplicar();
    const [abierto, setAbierto] = useState(false);
    const activos = camposActivos(filtros, campos);
    const comparando = filtros.comparar !== 'ninguno';
    const cantidad = activos.length + (comparando ? 1 : 0);

    return (
        <div
            className="stats-no-print rounded-xl border border-[var(--bi-line)] bg-[var(--bi-card)]"
            aria-busy={aplicando}
            aria-label="Filtros"
            role="region"
        >
            <div className="flex flex-wrap items-center gap-2 p-2 sm:p-2.5">
                <SelectorPeriodo
                    key={`${filtros.preset}-${filtros.desde}-${filtros.hasta}`}
                    datos={datos}
                    aplicar={aplicar}
                />
                {comparando && (
                    <Etiqueta
                        nombre="Comparar"
                        valor={
                            COMPARAR.find(
                                ([clave]) => clave === filtros.comparar,
                            )?.[1] ?? ''
                        }
                        onQuitar={() => aplicar({ comparar: '' })}
                    />
                )}
                {activos.map((campo) => (
                    <Etiqueta
                        key={campo}
                        nombre={opciones[campo].label}
                        valor={
                            opciones[campo].items.find(
                                ([clave]) => clave === texto(filtros[campo]),
                            )?.[1] ?? texto(filtros[campo])
                        }
                        onQuitar={() => aplicar(cambiosDe(campo, ''))}
                    />
                ))}
                <div className="ml-auto flex items-center gap-1">
                    {cantidad > 0 && (
                        <button
                            type="button"
                            onClick={() => aplicar(limpiarTodos())}
                            className="inline-flex h-11 items-center gap-1 rounded-lg px-2 text-xs font-semibold text-[var(--bi-muted)] hover:text-[var(--bi-ink)] sm:h-10 sm:px-2.5"
                        >
                            <RotateCcw size={13} aria-hidden="true" />
                            Limpiar
                        </button>
                    )}
                    <button
                        type="button"
                        onClick={() => setAbierto((valor) => !valor)}
                        aria-expanded={abierto}
                        aria-controls={`${id}-panel`}
                        className={`inline-flex h-11 items-center gap-2 rounded-lg border px-3 text-sm font-semibold transition sm:h-10 sm:px-3.5 ${abierto ? 'border-[var(--bi-blue)] text-[var(--bi-blue)]' : 'border-[var(--bi-line)] text-[var(--bi-ink)] hover:border-[var(--bi-blue)]'}`}
                    >
                        <SlidersHorizontal
                            size={15}
                            className="text-[var(--bi-blue)]"
                            aria-hidden="true"
                        />
                        Filtros
                        {cantidad > 0 && (
                            <span className="grid size-5 place-items-center rounded-full bg-[var(--bi-blue)] text-[0.68rem] text-white">
                                {cantidad}
                            </span>
                        )}
                        <ChevronDown
                            size={15}
                            className={`hidden text-[var(--bi-muted)] transition-transform sm:block ${abierto ? 'rotate-180' : ''}`}
                            aria-hidden="true"
                        />
                    </button>
                </div>
            </div>
            {abierto && (
                <div
                    id={`${id}-panel`}
                    className="grid gap-3 border-t border-[var(--bi-line)] p-3 sm:grid-cols-2 sm:p-4 lg:grid-cols-4"
                >
                    <Selector
                        etiqueta="Comparar con"
                        items={COMPARAR}
                        vacio="Sin comparación"
                        valor={comparando ? filtros.comparar : ''}
                        onCambiar={(valor) => aplicar({ comparar: valor })}
                    />
                    {campos.map((campo) => {
                        const Control = CAMPOS_CON_BUSQUEDA.includes(campo)
                            ? Buscador
                            : Selector;

                        return (
                            <Control
                                key={campo}
                                etiqueta={opciones[campo].label}
                                items={opciones[campo].items}
                                valor={texto(filtros[campo])}
                                onCambiar={(valor) =>
                                    aplicar(cambiosDe(campo, valor))
                                }
                            />
                        );
                    })}
                </div>
            )}
        </div>
    );
}
