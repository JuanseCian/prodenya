import { Check, ChevronDown, Search, X } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';

export interface SubProblematicaOpcion {
    id: number;
    nombre: string;
}

export interface ProblematicaOpcion {
    id: number;
    nombre: string;
    sub_problematicas: SubProblematicaOpcion[];
}

interface Props {
    opciones: ProblematicaOpcion[];
    seleccionada: number | null;
    onChange: (id: number | null) => void;
    subSeleccionada: number | null;
    onSubChange: (id: number | null) => void;
    error?: string;
    errorSub?: string;
    errorId?: string;
    /** Id de «Otros»: al elegirla se pide especificar cuál es. */
    idOtros?: number | null;
    detalleOtros?: string;
    onDetalleOtrosChange?: (detalle: string) => void;
    errorOtros?: string;
}

const normalizar = (texto: string): string =>
    texto.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();

const optionClass = (activa: boolean): string =>
    `flex min-h-11 w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm transition focus-visible:ring-2 focus-visible:ring-[#2C4A5E]/30 focus-visible:outline-none ${
        activa
            ? 'bg-[#EEF3F0] font-semibold text-[#2C4A5E]'
            : 'text-[#2B2F36] hover:bg-[#F4F7F5]'
    }`;

/**
 * Selector de la problemática del legajo: comboboxes buscables para una
 * problemática y, si corresponde, una de sus subproblemáticas.
 */
export default function SelectorProblematicas({
    opciones,
    seleccionada,
    onChange,
    subSeleccionada,
    onSubChange,
    error,
    errorSub,
    errorId,
    idOtros = null,
    detalleOtros = '',
    onDetalleOtrosChange,
    errorOtros,
}: Props) {
    const [busqueda, setBusqueda] = useState('');
    const [subBusqueda, setSubBusqueda] = useState('');
    const [problematicaAbierta, setProblematicaAbierta] = useState(false);
    const [subProblematicaAbierta, setSubProblematicaAbierta] = useState(false);
    const contenedor = useRef<HTMLDivElement>(null);
    const campoOtros = useRef<HTMLInputElement>(null);
    const eligioOtros = idOtros !== null && seleccionada === idOtros;
    const eligioOtrosAntes = useRef(eligioOtros);
    const elegida =
        opciones.find((opcion) => opcion.id === seleccionada) ?? null;
    const subElegida =
        elegida?.sub_problematicas.find((sub) => sub.id === subSeleccionada) ??
        null;

    useEffect(() => {
        if (eligioOtros && !eligioOtrosAntes.current) {
            campoOtros.current?.focus();
        }

        eligioOtrosAntes.current = eligioOtros;
    }, [eligioOtros]);

    useEffect(() => {
        const cerrarAlHacerClickAfuera = (event: MouseEvent) => {
            if (
                contenedor.current &&
                !contenedor.current.contains(event.target as Node)
            ) {
                setProblematicaAbierta(false);
                setSubProblematicaAbierta(false);
            }
        };

        document.addEventListener('mousedown', cerrarAlHacerClickAfuera);

        return () =>
            document.removeEventListener('mousedown', cerrarAlHacerClickAfuera);
    }, []);

    const ordenadas = useMemo(
        () =>
            [...opciones].sort(
                (a, b) => Number(a.id === idOtros) - Number(b.id === idOtros),
            ),
        [opciones, idOtros],
    );

    const visibles = useMemo(() => {
        const termino = normalizar(busqueda);

        return termino === ''
            ? ordenadas
            : ordenadas.filter(
                  (opcion) =>
                      normalizar(opcion.nombre).includes(termino) ||
                      opcion.sub_problematicas.some((sub) =>
                          normalizar(sub.nombre).includes(termino),
                      ),
              );
    }, [busqueda, ordenadas]);

    const subVisibles = useMemo(() => {
        if (!elegida) {
            return [];
        }

        const termino = normalizar(subBusqueda);

        return termino === ''
            ? elegida.sub_problematicas
            : elegida.sub_problematicas.filter((sub) =>
                  normalizar(sub.nombre).includes(termino),
              );
    }, [elegida, subBusqueda]);

    const elegir = (id: number) => {
        if (id !== seleccionada) {
            onSubChange(null);
        }

        onChange(id);
        setBusqueda('');
        setSubBusqueda('');
        setProblematicaAbierta(false);
        setSubProblematicaAbierta(false);
    };

    const quitar = () => {
        onSubChange(null);
        onChange(null);
        setBusqueda('');
        setSubBusqueda('');
        setProblematicaAbierta(false);
        setSubProblematicaAbierta(false);
    };

    const elegirSub = (id: number) => {
        onSubChange(id);
        setSubBusqueda('');
        setSubProblematicaAbierta(false);
    };

    const alPresionarTecla = (
        event: KeyboardEvent<HTMLInputElement>,
        opcionesVisibles: Array<{ id: number }>,
        elegirOpcion: (id: number) => void,
        cerrar: () => void,
    ) => {
        if (event.key === 'Enter') {
            event.preventDefault();

            if (opcionesVisibles.length > 0) {
                elegirOpcion(opcionesVisibles[0].id);
            }
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            cerrar();
        }
    };

    return (
        <div
            ref={contenedor}
            className={`rounded-xl border bg-white transition ${
                error || errorSub
                    ? 'border-[#D59A8E] bg-[#FFF9F7]'
                    : 'border-[#D5D1C6] focus-within:border-[#2C4A5E] focus-within:ring-2 focus-within:ring-[#2C4A5E]/15'
            }`}
            aria-describedby={error || errorSub ? errorId : undefined}
        >
            <div
                className={`px-3.5 ${
                    (elegida && elegida.sub_problematicas.length > 0) ||
                    (eligioOtros && onDetalleOtrosChange)
                        ? 'border-b border-[#E4E8E5]'
                        : ''
                }`}
            >
                <div className="flex min-h-11 items-center gap-3">
                    <Search className="size-4 shrink-0 text-[#2B2F36]/70" />
                    <input
                        type="search"
                        value={
                            problematicaAbierta
                                ? busqueda
                                : (elegida?.nombre ?? '')
                        }
                        onChange={(event) => {
                            setBusqueda(event.target.value);
                            setProblematicaAbierta(true);
                        }}
                        onFocus={() => {
                            setBusqueda('');
                            setProblematicaAbierta(true);
                        }}
                        onKeyDown={(event) =>
                            alPresionarTecla(event, visibles, elegir, () =>
                                setProblematicaAbierta(false),
                            )
                        }
                        placeholder="Buscar problemática…"
                        aria-label="Buscar problemática"
                        aria-expanded={problematicaAbierta}
                        aria-autocomplete="list"
                        role="combobox"
                        className="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-[#2B2F36] outline-none placeholder:text-[#2B2F36]/70 focus:ring-0"
                    />
                    {elegida && (
                        <button
                            type="button"
                            onClick={quitar}
                            className="inline-flex min-h-9 shrink-0 items-center gap-1 rounded-md px-2 text-xs font-medium text-[#2C4A5E] transition hover:bg-[#EEF3F0]"
                            aria-label="Quitar problemática seleccionada"
                        >
                            <X className="size-3.5" />
                            Quitar
                        </button>
                    )}
                    <ChevronDown
                        className={`size-4 shrink-0 text-[#2B2F36]/70 transition ${
                            problematicaAbierta ? 'rotate-180' : ''
                        }`}
                        aria-hidden="true"
                    />
                </div>

                {problematicaAbierta && (
                    <div className="relative">
                        <div
                            className="absolute top-1 right-0 left-0 z-20 max-h-64 overflow-y-auto rounded-lg border border-[#D5D1C6] bg-white p-1.5 shadow-lg"
                            role="listbox"
                            aria-label="Opciones de problemática"
                        >
                            {visibles.length > 0 ? (
                                visibles.map((opcion) => {
                                    const activa = opcion.id === seleccionada;

                                    return (
                                        <button
                                            key={opcion.id}
                                            type="button"
                                            role="option"
                                            aria-selected={activa}
                                            onClick={() => elegir(opcion.id)}
                                            className={optionClass(activa)}
                                        >
                                            <span className="mt-0.5 flex size-4 shrink-0 items-center justify-center">
                                                {activa && (
                                                    <Check
                                                        className="size-3.5"
                                                        strokeWidth={2.5}
                                                    />
                                                )}
                                            </span>
                                            <span className="min-w-0">
                                                <span className="block truncate">
                                                    {opcion.nombre}
                                                </span>
                                                {opcion.sub_problematicas
                                                    .length > 0 && (
                                                    <span className="block text-xs font-normal text-[#2B2F36]/70">
                                                        {
                                                            opcion
                                                                .sub_problematicas
                                                                .length
                                                        }{' '}
                                                        subproblemática
                                                        {opcion
                                                            .sub_problematicas
                                                            .length !== 1
                                                            ? 's'
                                                            : ''}
                                                    </span>
                                                )}
                                            </span>
                                        </button>
                                    );
                                })
                            ) : (
                                <p className="px-3 py-2 text-sm text-[#2B2F36]/70">
                                    No hay problemáticas que coincidan con «
                                    {busqueda}».
                                </p>
                            )}
                        </div>
                    </div>
                )}
            </div>

            <div
                className={
                    (elegida && elegida.sub_problematicas.length > 0) ||
                    (eligioOtros && onDetalleOtrosChange)
                        ? 'p-3'
                        : 'hidden'
                }
            >
                {elegida && elegida.sub_problematicas.length > 0 && (
                    <fieldset className="rounded-lg border border-[#DCE3DF] bg-[#F7FAF8] px-3 py-3">
                        <legend className="px-1 text-xs font-semibold text-[#2B2F36]/80">
                            Subproblemática de «{elegida.nombre}»{' '}
                            <span className="text-[#A84635]">*</span>
                        </legend>

                        <div className="relative">
                            <div className="flex min-h-11 items-center gap-2 rounded-md border border-[#D5D1C6] bg-white px-3 focus-within:border-[#2C4A5E] focus-within:ring-2 focus-within:ring-[#2C4A5E]/20">
                                <Search className="size-3.5 shrink-0 text-[#2B2F36]/70" />
                                <input
                                    type="search"
                                    value={
                                        subProblematicaAbierta
                                            ? subBusqueda
                                            : (subElegida?.nombre ?? '')
                                    }
                                    onChange={(event) => {
                                        setSubBusqueda(event.target.value);
                                        setSubProblematicaAbierta(true);
                                    }}
                                    onFocus={() => {
                                        setSubBusqueda('');
                                        setSubProblematicaAbierta(true);
                                    }}
                                    onKeyDown={(event) =>
                                        alPresionarTecla(
                                            event,
                                            subVisibles,
                                            elegirSub,
                                            () =>
                                                setSubProblematicaAbierta(
                                                    false,
                                                ),
                                        )
                                    }
                                    placeholder="Buscar subproblemática…"
                                    aria-label={`Buscar subproblemática de ${elegida.nombre}`}
                                    aria-expanded={subProblematicaAbierta}
                                    aria-autocomplete="list"
                                    role="combobox"
                                    className="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-[#2B2F36] outline-none placeholder:text-[#2B2F36]/70 focus:ring-0"
                                />
                                <ChevronDown
                                    className={`size-4 shrink-0 text-[#2B2F36]/70 transition ${
                                        subProblematicaAbierta
                                            ? 'rotate-180'
                                            : ''
                                    }`}
                                    aria-hidden="true"
                                />
                            </div>

                            {subProblematicaAbierta && (
                                <div
                                    className="absolute top-full right-0 left-0 z-20 mt-1 max-h-56 overflow-y-auto rounded-lg border border-[#D5D1C6] bg-white p-1.5 shadow-lg"
                                    role="listbox"
                                    aria-label={`Opciones de subproblemática de ${elegida.nombre}`}
                                >
                                    {subVisibles.length > 0 ? (
                                        subVisibles.map((sub) => {
                                            const activa =
                                                sub.id === subSeleccionada;

                                            return (
                                                <button
                                                    key={sub.id}
                                                    type="button"
                                                    role="option"
                                                    aria-selected={activa}
                                                    onClick={() =>
                                                        elegirSub(sub.id)
                                                    }
                                                    className={optionClass(
                                                        activa,
                                                    )}
                                                >
                                                    <span className="mt-0.5 flex size-4 shrink-0 items-center justify-center">
                                                        {activa && (
                                                            <Check
                                                                className="size-3.5"
                                                                strokeWidth={
                                                                    2.5
                                                                }
                                                            />
                                                        )}
                                                    </span>
                                                    <span className="truncate">
                                                        {sub.nombre}
                                                    </span>
                                                </button>
                                            );
                                        })
                                    ) : (
                                        <p className="px-3 py-2 text-sm text-[#2B2F36]/70">
                                            No hay subproblemáticas que
                                            coincidan con «{subBusqueda}».
                                        </p>
                                    )}
                                </div>
                            )}
                        </div>

                        {errorSub && (
                            <span className="mt-2 block text-xs text-[#A84635]">
                                {errorSub}
                            </span>
                        )}
                    </fieldset>
                )}

                {eligioOtros && onDetalleOtrosChange && (
                    <label className="mt-3 block rounded-lg border border-[#DCE3DF] bg-[#F7FAF8] px-3 py-2.5">
                        <span className="text-xs font-medium text-[#2B2F36]/80">
                            ¿Cuál es la otra problemática?
                        </span>
                        <input
                            ref={campoOtros}
                            type="text"
                            value={detalleOtros}
                            onChange={(event) =>
                                onDetalleOtrosChange(event.target.value)
                            }
                            maxLength={255}
                            placeholder="Ej.: conflicto en la escuela"
                            aria-invalid={errorOtros ? true : undefined}
                            className={`mt-1.5 block h-11 w-full rounded-md border bg-white px-3 text-sm text-[#2B2F36] outline-none placeholder:text-[#2B2F36]/55 focus:border-[#2C4A5E] focus:ring-2 focus:ring-[#2C4A5E]/20 ${errorOtros ? 'border-[#D59A8E]' : 'border-[#D5D1C6]'}`}
                        />
                        {errorOtros && (
                            <span className="mt-1.5 block text-xs text-[#A84635]">
                                {errorOtros}
                            </span>
                        )}
                    </label>
                )}
            </div>
        </div>
    );
}
