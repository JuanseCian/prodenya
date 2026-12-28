import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { FONT_HEADING } from '@/components/detalle';
import IntervencionDesplegable from '@/components/intervencion-desplegable';
import type { IntervencionDesplegableData } from '@/components/intervencion-desplegable';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import legajosRoutes from '@/routes/legajos';

type Pagina<T> = { items: T[]; hay_mas: boolean };

type Props<T extends IntervencionDesplegableData> = {
    legajoId: number;
    /** Primera página, que llega con el legajo. */
    intervenciones: T[];
    total: number;
    /** Tipos de todas las intervenciones del legajo, no solo de las cargadas. */
    tipos: string[];
    puedeGestionar: boolean;
    reuna: boolean;
    onVerActa: (url: string) => void;
};

const TODAS = 'todas';

/**
 * Historial de intervenciones del legajo. Llega la primera página y "Ver más" pide las siguientes;
 * el filtro por tipo consulta al servidor para no limitarse a lo ya cargado.
 */
export default function LegajoIntervenciones<
    T extends IntervencionDesplegableData,
>({
    legajoId,
    intervenciones,
    total,
    tipos,
    puedeGestionar,
    reuna,
    onVerActa,
}: Props<T>) {
    const [tipo, setTipo] = useState(TODAS);
    const [items, setItems] = useState<T[]>(intervenciones);
    const [hayMas, setHayMas] = useState(intervenciones.length < total);
    const [cargando, setCargando] = useState(false);
    const [error, setError] = useState(false);
    const consulta = useRef<AbortController | null>(null);
    const [origen, setOrigen] = useState(intervenciones);

    // Al volver del servidor (por ejemplo, después de registrar una intervención) se reinicia la lista.
    if (origen !== intervenciones) {
        setOrigen(intervenciones);
        setTipo(TODAS);
        setItems(intervenciones);
        setHayMas(intervenciones.length < total);
        setError(false);
        setCargando(false);
    }

    useEffect(() => {
        consulta.current?.abort();
    }, [intervenciones]);

    useEffect(() => () => consulta.current?.abort(), []);

    const pedir = (desde: number, tipoElegido: string, agregar: boolean) => {
        consulta.current?.abort();
        const controller = new AbortController();
        consulta.current = controller;
        setCargando(true);
        setError(false);

        const query: Record<string, string | number> = { desde };

        if (tipoElegido !== TODAS) {
            query.tipo = tipoElegido;
        }

        fetch(legajosRoutes.intervenciones.index.url(legajoId, { query }), {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then((respuesta) => {
                if (!respuesta.ok) {
                    throw new Error(String(respuesta.status));
                }

                return respuesta.json() as Promise<Pagina<T>>;
            })
            .then((pagina) => {
                setItems((anteriores) =>
                    agregar ? [...anteriores, ...pagina.items] : pagina.items,
                );
                setHayMas(pagina.hay_mas);
            })
            .catch((motivo: unknown) => {
                if (!(
                    motivo instanceof DOMException &&
                    motivo.name === 'AbortError'
                )) {
                    setError(true);
                }
            })
            .finally(() => {
                if (consulta.current === controller) {
                    setCargando(false);
                }
            });
    };

    const cambiarTipo = (nuevo: string) => {
        setTipo(nuevo);

        if (nuevo === TODAS) {
            consulta.current?.abort();
            setCargando(false);
            setItems(intervenciones);
            setHayMas(intervenciones.length < total);

            return;
        }

        setItems([]);
        pedir(0, nuevo, false);
    };

    return (
        <Card className="rounded-2xl border-[#DCE3DF] !bg-white py-0">
            <CardHeader className="flex flex-col gap-3 border-b border-[#E4E8E5] bg-[#F8FAF9] px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <CardTitle
                    className="text-base font-semibold text-[#2C4A5E]"
                    style={{ fontFamily: FONT_HEADING }}
                >
                    Historial de intervenciones
                    {total > 0 && (
                        <span className="ml-1.5 text-sm font-normal text-[#5d6f78]">
                            ({total})
                        </span>
                    )}
                </CardTitle>
                <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                    {tipos.length > 1 && (
                        <label className="order-2 sm:order-none">
                            <span className="sr-only">Filtrar por tipo</span>
                            <select
                                value={tipo}
                                onChange={(event) =>
                                    cambiarTipo(event.target.value)
                                }
                                className="h-11 w-full rounded-md border border-[#DCE3DF] bg-white px-3 text-sm font-medium text-[#2C4A5E] transition outline-none focus:border-[#2C4A5E] focus:ring-2 focus:ring-[#2C4A5E]/20 sm:h-10 sm:w-auto"
                            >
                                <option value={TODAS}>Todos los tipos</option>
                                {tipos.map((opcion) => (
                                    <option key={opcion} value={opcion}>
                                        {opcion}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    {puedeGestionar && (
                        <Link
                            href={legajosRoutes.intervenciones.create.url(
                                legajoId,
                            )}
                            className="order-1 inline-flex h-11 items-center justify-center gap-2 rounded-md bg-[#2C4A5E] px-4 text-sm font-semibold text-white transition hover:bg-[#1F394B] sm:order-none sm:h-10"
                        >
                            <Plus size={16} />
                            Registrar intervención
                        </Link>
                    )}
                </div>
            </CardHeader>
            <CardContent className="px-5 py-5 sm:px-6" aria-busy={cargando}>
                {total === 0 ? (
                    <div className="rounded-md border border-dashed border-[#DCE3DF] bg-[#FAFBFA] px-5 py-8 text-center">
                        <p className="text-sm font-semibold text-[#2C4A5E]">
                            Sin intervenciones registradas.
                        </p>
                    </div>
                ) : items.length === 0 && !cargando && !error ? (
                    <div className="rounded-md border border-dashed border-[#DCE3DF] bg-[#FAFBFA] px-5 py-8 text-center">
                        <p className="text-sm font-semibold text-[#2C4A5E]">
                            No hay intervenciones del tipo seleccionado.
                        </p>
                        <button
                            type="button"
                            onClick={() => cambiarTipo(TODAS)}
                            className="mt-1 min-h-11 text-sm font-semibold text-[#2C4A5E] underline sm:min-h-0"
                        >
                            Quitar filtro
                        </button>
                    </div>
                ) : (
                    items.length > 0 && (
                        <ul className="divide-y divide-[#E4E8E5] overflow-hidden rounded-xl border border-[#DCE3DF]">
                            {items.map((intervencion) => (
                                <IntervencionDesplegable
                                    key={intervencion.id}
                                    intervencion={intervencion}
                                    legajoId={legajoId}
                                    reuna={reuna}
                                    puedeEditar={puedeGestionar}
                                    onVerActa={onVerActa}
                                />
                            ))}
                        </ul>
                    )
                )}
                {error && (
                    <p role="alert" className="mt-3 text-sm text-[#A8493C]">
                        No se pudieron cargar las intervenciones.{' '}
                        <button
                            type="button"
                            onClick={() =>
                                pedir(items.length, tipo, items.length > 0)
                            }
                            className="font-semibold underline"
                        >
                            Reintentar
                        </button>
                    </p>
                )}
                {(hayMas || cargando) && !error && (
                    <div className="mt-3 flex justify-center">
                        <button
                            type="button"
                            disabled={cargando}
                            onClick={() => pedir(items.length, tipo, true)}
                            className="inline-flex h-10 items-center justify-center rounded-lg border border-[#DCE3DF] bg-white px-4 text-[13px] font-medium text-[#2C4A5E] transition hover:bg-[#F4F8F5] disabled:opacity-60 sm:h-9"
                        >
                            {cargando ? 'Cargando…' : 'Ver más'}
                        </button>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
