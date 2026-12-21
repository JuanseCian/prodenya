import { router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ExternalLink,
    Link2,
    RefreshCw,
} from 'lucide-react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import legajosRoutes from '@/routes/legajos';

export interface ResumenEntramados {
    estado: 'encontrado' | 'sin_legajo' | 'sin_configurar' | 'error';
    consultado_en: string;
    /** La problemática vigente en Prodenya no es la del legajo de Entramados. */
    problematica_distinta?: boolean;
    legajo: {
        id: number;
        numero: string | null;
        url?: string | null;
        problematica?: { id: number; nombre: string } | null;
        sub_problematica?: { id: number; nombre: string } | null;
        fecha_ingreso: string | null;
        organismo: string | null;
        detenido: boolean | null;
        continua_proceso_penal: boolean | null;
        fecha_aprehension: string | null;
        archivado: boolean;
    } | null;
    causas: {
        nombre: string;
        articulo: string | null;
        ipp: string | null;
        fecha: string | null;
        descripcion: string | null;
    }[];
    intervenciones: {
        fecha: string | null;
        tipo: string | null;
        derivacion: string | null;
        descripcion: string | null;
    }[];
}

const fecha = (valor: string | null) =>
    valor
        ? new Intl.DateTimeFormat('es-AR').format(new Date(`${valor}T12:00:00`))
        : '—';

const hora = (valor: string) =>
    new Intl.DateTimeFormat('es-AR', {
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(valor));

/** Los tipos de Entramados vienen como «CATEGORÍA->DETALLE». */
const tipoLegible = (tipo: string | null) =>
    tipo ? tipo.split('->').join(' · ') : 'Sin tipo';

function Dato({ etiqueta, valor }: { etiqueta: string; valor: string }) {
    return (
        <div>
            <dt className="text-[length:calc(0.65rem_+_2px)] font-bold tracking-[0.12em] text-[#56735b] uppercase">
                {etiqueta}
            </dt>
            <dd className="mt-0.5 text-sm text-[#2B2F36]">{valor}</dd>
        </div>
    );
}

function VincularManual({ legajoId }: { legajoId: number }) {
    const form = useForm({ numero_entramados: '' });

    const vincular = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(legajosRoutes.entramados.vincular.url(legajoId), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <form
            onSubmit={vincular}
            className="mt-4 flex flex-col gap-2 border-t border-[#E4E8E5] pt-4 sm:flex-row sm:items-start"
        >
            <label className="grid flex-1 gap-1.5 text-xs font-semibold text-[#2C4A5E]">
                Vincular con un legajo de Entramados
                <input
                    value={form.data.numero_entramados}
                    onChange={(event) =>
                        form.setData('numero_entramados', event.target.value)
                    }
                    placeholder="Número de legajo en Entramados"
                    className="h-11 rounded-lg border border-[#D5D1C6] bg-white px-3 text-sm font-normal text-[#2B2F36] outline-none focus:border-[#2C4A5E] sm:h-9"
                />
                <InputError message={form.errors.numero_entramados} />
            </label>
            <button
                type="submit"
                disabled={
                    form.processing || form.data.numero_entramados.trim() === ''
                }
                className="inline-flex h-11 items-center justify-center gap-1.5 rounded-lg bg-[#2C4A5E] px-3 text-sm font-semibold text-white disabled:opacity-60 sm:mt-[22px] sm:h-9"
            >
                <Link2 size={14} />
                Vincular
            </button>
        </form>
    );
}

/**
 * Datos de responsabilidad penal juvenil traídos de Entramados (solo lectura).
 * Distingue «no tiene legajo allá» de «no se pudo consultar».
 */
export default function EntramadosPenal({
    legajoId,
    resumen,
    puedeVincular,
    tituloClassName,
    fontHeading,
}: {
    legajoId: number;
    resumen: ResumenEntramados;
    puedeVincular: boolean;
    tituloClassName: string;
    fontHeading: string;
}) {
    const legajo = resumen.legajo;

    return (
        <Card className="rounded-2xl border-[#DCE3DF] !bg-white py-0">
            <CardHeader className="border-b border-[#E4E8E5] bg-[#F8FAF9] px-5 py-4">
                <CardTitle
                    className={tituloClassName}
                    style={{ fontFamily: fontHeading }}
                >
                    Responsabilidad penal juvenil · Entramados
                </CardTitle>
                <p className="mt-1 text-xs text-[#5d6f78]">
                    Solo lectura
                    {resumen.estado !== 'sin_configurar' &&
                        ` · Consultado a las ${hora(resumen.consultado_en)}`}
                </p>
            </CardHeader>
            <CardContent className="space-y-5 px-5 py-5">
                {resumen.estado === 'error' && (
                    <p
                        role="alert"
                        className="flex items-start gap-2 rounded-lg border border-[#E8D7DA] bg-[#FCF1F3] px-3 py-2.5 text-sm text-[#9B4553]"
                    >
                        <AlertTriangle size={16} className="mt-0.5 shrink-0" />
                        No se pudo consultar Entramados. Puede haber causas:
                        intentá de nuevo más tarde.
                    </p>
                )}

                {resumen.estado === 'sin_configurar' && (
                    <p className="text-sm text-[#2B2F36]/70">
                        La conexión con Entramados no está configurada.
                    </p>
                )}

                {resumen.estado === 'sin_legajo' && (
                    <p className="text-sm text-[#2B2F36]/70">
                        Sin legajo en Entramados para este DNI. Si existe con
                        otro, vinculalo con su número.
                    </p>
                )}

                {legajo && resumen.problematica_distinta && (
                    <div
                        role="status"
                        className="flex flex-wrap items-start justify-between gap-3 rounded-lg border border-[#E7D3A6] bg-[#FFF8E6] px-3 py-2.5 text-sm text-[#5F4310]"
                    >
                        <p className="min-w-0 flex-1">
                            En Entramados la problemática es{' '}
                            <strong>
                                {legajo.problematica?.nombre}
                                {legajo.sub_problematica &&
                                    ` · ${legajo.sub_problematica.nombre}`}
                            </strong>
                            , distinta de la de este legajo.
                        </p>
                        {puedeVincular && (
                            <button
                                type="button"
                                onClick={() => {
                                    if (
                                        window.confirm(
                                            '¿Actualizar la problemática de este legajo con la de Entramados? Queda en el historial.',
                                        )
                                    ) {
                                        router.post(
                                            legajosRoutes.entramados.problematica.url(
                                                legajoId,
                                            ),
                                            {},
                                            { preserveScroll: true },
                                        );
                                    }
                                }}
                                className="inline-flex h-11 shrink-0 items-center gap-1.5 rounded-lg bg-[#8A5D10] px-3 text-xs font-semibold text-white hover:bg-[#6F4A0C] sm:h-8"
                            >
                                <RefreshCw size={13} />
                                Usar la de Entramados
                            </button>
                        )}
                    </div>
                )}

                {legajo && (
                    <>
                        <dl className="grid gap-3 sm:grid-cols-3">
                            <Dato
                                etiqueta="Legajo"
                                valor={legajo.numero ?? '—'}
                            />
                            <Dato
                                etiqueta="Ingreso"
                                valor={fecha(legajo.fecha_ingreso)}
                            />
                            <Dato
                                etiqueta="Organismo"
                                valor={legajo.organismo ?? '—'}
                            />
                            {legajo.problematica && (
                                <div className="sm:col-span-3">
                                    <Dato
                                        etiqueta="Problemática en Entramados"
                                        valor={`${legajo.problematica.nombre}${
                                            legajo.sub_problematica
                                                ? ` · ${legajo.sub_problematica.nombre}`
                                                : ''
                                        }`}
                                    />
                                </div>
                            )}
                        </dl>
                        {legajo.url && (
                            <a
                                href={legajo.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-[#2C4A5E] underline sm:min-h-0 sm:no-underline sm:hover:underline"
                            >
                                Ver el legajo en Entramados
                                <ExternalLink size={13} />
                            </a>
                        )}
                        <div className="flex flex-wrap gap-2">
                            <Badge
                                className={`border-0 ${legajo.archivado ? 'bg-[#F1F3F2] text-[#5F6B66]' : 'bg-[#EDF6F0] text-[#2F6B4F]'}`}
                            >
                                {legajo.archivado ? 'Archivado' : 'Activo'}
                            </Badge>
                            {legajo.detenido && (
                                <Badge className="border-0 bg-[#FCF1F3] text-[#9B4553]">
                                    Detenido
                                    {legajo.fecha_aprehension &&
                                        ` desde ${fecha(legajo.fecha_aprehension)}`}
                                </Badge>
                            )}
                            {legajo.continua_proceso_penal && (
                                <Badge className="border-0 bg-[#FDF5E6] text-[#8A5D10]">
                                    Continúa el proceso penal
                                </Badge>
                            )}
                        </div>

                        <section>
                            <h4 className="text-sm font-semibold text-[#2C4A5E]">
                                Causas penales
                            </h4>
                            {resumen.causas.length > 0 ? (
                                <ul className="mt-2 grid gap-2">
                                    {resumen.causas.map((causa, indice) => (
                                        <li
                                            key={`${causa.ipp}-${indice}`}
                                            className="rounded-lg border border-[#E4E8E5] bg-[#F8FAF9] p-3"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <span className="text-sm font-semibold text-[#2B2F36]">
                                                    {causa.nombre}
                                                </span>
                                                {causa.articulo && (
                                                    <Badge className="border-0 bg-[#EDF3EF] text-[#2C4A5E]">
                                                        Art. {causa.articulo}
                                                    </Badge>
                                                )}
                                            </div>
                                            <p className="mt-1 text-xs text-[#2B2F36]/70">
                                                {[
                                                    causa.ipp &&
                                                        `IPP ${causa.ipp}`,
                                                    causa.fecha &&
                                                        fecha(causa.fecha),
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </p>
                                            {causa.descripcion && (
                                                <p className="mt-1.5 text-sm text-[#2B2F36]/80">
                                                    {causa.descripcion}
                                                </p>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="mt-2 text-sm text-[#2B2F36]/70">
                                    Sin causas registradas en Entramados.
                                </p>
                            )}
                        </section>

                        <section>
                            <h4 className="text-sm font-semibold text-[#2C4A5E]">
                                Intervenciones en Entramados
                            </h4>
                            {resumen.intervenciones.length > 0 ? (
                                <ol className="mt-2 space-y-3 border-l border-[#E4E8E5] pl-4">
                                    {resumen.intervenciones.map(
                                        (intervencion, indice) => (
                                            <li
                                                key={`${intervencion.fecha}-${indice}`}
                                                className="text-sm"
                                            >
                                                <p className="text-xs text-[#616c7c]">
                                                    {fecha(intervencion.fecha)}
                                                    {intervencion.derivacion &&
                                                        ` · ${intervencion.derivacion}`}
                                                </p>
                                                <p className="font-medium text-[#173247]">
                                                    {tipoLegible(
                                                        intervencion.tipo,
                                                    )}
                                                </p>
                                                {intervencion.descripcion && (
                                                    <p className="mt-0.5 text-[#2B2F36]/75">
                                                        {
                                                            intervencion.descripcion
                                                        }
                                                    </p>
                                                )}
                                            </li>
                                        ),
                                    )}
                                </ol>
                            ) : (
                                <p className="mt-2 text-sm text-[#2B2F36]/70">
                                    Sin intervenciones registradas en
                                    Entramados.
                                </p>
                            )}
                        </section>
                    </>
                )}

                {puedeVincular &&
                    (resumen.estado === 'sin_legajo' ||
                        resumen.estado === 'encontrado') && (
                        <VincularManual legajoId={legajoId} />
                    )}
            </CardContent>
        </Card>
    );
}
