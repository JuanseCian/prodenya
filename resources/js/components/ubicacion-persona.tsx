import { MapPin } from 'lucide-react';
import { useEffect, useState } from 'react';

import { Dato } from '@/components/detalle';

interface Opcion {
    id: number;
    nombre: string;
}

export interface UbicacionDetalle {
    provincia_id: number | null;
    provincia: string | null;
    localidad_id: number | null;
    localidad: string | null;
    barrio_id: number | null;
    barrio: string | null;
    direccion_calle: string | null;
    direccion_numero: string | null;
    direccion_piso_depto: string | null;
}

export interface UbicacionValores {
    provincia_id: string;
    localidad_id: string;
    barrio_id: string;
    direccion_calle: string;
    direccion_numero: string;
    direccion_piso_depto: string;
}

export function valoresUbicacion(
    ubicacion: UbicacionDetalle | null | undefined,
): UbicacionValores {
    return {
        provincia_id: ubicacion?.provincia_id
            ? String(ubicacion.provincia_id)
            : '',
        localidad_id: ubicacion?.localidad_id
            ? String(ubicacion.localidad_id)
            : '',
        barrio_id: ubicacion?.barrio_id ? String(ubicacion.barrio_id) : '',
        direccion_calle: ubicacion?.direccion_calle ?? '',
        direccion_numero: ubicacion?.direccion_numero ?? '',
        direccion_piso_depto: ubicacion?.direccion_piso_depto ?? '',
    };
}

/** "Calle 123, piso 2 B" o null si no hay calle cargada. */
export function domicilioTexto(ubicacion: UbicacionDetalle): string | null {
    const calle = [ubicacion.direccion_calle, ubicacion.direccion_numero]
        .filter(Boolean)
        .join(' ');

    if (!calle) {
        return null;
    }

    return ubicacion.direccion_piso_depto
        ? `${calle}, ${ubicacion.direccion_piso_depto}`
        : calle;
}

const selectClass =
    'h-11 w-full rounded-md border sm:h-9 border-[#DCE3DF] bg-white px-2.5 text-sm text-[#2B2F36] outline-none transition focus:border-[#6B8F71] focus:ring-2 focus:ring-[#6B8F71]/25 disabled:cursor-not-allowed disabled:bg-[#F3F5F4] disabled:text-[#2B2F36]/70';

const inputClass =
    'h-11 w-full rounded-md border sm:h-9 border-[#DCE3DF] bg-white px-2.5 text-sm text-[#2B2F36] outline-none transition placeholder:text-[#2B2F36]/70 focus:border-[#6B8F71] focus:ring-2 focus:ring-[#6B8F71]/25';

const etiquetaClass =
    'inline-flex items-center gap-1 text-[length:calc(0.68rem_+_2px)] font-bold tracking-[0.12em] text-[#56735b] uppercase';

/**
 * Carga opciones dependientes (localidades de una provincia, barrios de una
 * localidad) desde los endpoints livianos ya usados en el alta de personas.
 */
function useOpciones(
    endpoint: string,
    parametro: string,
    valor: string,
    activo: boolean,
): { opciones: Opcion[]; cargando: boolean } {
    const [resultado, setResultado] = useState<{
        valor: string;
        opciones: Opcion[];
    } | null>(null);
    const habilitado = activo && valor !== '';

    useEffect(() => {
        if (!habilitado) {
            return;
        }

        const controller = new AbortController();

        fetch(`${endpoint}?${parametro}=${encodeURIComponent(valor)}`, {
            signal: controller.signal,
            headers: { Accept: 'application/json' },
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error('No se pudieron cargar las opciones.');
                }

                return response.json() as Promise<Opcion[]>;
            })
            .then((opciones) => setResultado({ valor, opciones }))
            .catch((error: unknown) => {
                if (
                    error instanceof DOMException &&
                    error.name === 'AbortError'
                ) {
                    return;
                }

                setResultado({ valor, opciones: [] });
            });

        return () => controller.abort();
    }, [endpoint, parametro, valor, habilitado]);

    const vigente = habilitado && resultado?.valor === valor;

    return {
        opciones: vigente ? resultado.opciones : [],
        cargando: habilitado && !vigente,
    };
}

function MensajeError({ mensaje }: { mensaje?: string }) {
    return mensaje ? (
        <span className="text-xs text-[#A84635]">{mensaje}</span>
    ) : null;
}

/**
 * Provincia, ciudad y barrio de la persona titular. Se edita junto con el
 * resto del legajo: el modo y los valores los controla el formulario padre.
 */
export default function UbicacionPersona({
    ubicacion,
    editando,
    valores,
    onChange,
    errores,
    provincias,
}: {
    ubicacion: UbicacionDetalle;
    editando: boolean;
    valores: UbicacionValores;
    onChange: (valores: UbicacionValores) => void;
    errores: Partial<Record<keyof UbicacionValores, string>>;
    provincias: Opcion[];
}) {
    const localidades = useOpciones(
        '/api/localidades',
        'provincia_id',
        valores.provincia_id,
        editando,
    );
    const barrios = useOpciones(
        '/api/barrios',
        'localidad_id',
        valores.localidad_id,
        editando,
    );

    if (!editando) {
        return (
            <>
                <Dato etiqueta="Provincia">{ubicacion.provincia}</Dato>
                <Dato etiqueta="Ciudad">{ubicacion.localidad}</Dato>
                <Dato etiqueta="Barrio">{ubicacion.barrio}</Dato>
                <Dato etiqueta="Domicilio">{domicilioTexto(ubicacion)}</Dato>
            </>
        );
    }

    return (
        <fieldset className="grid gap-3 sm:col-span-2 sm:grid-cols-3">
            <legend className="sr-only">Ubicación</legend>
            <label className="grid content-start gap-1">
                <span className={etiquetaClass}>
                    <MapPin size={12} aria-hidden="true" />
                    Provincia
                </span>
                <select
                    value={valores.provincia_id}
                    onChange={(event) =>
                        onChange({
                            ...valores,
                            provincia_id: event.target.value,
                            localidad_id: '',
                            barrio_id: '',
                        })
                    }
                    className={selectClass}
                >
                    <option value="">Seleccioná…</option>
                    {provincias.map((provincia) => (
                        <option key={provincia.id} value={provincia.id}>
                            {provincia.nombre}
                        </option>
                    ))}
                </select>
                <MensajeError mensaje={errores.provincia_id} />
            </label>
            <label className="grid content-start gap-1">
                <span className={etiquetaClass}>Ciudad</span>
                <select
                    value={valores.localidad_id}
                    onChange={(event) =>
                        onChange({
                            ...valores,
                            localidad_id: event.target.value,
                            barrio_id: '',
                        })
                    }
                    disabled={!valores.provincia_id || localidades.cargando}
                    className={selectClass}
                >
                    <option value="">
                        {localidades.cargando
                            ? 'Cargando…'
                            : valores.provincia_id
                              ? 'Seleccioná…'
                              : 'Elegí la provincia'}
                    </option>
                    {localidades.opciones.map((localidad) => (
                        <option key={localidad.id} value={localidad.id}>
                            {localidad.nombre}
                        </option>
                    ))}
                </select>
                <MensajeError mensaje={errores.localidad_id} />
            </label>
            <label className="grid content-start gap-1">
                <span className={etiquetaClass}>Barrio</span>
                <select
                    value={valores.barrio_id}
                    onChange={(event) =>
                        onChange({ ...valores, barrio_id: event.target.value })
                    }
                    disabled={!valores.localidad_id || barrios.cargando}
                    className={selectClass}
                >
                    <option value="">
                        {barrios.cargando
                            ? 'Cargando…'
                            : valores.localidad_id
                              ? 'Sin barrio'
                              : 'Elegí la ciudad'}
                    </option>
                    {barrios.opciones.map((barrio) => (
                        <option key={barrio.id} value={barrio.id}>
                            {barrio.nombre}
                        </option>
                    ))}
                </select>
                <MensajeError mensaje={errores.barrio_id} />
            </label>
            <label className="grid content-start gap-1">
                <span className={etiquetaClass}>Calle</span>
                <input
                    value={valores.direccion_calle}
                    onChange={(event) =>
                        onChange({
                            ...valores,
                            direccion_calle: event.target.value,
                        })
                    }
                    maxLength={150}
                    autoComplete="off"
                    className={inputClass}
                />
                <MensajeError mensaje={errores.direccion_calle} />
            </label>
            <label className="grid content-start gap-1">
                <span className={etiquetaClass}>Número</span>
                <input
                    value={valores.direccion_numero}
                    onChange={(event) =>
                        onChange({
                            ...valores,
                            direccion_numero: event.target.value,
                        })
                    }
                    maxLength={20}
                    autoComplete="off"
                    className={inputClass}
                />
                <MensajeError mensaje={errores.direccion_numero} />
            </label>
            <label className="grid content-start gap-1">
                <span className={etiquetaClass}>Piso / Depto</span>
                <input
                    value={valores.direccion_piso_depto}
                    onChange={(event) =>
                        onChange({
                            ...valores,
                            direccion_piso_depto: event.target.value,
                        })
                    }
                    maxLength={20}
                    autoComplete="off"
                    placeholder="Opcional"
                    className={inputClass}
                />
                <MensajeError mensaje={errores.direccion_piso_depto} />
            </label>
        </fieldset>
    );
}
