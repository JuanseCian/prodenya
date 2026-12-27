import { Head, Link, router } from '@inertiajs/react';
import { CheckCircle2, Download, Eye, FileArchive, Search } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';

import EnlaceDescarga from '@/components/enlace-descarga';
import {
    BotonMarcarCarga,
    EstadoCarga,
    fechaCorta,
} from '@/components/reuna-carga';
import { ReunaVistaPrevia } from '@/components/reuna-vista-previa';
import type { DocumentoVistaPrevia } from '@/components/reuna-vista-previa';
import legajosRoutes from '@/routes/legajos';
import legajoReunaRoutes from '@/routes/legajos/reuna';
import reunaRoutes from '@/routes/reuna';
import cargasRoutes from '@/routes/reuna/cargas';
import pendientesRoutes from '@/routes/reuna/pendientes';

interface Item {
    tipo: string;
    tipo_etiqueta: string;
    id: number;
    clave: string;
    legajo_id: number;
    numero_legajo: string;
    persona: string;
    fecha: string | null;
    descripcion: string;
    cargado_en: string | null;
    cargado_por: string | null;
}

interface EnlacePagina {
    url: string | null;
    label: string;
    active: boolean;
}

interface Paginado {
    data: Item[];
    links: EnlacePagina[];
    total: number;
    from: number | null;
    to: number | null;
}

interface Filtros {
    estado: 'pendientes' | 'cargados';
    tipo: string;
    buscar: string;
    desde: string;
    hasta: string;
}

interface Props {
    items: Paginado;
    filtros: Filtros;
    tipos: { valor: string; etiqueta: string }[];
    fechaCorte: string;
    totalPendientes: number;
    maximoSeleccion: number;
}

const inputClass =
    'h-11 w-full min-w-0 rounded-md border border-[#D5DDD8] bg-white px-3 text-base text-[#173247] outline-none focus:border-[#2C4A5E] focus:ring-2 focus:ring-[#2C4A5E]/20 sm:h-10 sm:text-sm';

const botonSecundario =
    'inline-flex h-10 items-center justify-center gap-1.5 rounded-md border border-[#D5DDD8] bg-white px-3 text-[13px] font-medium text-[#2C4A5E] transition hover:bg-[#F3F6F4] focus-visible:ring-2 focus-visible:ring-[#2C4A5E]/30 focus-visible:outline-none disabled:opacity-50 sm:h-9';

const botonPrimario =
    'inline-flex h-10 items-center justify-center gap-1.5 rounded-md bg-[#2C4A5E] px-3.5 text-[13px] font-semibold text-white transition hover:bg-[#233D4E] focus-visible:ring-2 focus-visible:ring-[#2C4A5E]/30 focus-visible:outline-none disabled:opacity-50 sm:h-9';

/** Descarga del documento; con `ver` se muestra en el navegador (vista previa). */
function urlDescarga(item: Item, ver = false): string {
    const opciones = ver ? { query: { ver: 1 } } : undefined;

    return item.tipo === 'legajo'
        ? legajoReunaRoutes.ficha.url(item.legajo_id, opciones)
        : legajoReunaRoutes.documento.url(
              {
                  legajo: item.legajo_id,
                  tipo: item.tipo,
                  id: item.id,
              },
              opciones,
          );
}

function limpiarEtiqueta(etiqueta: string): string {
    return etiqueta
        .replace('&laquo;', '‹')
        .replace('&raquo;', '›')
        .replace('Previous', 'Anterior')
        .replace('Next', 'Siguiente');
}

export default function PendientesReuna({
    items,
    filtros,
    tipos,
    fechaCorte,
    totalPendientes,
    maximoSeleccion,
}: Props) {
    const [formulario, setFormulario] = useState(filtros);
    const [seleccion, setSeleccion] = useState<string[]>([]);
    const [marcando, setMarcando] = useState(false);
    const [vistaPrevia, setVistaPrevia] = useState<DocumentoVistaPrevia | null>(
        null,
    );
    const ver = (item: Item) =>
        setVistaPrevia({
            titulo: item.descripcion,
            detalle: [
                item.tipo_etiqueta,
                item.numero_legajo,
                fechaCorta(item.fecha),
            ]
                .filter(Boolean)
                .join(' · '),
            urlVer: urlDescarga(item, true),
            urlDescarga: urlDescarga(item),
        });
    const pendientes = filtros.estado === 'pendientes';
    const clavesPagina = items.data.map((item) => item.clave);
    const todaLaPagina =
        clavesPagina.length > 0 &&
        clavesPagina.every((clave) => seleccion.includes(clave));

    const visitar = (filtrosNuevos: Filtros) => {
        setSeleccion([]);
        router.get(
            reunaRoutes.pendientes.url(),
            Object.fromEntries(
                Object.entries(filtrosNuevos).filter(
                    ([, valor]) => valor !== '',
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const filtrar = (evento: FormEvent) => {
        evento.preventDefault();
        visitar(formulario);
    };

    const cambiarEstado = (estado: Filtros['estado']) => {
        const nuevos = { ...formulario, estado };
        setFormulario(nuevos);
        visitar(nuevos);
    };

    const alternar = (clave: string) =>
        setSeleccion((actual) =>
            actual.includes(clave)
                ? actual.filter((valor) => valor !== clave)
                : actual.length < maximoSeleccion
                  ? [...actual, clave]
                  : actual,
        );

    const alternarPagina = () =>
        setSeleccion((actual) =>
            todaLaPagina
                ? actual.filter((clave) => !clavesPagina.includes(clave))
                : [...new Set([...actual, ...clavesPagina])].slice(
                      0,
                      maximoSeleccion,
                  ),
        );

    const marcarSeleccion = () => {
        const elegidos = items.data
            .filter((item) => seleccion.includes(item.clave))
            .map((item) => ({ tipo: item.tipo, id: item.id }));

        router.post(
            cargasRoutes.store.url(),
            { items: elegidos },
            {
                preserveScroll: true,
                onStart: () => setMarcando(true),
                onFinish: () => setMarcando(false),
                onSuccess: () => setSeleccion([]),
            },
        );
    };

    const urlPaquete = `${pendientesRoutes.paquete.url()}?${new URLSearchParams(
        seleccion.map((clave) => ['items[]', clave]),
    ).toString()}`;

    return (
        <>
            <Head title="Pendientes REUNA" />
            <main className="admin-page-shell min-h-screen bg-background px-3 py-5 sm:px-6 sm:py-8 lg:px-8">
                <div className="mx-auto max-w-6xl">
                    <header>
                        <h1 className="text-2xl leading-[1.25] font-semibold text-[#173247] sm:text-[26px]">
                            Pendientes REUNA
                        </h1>
                        <p className="mt-1 text-sm text-[#5d6f78]">
                            {totalPendientes}{' '}
                            {totalPendientes === 1 ? 'elemento' : 'elementos'}{' '}
                            sin cargar desde el {fechaCorta(fechaCorte)}
                        </p>
                    </header>

                    <div
                        role="tablist"
                        aria-label="Estado"
                        className="mt-5 grid grid-cols-2 gap-1 rounded-lg bg-[#EEF2F0] p-1 sm:inline-grid sm:w-auto"
                    >
                        {(
                            [
                                ['pendientes', 'Pendientes'],
                                ['cargados', 'Cargados'],
                            ] as const
                        ).map(([valor, etiqueta]) => (
                            <button
                                key={valor}
                                type="button"
                                role="tab"
                                aria-selected={filtros.estado === valor}
                                onClick={() => cambiarEstado(valor)}
                                className={`h-10 rounded-md px-4 text-[13px] font-medium transition focus-visible:ring-2 focus-visible:ring-[#2C4A5E]/30 focus-visible:outline-none sm:h-9 ${
                                    filtros.estado === valor
                                        ? 'bg-white text-[#173247] shadow-sm'
                                        : 'text-[#4D5D64] hover:text-[#173247]'
                                }`}
                            >
                                {etiqueta}
                            </button>
                        ))}
                    </div>

                    <form
                        onSubmit={filtrar}
                        className="mt-4 grid gap-3 rounded-xl border border-[#E3E9E5] bg-white p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1.4fr_1fr_0.8fr_0.8fr_auto] lg:items-end"
                    >
                        <label className="text-xs font-medium text-[#5d6f78]">
                            Legajo, persona o DNI
                            <input
                                type="search"
                                value={formulario.buscar}
                                onChange={(evento) =>
                                    setFormulario({
                                        ...formulario,
                                        buscar: evento.target.value,
                                    })
                                }
                                className={`mt-1 ${inputClass}`}
                            />
                        </label>
                        <label className="text-xs font-medium text-[#5d6f78]">
                            Tipo
                            <select
                                value={formulario.tipo}
                                onChange={(evento) =>
                                    setFormulario({
                                        ...formulario,
                                        tipo: evento.target.value,
                                    })
                                }
                                className={`mt-1 ${inputClass}`}
                            >
                                <option value="">Todos</option>
                                {tipos.map((tipo) => (
                                    <option key={tipo.valor} value={tipo.valor}>
                                        {tipo.etiqueta}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="text-xs font-medium text-[#5d6f78]">
                            Desde
                            <input
                                type="date"
                                value={formulario.desde}
                                onChange={(evento) =>
                                    setFormulario({
                                        ...formulario,
                                        desde: evento.target.value,
                                    })
                                }
                                className={`mt-1 ${inputClass}`}
                            />
                        </label>
                        <label className="text-xs font-medium text-[#5d6f78]">
                            Hasta
                            <input
                                type="date"
                                value={formulario.hasta}
                                onChange={(evento) =>
                                    setFormulario({
                                        ...formulario,
                                        hasta: evento.target.value,
                                    })
                                }
                                className={`mt-1 ${inputClass}`}
                            />
                        </label>
                        <button
                            type="submit"
                            className={`${botonPrimario} sm:col-span-2 lg:col-span-1`}
                        >
                            <Search className="size-4" aria-hidden />
                            Filtrar
                        </button>
                    </form>

                    <div className="mt-4 rounded-xl border border-[#E3E9E5] bg-white">
                        <div className="flex flex-col gap-3 border-b border-[#E3E9E5] px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                            <label className="inline-flex min-h-10 items-center gap-2.5 text-[13px] font-medium text-[#4D5D64]">
                                <input
                                    type="checkbox"
                                    checked={todaLaPagina}
                                    onChange={alternarPagina}
                                    disabled={clavesPagina.length === 0}
                                    className="size-5 rounded border-[#B9C4BF] accent-[#2C4A5E]"
                                />
                                {seleccion.length > 0
                                    ? `${seleccion.length} ${seleccion.length === 1 ? 'elegido' : 'elegidos'}`
                                    : 'Elegir toda la página'}
                            </label>
                            <div className="grid grid-cols-2 gap-2 sm:flex">
                                {seleccion.length > 0 ? (
                                    <EnlaceDescarga
                                        href={urlPaquete}
                                        className={botonSecundario}
                                    >
                                        <FileArchive
                                            className="size-4"
                                            aria-hidden
                                        />
                                        Descargar (ZIP)
                                    </EnlaceDescarga>
                                ) : (
                                    <button
                                        type="button"
                                        disabled
                                        className={botonSecundario}
                                    >
                                        <FileArchive
                                            className="size-4"
                                            aria-hidden
                                        />
                                        Descargar (ZIP)
                                    </button>
                                )}
                                {pendientes && (
                                    <button
                                        type="button"
                                        onClick={marcarSeleccion}
                                        disabled={
                                            seleccion.length === 0 || marcando
                                        }
                                        className={botonPrimario}
                                    >
                                        <CheckCircle2
                                            className="size-4"
                                            aria-hidden
                                        />
                                        Marcar cargados
                                    </button>
                                )}
                            </div>
                        </div>

                        {items.data.length === 0 ? (
                            <p className="px-4 py-8 text-center text-sm text-[#5d6f78]">
                                {pendientes
                                    ? 'No hay nada pendiente para REUNA con estos filtros.'
                                    : 'Todavía no hay elementos marcados con estos filtros.'}
                            </p>
                        ) : (
                            <ul className="divide-y divide-[#EEF2F0]">
                                {items.data.map((item) => (
                                    <li
                                        key={item.clave}
                                        className="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:gap-4 sm:px-5"
                                    >
                                        <div className="flex min-w-0 flex-1 items-start gap-3">
                                            <input
                                                type="checkbox"
                                                checked={seleccion.includes(
                                                    item.clave,
                                                )}
                                                onChange={() =>
                                                    alternar(item.clave)
                                                }
                                                aria-label={`Elegir ${item.tipo_etiqueta} de ${item.numero_legajo}`}
                                                className="mt-0.5 size-5 shrink-0 rounded border-[#B9C4BF] accent-[#2C4A5E]"
                                            />
                                            <div className="min-w-0">
                                                <p className="flex flex-wrap items-center gap-2 text-xs text-[#5d6f78]">
                                                    <span className="rounded bg-[#F1F4F2] px-1.5 py-0.5 text-[11px] font-medium text-[#4D5D64]">
                                                        {item.tipo_etiqueta}
                                                    </span>
                                                    <span>
                                                        {fechaCorta(item.fecha)}
                                                    </span>
                                                </p>
                                                <p className="mt-1 text-sm font-medium break-words text-[#173247]">
                                                    {item.descripcion}
                                                </p>
                                                <p className="mt-0.5 text-[13px] text-[#4D5D64]">
                                                    <Link
                                                        href={legajosRoutes.show.url(
                                                            item.legajo_id,
                                                        )}
                                                        className="font-mono text-[13px] text-[#2C4A5E] hover:underline"
                                                    >
                                                        {item.numero_legajo}
                                                    </Link>
                                                    {item.persona && (
                                                        <> · {item.persona}</>
                                                    )}
                                                </p>
                                                {!pendientes && (
                                                    <div className="mt-1.5">
                                                        <EstadoCarga
                                                            carga={{
                                                                cargado_en:
                                                                    item.cargado_en,
                                                                cargado_por:
                                                                    item.cargado_por,
                                                            }}
                                                        />
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                        <div className="grid grid-cols-3 gap-2 pl-8 sm:flex sm:pl-0">
                                            <button
                                                type="button"
                                                onClick={() => ver(item)}
                                                className={botonSecundario}
                                                aria-label={`Ver ${item.tipo_etiqueta} de ${item.numero_legajo}`}
                                            >
                                                <Eye
                                                    className="size-4"
                                                    aria-hidden
                                                />
                                                Ver
                                            </button>
                                            <EnlaceDescarga
                                                href={urlDescarga(item)}
                                                className={botonSecundario}
                                            >
                                                <Download
                                                    className="size-4"
                                                    aria-hidden
                                                />
                                                Descargar
                                            </EnlaceDescarga>
                                            <BotonMarcarCarga
                                                tipo={item.tipo}
                                                id={item.id}
                                                cargado={!pendientes}
                                            />
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    {items.links.length > 3 && (
                        <nav
                            aria-label="Páginas"
                            className="mt-4 flex flex-wrap items-center justify-center gap-1.5"
                        >
                            {items.links.map((enlace, indice) =>
                                enlace.url ? (
                                    <Link
                                        key={`${enlace.label}-${indice}`}
                                        href={enlace.url}
                                        preserveScroll
                                        onClick={() => setSeleccion([])}
                                        aria-current={
                                            enlace.active ? 'page' : undefined
                                        }
                                        className={`inline-flex h-10 min-w-10 items-center justify-center rounded-md border px-3 text-[13px] font-medium sm:h-9 sm:min-w-9 ${
                                            enlace.active
                                                ? 'border-[#2C4A5E] bg-[#2C4A5E] text-white'
                                                : 'border-[#D5DDD8] bg-white text-[#2C4A5E] hover:bg-[#F3F6F4]'
                                        }`}
                                    >
                                        {limpiarEtiqueta(enlace.label)}
                                    </Link>
                                ) : (
                                    <span
                                        key={`${enlace.label}-${indice}`}
                                        className="inline-flex h-10 min-w-10 items-center justify-center px-2 text-[13px] text-[#5d6f78] sm:h-9"
                                    >
                                        {limpiarEtiqueta(enlace.label)}
                                    </span>
                                ),
                            )}
                        </nav>
                    )}
                </div>
            </main>
            <ReunaVistaPrevia
                documento={vistaPrevia}
                onCerrar={() => setVistaPrevia(null)}
            />
        </>
    );
}
