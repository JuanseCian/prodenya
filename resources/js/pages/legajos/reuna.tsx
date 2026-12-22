import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Download, FileArchive, Info } from 'lucide-react';
import { useMemo, useState } from 'react';

import BotonCopiar from '@/components/boton-copiar';
import {
    BotonMarcarCarga,
    EstadoCarga,
    fechaCorta,
} from '@/components/reuna-carga';
import type { CargaReuna } from '@/components/reuna-carga';
import legajosRoutes from '@/routes/legajos';
import reunaRoutes from '@/routes/legajos/reuna';

interface Campo {
    etiqueta: string;
    valor: string;
}

interface Grupo {
    clave: string;
    titulo: string;
    campos: Campo[];
}

interface Documento {
    clave: string;
    tipo: string;
    tipo_etiqueta: string;
    id: number;
    fecha: string | null;
    titulo: string;
    extension: string;
    es_word: boolean;
    descarga_url: string;
    carga: CargaReuna | null;
}

interface Opcion {
    valor: string;
    etiqueta: string;
}

interface Props {
    legajo: {
        id: number;
        numero: string;
        persona: string | null;
        carga: CargaReuna | null;
    };
    ficha: Grupo[];
    documentos: Documento[];
    tipos: Opcion[];
    conversionPdf: boolean;
    puedeMarcar: boolean;
    maximoPaquete: number;
}

type Vista = 'ficha' | 'documentos';

const inputClass =
    'h-11 w-full min-w-0 rounded-md border border-[#D5DDD8] bg-white px-3 text-base text-[#173247] outline-none focus:border-[#2C4A5E] focus:ring-2 focus:ring-[#2C4A5E]/20 sm:h-10 sm:text-sm dark:border-border dark:bg-card dark:text-foreground';

const botonSecundario =
    'inline-flex h-10 items-center justify-center gap-1.5 rounded-md border border-[#D5DDD8] bg-white px-3.5 text-[13px] font-medium text-[#2C4A5E] transition hover:bg-[#F3F6F4] focus-visible:ring-2 focus-visible:ring-[#2C4A5E]/30 focus-visible:outline-none sm:h-9 dark:border-border dark:bg-card dark:text-foreground';

const botonPrimario =
    'inline-flex h-10 items-center justify-center gap-1.5 rounded-md bg-[#2C4A5E] px-3.5 text-[13px] font-semibold text-white transition hover:bg-[#233D4E] focus-visible:ring-2 focus-visible:ring-[#2C4A5E]/30 focus-visible:outline-none sm:h-9';

function formatoDe(documento: Documento, conversionPdf: boolean): string {
    if (documento.es_word) {
        return conversionPdf ? 'PDF' : 'Word';
    }

    return documento.extension.toUpperCase();
}

function textoDelGrupo(grupo: Grupo): string {
    return grupo.campos
        .map((campo) => `${campo.etiqueta}: ${campo.valor}`)
        .join('\n');
}

export default function LegajoReuna({
    legajo,
    ficha,
    documentos,
    tipos,
    conversionPdf,
    puedeMarcar,
    maximoPaquete,
}: Props) {
    const [vista, setVista] = useState<Vista>('ficha');
    const [desde, setDesde] = useState('');
    const [hasta, setHasta] = useState('');
    const [tiposElegidos, setTiposElegidos] = useState<string[]>([]);

    const filtrados = useMemo(
        () =>
            documentos.filter(
                (documento) =>
                    (tiposElegidos.length === 0 ||
                        tiposElegidos.includes(documento.tipo)) &&
                    (!desde || (documento.fecha ?? '') >= desde) &&
                    (!hasta || (documento.fecha ?? '') <= hasta),
            ),
        [documentos, tiposElegidos, desde, hasta],
    );

    const grupos = useMemo(() => {
        const porTipo = new Map<string, Documento[]>();

        for (const documento of filtrados) {
            porTipo.set(documento.tipo_etiqueta, [
                ...(porTipo.get(documento.tipo_etiqueta) ?? []),
                documento,
            ]);
        }

        return [...porTipo.entries()];
    }, [filtrados]);

    const urlPaquete = useMemo(() => {
        const parametros = new URLSearchParams();

        if (desde) {
            parametros.set('desde', desde);
        }

        if (hasta) {
            parametros.set('hasta', hasta);
        }

        tiposElegidos.forEach((tipo) => parametros.append('tipos[]', tipo));
        const consulta = parametros.toString();

        return `${reunaRoutes.paquete.url(legajo.id)}${consulta ? `?${consulta}` : ''}`;
    }, [legajo.id, desde, hasta, tiposElegidos]);

    const paqueteExcedido = filtrados.length > maximoPaquete;
    const sinCargar = documentos.filter((documento) => !documento.carga).length;

    const alternarTipo = (tipo: string) =>
        setTiposElegidos((actuales) =>
            actuales.includes(tipo)
                ? actuales.filter((actual) => actual !== tipo)
                : [...actuales, tipo],
        );

    return (
        <>
            <Head title={`REUNA · ${legajo.numero}`} />
            <main className="admin-page-shell min-h-screen bg-background px-3 py-5 sm:px-6 sm:py-8 lg:px-8">
                <div className="mx-auto max-w-5xl">
                    <Link
                        href={legajosRoutes.show.url(legajo.id)}
                        className="-my-2 inline-flex min-h-10 items-center gap-1.5 text-[13px] font-medium text-[#2C4A5E] hover:underline dark:text-muted-foreground"
                    >
                        <ArrowLeft className="size-4" aria-hidden />
                        Volver al legajo
                    </Link>

                    <header className="mt-3 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <div className="min-w-0">
                            <h1 className="text-2xl leading-[1.25] font-semibold text-[#173247] sm:text-[26px] dark:text-foreground">
                                Preparar para REUNA
                            </h1>
                            <p className="mt-1 text-sm text-[#5d6f78] dark:text-muted-foreground">
                                <span className="font-mono text-[13px]">
                                    {legajo.numero}
                                </span>
                                {legajo.persona && <> · {legajo.persona}</>}
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <EstadoCarga carga={legajo.carga} />
                            {puedeMarcar && (
                                <BotonMarcarCarga
                                    tipo="legajo"
                                    id={legajo.id}
                                    cargado={legajo.carga !== null}
                                />
                            )}
                        </div>
                    </header>

                    {!conversionPdf && (
                        <p className="mt-4 flex items-start gap-2 rounded-lg border border-[#E7DCC2] bg-[#FBF7EE] px-3 py-2.5 text-[13px] text-[#6E5A2E] dark:border-border dark:bg-[#3a3322] dark:text-[#e0cb98]">
                            <Info
                                className="mt-0.5 size-4 shrink-0"
                                aria-hidden
                            />
                            Este servidor no puede pasar documentos a PDF: las
                            actas y fichas se descargan en Word.
                        </p>
                    )}

                    <div
                        role="tablist"
                        aria-label="Secciones"
                        className="mt-6 grid grid-cols-2 gap-1 rounded-lg bg-[#EEF2F0] p-1 sm:inline-grid sm:w-auto dark:bg-muted"
                    >
                        {(
                            [
                                ['ficha', 'Ficha de carga'],
                                [
                                    'documentos',
                                    `Documentos (${documentos.length})`,
                                ],
                            ] as const
                        ).map(([valor, etiqueta]) => (
                            <button
                                key={valor}
                                type="button"
                                role="tab"
                                id={`pestana-${valor}`}
                                aria-selected={vista === valor}
                                aria-controls={`panel-${valor}`}
                                onClick={() => setVista(valor)}
                                className={`h-10 rounded-md px-4 text-[13px] font-medium transition focus-visible:ring-2 focus-visible:ring-[#2C4A5E]/30 focus-visible:outline-none sm:h-9 ${
                                    vista === valor
                                        ? 'bg-white text-[#173247] shadow-sm dark:bg-card dark:text-foreground'
                                        : 'text-[#4D5D64] hover:text-[#173247] dark:text-muted-foreground'
                                }`}
                            >
                                {etiqueta}
                            </button>
                        ))}
                    </div>

                    {vista === 'ficha' ? (
                        <section
                            id="panel-ficha"
                            role="tabpanel"
                            aria-labelledby="pestana-ficha"
                            className="mt-4 space-y-4"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="text-[13px] text-[#5d6f78] dark:text-muted-foreground">
                                    Copiá cada dato y pegalo en el formulario de
                                    REUNA.
                                </p>
                                <a
                                    href={reunaRoutes.ficha.url(legajo.id)}
                                    className={botonSecundario}
                                >
                                    <Download className="size-4" aria-hidden />
                                    Descargar ficha
                                </a>
                            </div>

                            {ficha.map((grupo) => (
                                <article
                                    key={grupo.clave}
                                    className="rounded-xl border border-[#E3E9E5] bg-white dark:border-border dark:bg-card"
                                >
                                    <div className="flex items-center justify-between gap-3 border-b border-[#E3E9E5] px-4 py-3 sm:px-5 dark:border-border">
                                        <h2 className="text-[15px] font-semibold text-[#173247] dark:text-foreground">
                                            {grupo.titulo}
                                        </h2>
                                        <BotonCopiar
                                            texto={textoDelGrupo(grupo)}
                                            etiqueta={`Copiar todo: ${grupo.titulo}`}
                                            conTexto
                                        />
                                    </div>
                                    <dl className="divide-y divide-[#EEF2F0] dark:divide-border">
                                        {grupo.campos.map((campo) => (
                                            <div
                                                key={campo.etiqueta}
                                                className="flex items-start gap-3 px-4 py-2.5 sm:px-5"
                                            >
                                                <div className="min-w-0 flex-1 sm:grid sm:grid-cols-[180px_1fr] sm:gap-4">
                                                    <dt className="text-xs font-medium text-[#5d6f78] dark:text-muted-foreground">
                                                        {campo.etiqueta}
                                                    </dt>
                                                    <dd className="mt-0.5 text-sm break-words whitespace-pre-line text-[#173247] sm:mt-0 dark:text-foreground">
                                                        {campo.valor}
                                                    </dd>
                                                </div>
                                                <BotonCopiar
                                                    texto={campo.valor}
                                                    etiqueta={`Copiar ${campo.etiqueta}`}
                                                />
                                            </div>
                                        ))}
                                    </dl>
                                </article>
                            ))}
                        </section>
                    ) : (
                        <section
                            id="panel-documentos"
                            role="tabpanel"
                            aria-labelledby="pestana-documentos"
                            className="mt-4 space-y-4"
                        >
                            <div className="rounded-xl border border-[#E3E9E5] bg-white p-4 sm:p-5 dark:border-border dark:bg-card">
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <label className="text-xs font-medium text-[#5d6f78] dark:text-muted-foreground">
                                        Desde
                                        <input
                                            type="date"
                                            value={desde}
                                            onChange={(evento) =>
                                                setDesde(evento.target.value)
                                            }
                                            className={`mt-1 ${inputClass}`}
                                        />
                                    </label>
                                    <label className="text-xs font-medium text-[#5d6f78] dark:text-muted-foreground">
                                        Hasta
                                        <input
                                            type="date"
                                            value={hasta}
                                            min={desde || undefined}
                                            onChange={(evento) =>
                                                setHasta(evento.target.value)
                                            }
                                            className={`mt-1 ${inputClass}`}
                                        />
                                    </label>
                                </div>
                                <fieldset className="mt-3">
                                    <legend className="text-xs font-medium text-[#5d6f78] dark:text-muted-foreground">
                                        Tipos
                                    </legend>
                                    <div className="mt-1.5 flex flex-wrap gap-2">
                                        {tipos.map((tipo) => {
                                            const elegido =
                                                tiposElegidos.includes(
                                                    tipo.valor,
                                                );

                                            return (
                                                <button
                                                    key={tipo.valor}
                                                    type="button"
                                                    aria-pressed={elegido}
                                                    onClick={() =>
                                                        alternarTipo(tipo.valor)
                                                    }
                                                    className={`h-10 rounded-md border px-3 text-[13px] font-medium transition sm:h-8 ${
                                                        elegido
                                                            ? 'border-[#2C4A5E] bg-[#2C4A5E] text-white'
                                                            : 'border-[#D5DDD8] bg-white text-[#4D5D64] hover:bg-[#F3F6F4] dark:border-border dark:bg-card dark:text-muted-foreground'
                                                    }`}
                                                >
                                                    {tipo.etiqueta}
                                                </button>
                                            );
                                        })}
                                    </div>
                                </fieldset>
                                <div className="mt-4 flex flex-col gap-2 border-t border-[#EEF2F0] pt-4 sm:flex-row sm:items-center sm:justify-between dark:border-border">
                                    <p className="text-[13px] text-[#5d6f78] dark:text-muted-foreground">
                                        {filtrados.length}{' '}
                                        {filtrados.length === 1
                                            ? 'documento'
                                            : 'documentos'}
                                        {puedeMarcar && (
                                            <> · {sinCargar} sin cargar</>
                                        )}
                                    </p>
                                    {paqueteExcedido ? (
                                        <p className="text-[13px] font-medium text-[#8A3F33]">
                                            Más de {maximoPaquete} documentos:
                                            acotá las fechas o los tipos.
                                        </p>
                                    ) : (
                                        <a
                                            href={urlPaquete}
                                            className={botonPrimario}
                                        >
                                            <FileArchive
                                                className="size-4"
                                                aria-hidden
                                            />
                                            Descargar paquete (ZIP)
                                        </a>
                                    )}
                                </div>
                            </div>

                            {grupos.length === 0 ? (
                                <p className="rounded-xl border border-dashed border-[#D5DDD8] px-4 py-6 text-center text-sm text-[#5d6f78] dark:border-border dark:text-muted-foreground">
                                    No hay documentos con esos filtros.
                                </p>
                            ) : (
                                grupos.map(([etiqueta, lista]) => (
                                    <article
                                        key={etiqueta}
                                        className="rounded-xl border border-[#E3E9E5] bg-white dark:border-border dark:bg-card"
                                    >
                                        <h2 className="border-b border-[#E3E9E5] px-4 py-3 text-[15px] font-semibold text-[#173247] sm:px-5 dark:border-border dark:text-foreground">
                                            {etiqueta}
                                        </h2>
                                        <ul className="divide-y divide-[#EEF2F0] dark:divide-border">
                                            {lista.map((documento) => (
                                                <li
                                                    key={documento.clave}
                                                    className="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:gap-4 sm:px-5"
                                                >
                                                    <div className="min-w-0 flex-1">
                                                        <p className="text-sm font-medium break-words text-[#173247] dark:text-foreground">
                                                            {documento.titulo}
                                                        </p>
                                                        <p className="mt-1 flex flex-wrap items-center gap-2 text-xs text-[#5d6f78] dark:text-muted-foreground">
                                                            <span>
                                                                {fechaCorta(
                                                                    documento.fecha,
                                                                )}
                                                            </span>
                                                            <span className="rounded bg-[#F1F4F2] px-1.5 py-0.5 text-[11px] font-medium text-[#4D5D64] dark:bg-muted dark:text-muted-foreground">
                                                                {formatoDe(
                                                                    documento,
                                                                    conversionPdf,
                                                                )}
                                                            </span>
                                                            <EstadoCarga
                                                                carga={
                                                                    documento.carga
                                                                }
                                                            />
                                                        </p>
                                                    </div>
                                                    <div className="grid grid-cols-2 gap-2 sm:flex">
                                                        <a
                                                            href={
                                                                documento.descarga_url
                                                            }
                                                            className={`${botonSecundario} ${puedeMarcar ? '' : 'col-span-2'}`}
                                                        >
                                                            <Download
                                                                className="size-4"
                                                                aria-hidden
                                                            />
                                                            Descargar
                                                        </a>
                                                        {puedeMarcar && (
                                                            <BotonMarcarCarga
                                                                tipo={
                                                                    documento.tipo
                                                                }
                                                                id={
                                                                    documento.id
                                                                }
                                                                cargado={
                                                                    documento.carga !==
                                                                    null
                                                                }
                                                            />
                                                        )}
                                                    </div>
                                                </li>
                                            ))}
                                        </ul>
                                    </article>
                                ))
                            )}
                        </section>
                    )}
                </div>
            </main>
        </>
    );
}
