import { useId, useMemo, useState } from 'react';

import type { SeccionExportable } from '@/components/estadisticas-types';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import estadisticas from '@/routes/estadisticas';

type Alcance = 'todo' | 'secciones' | 'puntual';
type Formato = 'xlsx' | 'pdf' | 'docx';

/** "Otro" es una tabla puntual; en el servidor se llama "puntual". */
const ALCANCES: Array<{ valor: Alcance; titulo: string }> = [
    { valor: 'todo', titulo: 'Todo' },
    { valor: 'secciones', titulo: 'Secciones' },
    { valor: 'puntual', titulo: 'Otro' },
];

const FORMATOS: Array<{ valor: Formato; titulo: string }> = [
    { valor: 'xlsx', titulo: 'Excel' },
    { valor: 'pdf', titulo: 'PDF' },
    { valor: 'docx', titulo: 'Word' },
];

/**
 * Arma la dirección de descarga con los filtros aplicados (queryString de la página)
 * y las opciones elegidas.
 */
export function urlExportacion(
    queryString: string,
    opciones: {
        alcance: Alcance;
        formato: Formato;
        secciones: string[];
        tabla: string;
    },
): string {
    const parametros = new URLSearchParams(queryString);

    for (const clave of ['alcance', 'formato', 'secciones[]', 'tabla']) {
        parametros.delete(clave);
    }

    parametros.set('formato', opciones.formato);

    if (opciones.alcance !== 'todo') {
        parametros.set('alcance', opciones.alcance);
    }

    if (opciones.alcance === 'secciones') {
        opciones.secciones.forEach((seccion) =>
            parametros.append('secciones[]', seccion),
        );
    }

    if (opciones.alcance === 'puntual') {
        parametros.set('tabla', opciones.tabla);
    }

    return `${estadisticas.exportar.url()}?${parametros.toString()}`;
}

const etiquetaGrupo = 'text-xs font-semibold text-slate-600';

/** Control segmentado con radios nativos, en el mismo lenguaje que el selector de período. */
function Segmentado<T extends string>({
    nombre,
    leyenda,
    opciones,
    valor,
    onCambiar,
}: {
    nombre: string;
    leyenda: string;
    opciones: Array<{ valor: T; titulo: string }>;
    valor: T;
    onCambiar: (valor: T) => void;
}) {
    return (
        <fieldset className="grid gap-2">
            <legend className={`mb-2 ${etiquetaGrupo}`}>{leyenda}</legend>
            <div className="grid auto-cols-fr grid-flow-col gap-1 rounded-lg bg-slate-100 p-1">
                {opciones.map((opcion) => {
                    const activa = valor === opcion.valor;

                    return (
                        <label
                            key={opcion.valor}
                            className={`flex h-11 cursor-pointer items-center justify-center rounded-md text-sm font-medium transition-colors focus-within:ring-2 focus-within:ring-[#1d4ed8]/40 sm:h-9 ${
                                activa
                                    ? 'bg-white text-[#173247] shadow-sm ring-1 ring-slate-200'
                                    : 'text-slate-600 hover:text-slate-900'
                            }`}
                        >
                            <input
                                type="radio"
                                name={nombre}
                                value={opcion.valor}
                                checked={activa}
                                onChange={() => onCambiar(opcion.valor)}
                                className="sr-only"
                            />
                            {opcion.titulo}
                        </label>
                    );
                })}
            </div>
        </fieldset>
    );
}

/**
 * Diálogo de exportación de estadísticas: qué exportar (todo, algunas secciones u otra
 * tabla puntual) y en qué formato. Siempre respeta el período y los filtros aplicados.
 * En el celular sube desde abajo como hoja.
 */
export default function EstadisticasExportar({
    abierto,
    onCambiar,
    secciones,
    pdfDisponible,
    queryString,
}: {
    abierto: boolean;
    onCambiar: (abierto: boolean) => void;
    secciones: SeccionExportable[];
    pdfDisponible: boolean;
    queryString: string;
}) {
    const id = useId();
    const [alcance, setAlcance] = useState<Alcance>('todo');
    const [formato, setFormato] = useState<Formato>('xlsx');
    const [elegidas, setElegidas] = useState<string[]>([]);
    const [tabla, setTabla] = useState('');

    const tablaElegida = tabla || (secciones[0]?.tablas[0]?.id ?? '');
    const listo =
        alcance === 'todo' ||
        (alcance === 'secciones' && elegidas.length > 0) ||
        (alcance === 'puntual' && tablaElegida !== '');

    const url = useMemo(
        () =>
            urlExportacion(queryString, {
                alcance,
                formato,
                secciones: elegidas,
                tabla: tablaElegida,
            }),
        [queryString, alcance, formato, elegidas, tablaElegida],
    );

    const alternarSeccion = (seccion: string): void =>
        setElegidas((actuales) =>
            actuales.includes(seccion)
                ? actuales.filter((actual) => actual !== seccion)
                : [...actuales, seccion],
        );

    const todasElegidas = elegidas.length === secciones.length;
    const claseDescargar =
        'inline-flex h-11 w-full items-center justify-center rounded-lg px-5 text-sm font-semibold focus-visible:ring-2 focus-visible:ring-[#1d4ed8]/40 focus-visible:outline-none sm:h-10 sm:w-auto';

    return (
        <Dialog open={abierto} onOpenChange={onCambiar}>
            <DialogContent
                aria-describedby={undefined}
                className="flex max-h-[90dvh] flex-col gap-0 overflow-hidden border-slate-200 bg-white p-0 shadow-xl max-sm:top-auto max-sm:bottom-0 max-sm:left-0 max-sm:max-w-full max-sm:translate-x-0 max-sm:translate-y-0 max-sm:rounded-t-2xl max-sm:rounded-b-none max-sm:border-x-0 max-sm:border-b-0 sm:max-w-md"
            >
                <div className="border-b border-slate-200 px-5 py-4 pr-12">
                    <DialogTitle className="text-base font-semibold text-slate-900">
                        Exportar
                    </DialogTitle>
                </div>

                <div className="grid gap-5 overflow-y-auto px-5 py-5">
                    <Segmentado
                        nombre={`${id}-alcance`}
                        leyenda="Contenido"
                        opciones={ALCANCES}
                        valor={alcance}
                        onCambiar={setAlcance}
                    />

                    {alcance === 'secciones' && (
                        <fieldset className="-mt-2 grid">
                            <legend className="sr-only">Secciones</legend>
                            <div className="mb-1 flex justify-end">
                                <button
                                    type="button"
                                    onClick={() =>
                                        setElegidas(
                                            todasElegidas
                                                ? []
                                                : secciones.map((s) => s.id),
                                        )
                                    }
                                    className="inline-flex h-9 items-center rounded px-1 text-xs font-medium text-slate-600 underline-offset-2 hover:text-slate-900 hover:underline focus-visible:ring-2 focus-visible:ring-[#1d4ed8]/40 focus-visible:outline-none"
                                >
                                    {todasElegidas ? 'Ninguna' : 'Todas'}
                                </button>
                            </div>
                            <div className="grid sm:grid-cols-2 sm:gap-x-4">
                                {secciones.map((seccion) => (
                                    <label
                                        key={seccion.id}
                                        className="flex h-11 cursor-pointer items-center gap-3 border-b border-slate-100 text-sm text-slate-800 sm:h-9"
                                    >
                                        <input
                                            type="checkbox"
                                            checked={elegidas.includes(
                                                seccion.id,
                                            )}
                                            onChange={() =>
                                                alternarSeccion(seccion.id)
                                            }
                                            className="size-4 rounded border-slate-400 accent-[#173247]"
                                        />
                                        {seccion.titulo}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                    )}

                    {alcance === 'puntual' && (
                        <label
                            className={`-mt-1 grid gap-1.5 ${etiquetaGrupo}`}
                        >
                            Tabla
                            <select
                                value={tablaElegida}
                                onChange={(evento) =>
                                    setTabla(evento.target.value)
                                }
                                className="h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm font-normal text-slate-800 focus-visible:border-[#1d4ed8] focus-visible:ring-2 focus-visible:ring-[#1d4ed8]/30 focus-visible:outline-none sm:h-10"
                            >
                                {secciones.map((seccion) => (
                                    <optgroup
                                        key={seccion.id}
                                        label={seccion.titulo}
                                    >
                                        {seccion.tablas.map((opcion) => (
                                            <option
                                                key={opcion.id}
                                                value={opcion.id}
                                            >
                                                {opcion.titulo}
                                            </option>
                                        ))}
                                    </optgroup>
                                ))}
                            </select>
                        </label>
                    )}

                    <div className="grid gap-2 border-t border-slate-200 pt-5">
                        <Segmentado
                            nombre={`${id}-formato`}
                            leyenda="Formato"
                            opciones={FORMATOS}
                            valor={formato}
                            onCambiar={setFormato}
                        />
                        {formato === 'pdf' && !pdfDisponible && (
                            <p className="text-xs text-slate-600">
                                PDF no disponible en este servidor: se descarga
                                en Word.
                            </p>
                        )}
                    </div>
                </div>

                <div className="flex justify-end border-t border-slate-200 px-5 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
                    {listo ? (
                        <a
                            href={url}
                            onClick={() => onCambiar(false)}
                            className={`${claseDescargar} bg-[#173247] text-white hover:bg-[#10263a]`}
                        >
                            Descargar
                        </a>
                    ) : (
                        <button
                            type="button"
                            disabled
                            className={`${claseDescargar} cursor-not-allowed bg-slate-200 text-slate-500`}
                        >
                            Descargar
                        </button>
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}
