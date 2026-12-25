import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, FileUp, Paperclip, Save } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';

import ActaHoja from '@/components/acta-hoja';
import type { DatosActa, TipoActa } from '@/components/acta-hoja';
import ActaHojaLectura from '@/components/acta-hoja-lectura';
import type { HojaActaGuardada } from '@/components/acta-hoja-lectura';
import type {
    DatosPlanilla,
    MiembroGrupo,
    TipoPlanilla,
} from '@/components/auh-planilla-dialog';
import AuhPlanillaHoja from '@/components/auh-planilla-hoja';
import type { FirmaEnCurso } from '@/components/auh-planilla-hoja';
import FirmaDigital from '@/components/firma-digital';
import FirmaGuardada from '@/components/firma-guardada';
import ResumenErrores from '@/components/resumen-errores';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';

interface LegajoResumen {
    id: number;
    persona_id: number;
    numero_legajo: string;
    persona: string | null;
}

interface Opcion {
    id: number;
    nombre: string;
    /** Tipo de acta que genera este tipo de intervención, si genera alguno. */
    acta?: string | null;
}

interface ConfigActa {
    label: string;
    esAuh: boolean;
    tipoAuh: TipoPlanilla | null;
    firmantes: Record<string, string>;
    datos: DatosActa | DatosPlanilla;
}

interface ActaExistente {
    etiqueta: string;
    firmado: boolean;
    requiere_firma: boolean;
    descarga_url: string;
    vista_url: string;
}

interface HojaActa {
    tipo: string | null;
    datos: (DatosActa & DatosPlanilla) | null;
    firmas: Record<string, FirmaEnCurso>;
}

const miembroVacio: MiembroGrupo = {
    nombre: '',
    vinculo: '',
    fecha_relacion: '',
    dni: '',
    fecha_nacimiento: '',
};

/** Roles del acta que firma el equipo: se proponen con el operador/a. */
const FIRMANTES_DEL_SERVICIO = ['equipo', 'autoridad'];

interface Profesional {
    id: number;
    name: string;
    profesion: string | null;
}

interface Adjunto {
    id: number;
    nombre: string;
    tamanio: number | null;
}

interface LegajoRelacionado {
    id: number;
    numero_legajo: string;
    persona: string | null;
}

export interface IntervencionInicial {
    id: number;
    fecha_intervencion: string;
    hora_intervencion: string;
    tipo_intervencion_id: number;
    profesional_id: number;
    detalle: string;
    firma_nombre: string;
    firma_aclaracion: string;
    tiene_firma_responsable: boolean;
    firma_entrevistado_nombre: string | null;
    firma_entrevistado_aclaracion: string | null;
    tiene_firma_entrevistado: boolean;
}

interface Props {
    legajo: LegajoResumen;
    tipos: Opcion[];
    profesionales: Profesional[];
    profesionalPorDefecto?: number;
    hoy: string;
    horaAhora: string;
    intervencion?: IntervencionInicial;
    adjuntos?: Adjunto[];
    legajosRelacionados?: LegajoRelacionado[];
    /** Configuración de cada tipo de acta (solo al crear). */
    actas?: Record<string, ConfigActa>;
    /** Acta ya generada por esta intervención (al editar). */
    acta?: ActaExistente | null;
    /** Hoja del acta guardada (al editar): editable mientras no tenga firmas. */
    actaHoja?: HojaActaGuardada | null;
    /** Barrios que se pueden elegir en las actas. */
    barrios?: string[];
    escuelas?: string[];
}

interface FormData {
    fecha_intervencion: string;
    hora_intervencion: string;
    tipo_intervencion_id: string;
    profesional_id: string;
    detalle: string;
    firma_nombre: string;
    firma_aclaracion: string;
    firma_responsable_dibujo: string;
    firma_responsable_archivo: File | null;
    firma_entrevistado_nombre: string;
    firma_entrevistado_aclaracion: string;
    firma_entrevistado_dibujo: string;
    firma_entrevistado_archivo: File | null;
    archivos: File[];
    legajos_destino_ids: string[];
}

const ETIQUETAS: Record<string, string> = {
    fecha_intervencion: 'Fecha',
    hora_intervencion: 'Horario',
    tipo_intervencion_id: 'Tipo',
    profesional_id: 'Profesional',
    detalle: 'Detalle',
    firma_nombre: 'Firma',
    firma_aclaracion: 'Aclaración',
    firma_responsable_digital: 'Firma digital del responsable',
    firma_entrevistado_digital: 'Firma digital del entrevistado',
};

const inputClass =
    'mt-2 block h-11 w-full rounded-lg border border-[#D5D1C6] bg-white px-3 text-sm text-[#2B2F36] outline-none transition placeholder:text-[#616c7c]/80 focus:border-[#2C4A5E] focus:ring-2 focus:ring-[#2C4A5E]/20';

export default function IntervencionForm({
    legajo,
    tipos,
    profesionales,
    profesionalPorDefecto,
    hoy,
    horaAhora,
    intervencion,
    adjuntos = [],
    legajosRelacionados = [],
    actas = {},
    acta = null,
    actaHoja = null,
    barrios = [],
    escuelas = [],
}: Props) {
    const editando = Boolean(intervencion);
    const { data, setData, post, put, processing, errors, transform } =
        useForm<FormData>({
            fecha_intervencion: intervencion?.fecha_intervencion ?? hoy,
            hora_intervencion: intervencion?.hora_intervencion ?? horaAhora,
            tipo_intervencion_id: intervencion
                ? String(intervencion.tipo_intervencion_id)
                : '',
            profesional_id: intervencion
                ? String(intervencion.profesional_id)
                : String(profesionalPorDefecto ?? ''),
            detalle: intervencion?.detalle ?? '',
            firma_nombre: intervencion?.firma_nombre ?? '',
            firma_aclaracion: intervencion?.firma_aclaracion ?? '',
            firma_responsable_dibujo: '',
            firma_responsable_archivo: null,
            firma_entrevistado_nombre:
                intervencion?.firma_entrevistado_nombre ?? '',
            firma_entrevistado_aclaracion:
                intervencion?.firma_entrevistado_aclaracion ?? '',
            firma_entrevistado_dibujo: '',
            firma_entrevistado_archivo: null,
            archivos: [],
            legajos_destino_ids: [],
        });

    // Al editar, un acta sin firmas se corrige en su misma hoja; con firmas queda de solo lectura.
    const actaEditable = editando && actaHoja?.editable ? actaHoja : null;
    const actasDisponibles: Record<string, ConfigActa> = actaEditable
        ? {
              [actaEditable.tipo]: {
                  label: actaEditable.etiqueta,
                  esAuh: false,
                  tipoAuh: null,
                  firmantes: actaEditable.firmantes,
                  datos: actaEditable.datos as unknown as DatosActa,
              },
          }
        : actas;
    const tipoActa = editando
        ? (actaEditable?.tipo ?? null)
        : (tipos.find((tipo) => String(tipo.id) === data.tipo_intervencion_id)
              ?.acta ?? null);
    const configActa = tipoActa ? actasDisponibles[tipoActa] : undefined;

    const hojaInicial = (tipo: string | null): HojaActa => {
        const config = tipo ? actasDisponibles[tipo] : undefined;

        if (!tipo || !config) {
            return { tipo, datos: null, firmas: {} };
        }

        const datos = {
            ...(config.datos as DatosActa & DatosPlanilla),
            fecha: data.fecha_intervencion,
            ...(config.esAuh ? {} : { hora: data.hora_intervencion }),
        };

        if (config.esAuh) {
            datos.grupo_familiar = [
                ...(datos.grupo_familiar ?? []),
                ...Array.from(
                    {
                        length: Math.max(
                            0,
                            5 - (datos.grupo_familiar?.length ?? 0),
                        ),
                    },
                    () => ({ ...miembroVacio }),
                ),
            ];
        }

        return {
            tipo,
            datos,
            firmas: Object.fromEntries(
                Object.keys(config.firmantes).map((rol) => [
                    rol,
                    {
                        nombre: FIRMANTES_DEL_SERVICIO.includes(rol)
                            ? ((config.datos as DatosActa).operador ?? '')
                            : '',
                        dibujo: '',
                    },
                ]),
            ),
        };
    };

    const [hoja, setHoja] = useState<HojaActa>(() => hojaInicial(tipoActa));

    // Al cambiar de tipo, la hoja del acta se reinicia con los datos del nuevo tipo.
    if (hoja.tipo !== tipoActa) {
        setHoja(hojaInicial(tipoActa));
    }

    const setDatoActa = (campo: string, valor: unknown) => {
        setHoja((actual) =>
            actual.datos
                ? { ...actual, datos: { ...actual.datos, [campo]: valor } }
                : actual,
        );

        if (campo === 'fecha' && typeof valor === 'string' && valor) {
            setData('fecha_intervencion', valor);
        }

        if (campo === 'hora' && typeof valor === 'string' && valor) {
            setData('hora_intervencion', valor);
        }
    };

    const setFirmaActa = (
        rol: string,
        campo: keyof FirmaEnCurso,
        valor: string,
    ) =>
        setHoja((actual) => ({
            ...actual,
            firmas: {
                ...actual.firmas,
                [rol]: { ...actual.firmas[rol], [campo]: valor },
            },
        }));

    // El responsable del acta es el profesional elegido: figura como operador/a y firma por el Servicio.
    const nombreProfesional =
        profesionales.find(
            (profesional) => String(profesional.id) === data.profesional_id,
        )?.name ?? '';

    const erroresActa = Object.fromEntries(
        Object.entries(errors as Record<string, string>)
            .filter(([campo]) => campo.startsWith('acta.'))
            .map(([campo, mensaje]) => [campo.slice(5), mensaje]),
    );

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        transform((datos) =>
            tipoActa && hoja.datos
                ? {
                      ...datos,
                      detalle: '',
                      firma_nombre: '',
                      firma_aclaracion: '',
                      acta: JSON.parse(
                          JSON.stringify({
                              ...hoja.datos,
                              firmas: hoja.firmas,
                          }),
                      ),
                  }
                : datos,
        );

        const options = {
            forceFormData: true,
            preserveScroll: true,
        } as const;

        if (intervencion) {
            put(
                `/legajos/${legajo.id}/intervenciones/${intervencion.id}`,
                options,
            );

            return;
        }

        post(`/legajos/${legajo.id}/intervenciones`, options);
    };

    return (
        <>
            <Head title={`${editando ? 'Editar' : 'Nueva'} intervención`} />

            <main className="min-h-screen bg-[#F4F6F5] px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
                <div className="mx-auto max-w-6xl">
                    <div className="mb-6 sm:mb-7">
                        <div className="min-w-0">
                            <Link
                                href={`/legajos/${legajo.id}`}
                                className="mb-2 inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-[#2C4A5E] transition hover:text-[#173247] hover:underline"
                            >
                                <ArrowLeft size={15} />
                                Volver al legajo
                            </Link>
                            <h1 className="text-3xl font-semibold tracking-tight text-[#173247] sm:text-4xl">
                                {editando
                                    ? 'Editar intervención'
                                    : 'Nueva intervención'}
                            </h1>
                            <p className="mt-2 text-sm break-words text-[#2B2F36]/80">
                                <span className="font-mono font-semibold text-[#2C4A5E]">
                                    {legajo.numero_legajo}
                                </span>
                                {' · '}
                                {legajo.persona ?? 'Persona sin asociar'}
                            </p>
                        </div>
                    </div>

                    <ResumenErrores
                        errors={errors as Record<string, string>}
                        etiquetas={ETIQUETAS}
                        floating
                    />

                    <form onSubmit={submit} className="space-y-5">
                        <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1.65fr)_minmax(270px,0.75fr)]">
                            <div className="space-y-5">
                                <Card className="gap-0 overflow-hidden border-[#DCE3DF] !bg-white py-0 shadow-sm">
                                    <CardHeader className="border-b border-[#E4E8E5] bg-[#F8FAF9] px-4 py-4 sm:px-6">
                                        <CardTitle className="text-base text-[#2C4A5E]">
                                            Datos de la intervención
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="px-4 py-5 sm:px-6">
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div>
                                                <Label htmlFor="fecha_intervencion">
                                                    Fecha
                                                </Label>
                                                <div>
                                                    <input
                                                        id="fecha_intervencion"
                                                        type="date"
                                                        max={hoy}
                                                        value={
                                                            data.fecha_intervencion
                                                        }
                                                        onChange={(event) => {
                                                            setData(
                                                                'fecha_intervencion',
                                                                event.target
                                                                    .value,
                                                            );
                                                            setHoja((actual) =>
                                                                actual.datos
                                                                    ? {
                                                                          ...actual,
                                                                          datos: {
                                                                              ...actual.datos,
                                                                              fecha: event
                                                                                  .target
                                                                                  .value,
                                                                          },
                                                                      }
                                                                    : actual,
                                                            );
                                                        }}
                                                        className={inputClass}
                                                    />
                                                </div>
                                            </div>
                                            <div>
                                                <Label htmlFor="hora_intervencion">
                                                    Horario
                                                </Label>
                                                <div>
                                                    <input
                                                        id="hora_intervencion"
                                                        type="time"
                                                        value={
                                                            data.hora_intervencion
                                                        }
                                                        onChange={(event) => {
                                                            setData(
                                                                'hora_intervencion',
                                                                event.target
                                                                    .value,
                                                            );
                                                            setHoja((actual) =>
                                                                actual.datos &&
                                                                !configActa?.esAuh
                                                                    ? {
                                                                          ...actual,
                                                                          datos: {
                                                                              ...actual.datos,
                                                                              hora: event
                                                                                  .target
                                                                                  .value,
                                                                          },
                                                                      }
                                                                    : actual,
                                                            );
                                                        }}
                                                        className={inputClass}
                                                    />
                                                </div>
                                            </div>
                                            <div>
                                                <Label htmlFor="tipo_intervencion_id">
                                                    Tipo de registro
                                                </Label>
                                                <select
                                                    id="tipo_intervencion_id"
                                                    disabled={Boolean(acta)}
                                                    value={
                                                        data.tipo_intervencion_id
                                                    }
                                                    onChange={(event) =>
                                                        setData(
                                                            'tipo_intervencion_id',
                                                            event.target.value,
                                                        )
                                                    }
                                                    className={inputClass}
                                                >
                                                    <option value="">
                                                        Seleccionar tipo…
                                                    </option>
                                                    {tipos
                                                        .filter(
                                                            (tipo) =>
                                                                !editando ||
                                                                !tipo.acta ||
                                                                String(
                                                                    tipo.id,
                                                                ) ===
                                                                    data.tipo_intervencion_id,
                                                        )
                                                        .map((tipo) => (
                                                            <option
                                                                key={tipo.id}
                                                                value={tipo.id}
                                                            >
                                                                {tipo.nombre}
                                                            </option>
                                                        ))}
                                                </select>
                                            </div>
                                            <div>
                                                <Label htmlFor="profesional_id">
                                                    Profesional responsable
                                                </Label>
                                                <select
                                                    id="profesional_id"
                                                    value={data.profesional_id}
                                                    onChange={(event) =>
                                                        setData(
                                                            'profesional_id',
                                                            event.target.value,
                                                        )
                                                    }
                                                    className={inputClass}
                                                >
                                                    <option value="">
                                                        Seleccionar profesional…
                                                    </option>
                                                    {profesionales.map(
                                                        (profesional) => (
                                                            <option
                                                                key={
                                                                    profesional.id
                                                                }
                                                                value={
                                                                    profesional.id
                                                                }
                                                            >
                                                                {
                                                                    profesional.name
                                                                }
                                                                {profesional.profesion
                                                                    ? ` · ${profesional.profesion}`
                                                                    : ''}
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                            </div>
                                        </div>

                                        {tipoActa || actaHoja ? (
                                            <p className="mt-5 border-t border-[#E4E8E5] pt-5 text-sm text-[#616c7c]">
                                                {tipoActa
                                                    ? 'Se registra con su acta: completala abajo.'
                                                    : 'El detalle es el del acta, que se muestra abajo.'}
                                            </p>
                                        ) : (
                                            <div className="mt-5 border-t border-[#E4E8E5] pt-5">
                                                <div className="mb-2 flex items-center justify-between gap-3">
                                                    <Label htmlFor="detalle">
                                                        Detalle / evolución
                                                    </Label>
                                                    <span className="text-xs text-[#616c7c]">
                                                        Obligatorio
                                                    </span>
                                                </div>
                                                <textarea
                                                    id="detalle"
                                                    rows={8}
                                                    value={data.detalle}
                                                    onChange={(event) =>
                                                        setData(
                                                            'detalle',
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="block min-h-44 w-full resize-y rounded-lg border border-[#D5D1C6] bg-white px-3.5 py-3 text-sm leading-6 text-[#2B2F36] transition outline-none placeholder:text-[#616c7c]/80 focus:border-[#2C4A5E] focus:ring-2 focus:ring-[#2C4A5E]/20"
                                                    placeholder="Describí la actuación, comunicación, acuerdo o situación registrada."
                                                />
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>

                                {tipoActa && configActa && hoja.datos && (
                                    <Card className="gap-0 overflow-hidden border-[#DCE3DF] !bg-white py-0 shadow-sm">
                                        <CardHeader className="border-b border-[#E4E8E5] bg-[#F8FAF9] px-4 py-4 sm:px-6">
                                            <CardTitle className="text-base text-[#2C4A5E]">
                                                {configActa.esAuh
                                                    ? `Planilla de AUH: ${configActa.label}`
                                                    : configActa.label}
                                            </CardTitle>
                                            <p className="mt-1 text-xs text-[#616c7c]">
                                                {editando
                                                    ? 'Corregí los espacios resaltados y firmá si corresponde.'
                                                    : 'Completá los espacios resaltados y firmá sobre cada línea.'}
                                            </p>
                                        </CardHeader>
                                        <CardContent className="bg-[#EEF1EF] px-2 py-5 sm:px-5">
                                            {configActa.esAuh &&
                                            configActa.tipoAuh ? (
                                                <AuhPlanillaHoja
                                                    barrios={barrios}
                                                    tipo={configActa.tipoAuh}
                                                    datos={hoja.datos}
                                                    firmas={hoja.firmas}
                                                    errores={erroresActa}
                                                    set={(campo, valor) =>
                                                        setDatoActa(
                                                            campo,
                                                            valor,
                                                        )
                                                    }
                                                    setResponsable={(
                                                        campo,
                                                        valor,
                                                    ) =>
                                                        setHoja((actual) =>
                                                            actual.datos
                                                                ? {
                                                                      ...actual,
                                                                      datos: {
                                                                          ...actual.datos,
                                                                          responsable:
                                                                              {
                                                                                  ...actual
                                                                                      .datos
                                                                                      .responsable,
                                                                                  [campo]:
                                                                                      valor,
                                                                              },
                                                                      },
                                                                  }
                                                                : actual,
                                                        )
                                                    }
                                                    setMiembro={(
                                                        index,
                                                        campo,
                                                        valor,
                                                    ) =>
                                                        setDatoActa(
                                                            'grupo_familiar',
                                                            hoja.datos!.grupo_familiar.map(
                                                                (miembro, i) =>
                                                                    i === index
                                                                        ? {
                                                                              ...miembro,
                                                                              [campo]:
                                                                                  valor,
                                                                          }
                                                                        : miembro,
                                                            ),
                                                        )
                                                    }
                                                    agregarMiembro={() =>
                                                        setDatoActa(
                                                            'grupo_familiar',
                                                            [
                                                                ...hoja.datos!
                                                                    .grupo_familiar,
                                                                {
                                                                    ...miembroVacio,
                                                                },
                                                            ],
                                                        )
                                                    }
                                                    quitarMiembro={(index) =>
                                                        setDatoActa(
                                                            'grupo_familiar',
                                                            hoja.datos!.grupo_familiar.filter(
                                                                (_, i) =>
                                                                    i !== index,
                                                            ),
                                                        )
                                                    }
                                                    setFirma={setFirmaActa}
                                                />
                                            ) : (
                                                <ActaHoja
                                                    responsableFijo={
                                                        nombreProfesional
                                                    }
                                                    barrios={barrios}
                                                    escuelas={escuelas}
                                                    tipo={tipoActa as TipoActa}
                                                    datos={hoja.datos}
                                                    legajoNumero={
                                                        legajo.numero_legajo
                                                    }
                                                    firmas={hoja.firmas}
                                                    errores={erroresActa}
                                                    set={(campo, valor) =>
                                                        setDatoActa(
                                                            campo,
                                                            valor,
                                                        )
                                                    }
                                                    setFirma={setFirmaActa}
                                                />
                                            )}
                                        </CardContent>
                                    </Card>
                                )}

                                {actaHoja && !actaHoja.editable && (
                                    <Card className="gap-0 overflow-hidden border-[#DCE3DF] !bg-white py-0 shadow-sm">
                                        <CardHeader className="border-b border-[#E4E8E5] bg-[#F8FAF9] px-4 py-4 sm:px-6">
                                            <CardTitle className="text-base text-[#2C4A5E]">
                                                {actaHoja.etiqueta}
                                            </CardTitle>
                                            <p className="mt-1 text-xs text-[#616c7c]">
                                                Tiene firmas y no se puede
                                                modificar. Para otra acta,
                                                registrá una nueva intervención.
                                            </p>
                                        </CardHeader>
                                        <CardContent className="bg-[#EEF1EF] px-2 py-5 sm:px-5">
                                            <ActaHojaLectura hoja={actaHoja} />
                                        </CardContent>
                                    </Card>
                                )}

                                {!editando &&
                                    legajosRelacionados.length > 0 && (
                                        <Card className="gap-0 overflow-hidden border-[#DCE3DF] !bg-white py-0 shadow-sm">
                                            <CardHeader className="border-b border-[#E4E8E5] bg-[#F8FAF9] px-4 py-4 sm:px-6">
                                                <CardTitle className="text-base text-[#2C4A5E]">
                                                    Copiar en otros legajos
                                                </CardTitle>
                                                <p className="mt-1 text-xs text-[#616c7c]">
                                                    {tipoActa
                                                        ? 'Cada legajo elegido recibe su propia copia del acta firmada.'
                                                        : 'Se crea una copia independiente, sin firmas.'}
                                                </p>
                                            </CardHeader>
                                            <CardContent className="px-4 py-5 sm:px-6">
                                                <div className="grid gap-2 sm:grid-cols-2">
                                                    {legajosRelacionados.map(
                                                        (relacionado) => {
                                                            const value =
                                                                String(
                                                                    relacionado.id,
                                                                );
                                                            const checked =
                                                                data.legajos_destino_ids.includes(
                                                                    value,
                                                                );

                                                            return (
                                                                <label
                                                                    key={
                                                                        relacionado.id
                                                                    }
                                                                    className="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border border-[#DCE3DF] bg-[#FBFCFB] px-3 py-2.5 transition hover:border-[#2C4A5E]/40"
                                                                >
                                                                    <input
                                                                        type="checkbox"
                                                                        checked={
                                                                            checked
                                                                        }
                                                                        onChange={() =>
                                                                            setData(
                                                                                'legajos_destino_ids',
                                                                                checked
                                                                                    ? data.legajos_destino_ids.filter(
                                                                                          (
                                                                                              id,
                                                                                          ) =>
                                                                                              id !==
                                                                                              value,
                                                                                      )
                                                                                    : [
                                                                                          ...data.legajos_destino_ids,
                                                                                          value,
                                                                                      ],
                                                                            )
                                                                        }
                                                                        className="h-4 w-4 rounded border-[#B9C5BD] text-[#2C4A5E] focus:ring-[#2C4A5E]/30"
                                                                    />
                                                                    <span className="min-w-0">
                                                                        <span className="block truncate text-sm font-semibold text-[#2C4A5E]">
                                                                            {relacionado.persona ??
                                                                                'Persona sin nombre'}
                                                                        </span>
                                                                        <span className="mt-0.5 block font-mono text-xs text-[#616c7c]">
                                                                            {
                                                                                relacionado.numero_legajo
                                                                            }
                                                                        </span>
                                                                    </span>
                                                                </label>
                                                            );
                                                        },
                                                    )}
                                                </div>
                                            </CardContent>
                                        </Card>
                                    )}

                                {editando &&
                                    !tipoActa &&
                                    !actaHoja &&
                                    intervencion && (
                                        <Card className="gap-0 overflow-hidden border-[#DCE3DF] !bg-white py-0 shadow-sm">
                                            <CardHeader className="border-b border-[#E4E8E5] bg-[#F8FAF9] px-4 py-4 sm:px-6">
                                                <CardTitle className="text-base text-[#2C4A5E]">
                                                    Firmas
                                                </CardTitle>
                                                <p className="mt-1 text-xs text-[#616c7c]">
                                                    No se modifican al editar.
                                                </p>
                                            </CardHeader>
                                            <CardContent className="grid gap-4 px-5 py-5 sm:grid-cols-2 sm:px-6">
                                                <FirmaGuardada
                                                    titulo="Responsable"
                                                    nombre={
                                                        intervencion.firma_nombre
                                                    }
                                                    aclaracion={
                                                        intervencion.firma_aclaracion
                                                    }
                                                    url={
                                                        intervencion.tiene_firma_responsable
                                                            ? `/legajos/${legajo.id}/intervenciones/${intervencion.id}/firma/responsable/descargar`
                                                            : null
                                                    }
                                                />
                                                {(intervencion.tiene_firma_entrevistado ||
                                                    intervencion.firma_entrevistado_nombre) && (
                                                    <FirmaGuardada
                                                        titulo="Entrevistado"
                                                        nombre={
                                                            intervencion.firma_entrevistado_nombre
                                                        }
                                                        aclaracion={
                                                            intervencion.firma_entrevistado_aclaracion
                                                        }
                                                        url={
                                                            intervencion.tiene_firma_entrevistado
                                                                ? `/legajos/${legajo.id}/intervenciones/${intervencion.id}/firma/entrevistado/descargar`
                                                                : null
                                                        }
                                                    />
                                                )}
                                            </CardContent>
                                        </Card>
                                    )}

                                {!tipoActa && !editando && (
                                    <Card className="gap-0 overflow-hidden border-[#DCE3DF] !bg-white py-0 shadow-sm">
                                        <CardHeader className="border-b border-[#E4E8E5] bg-[#F8FAF9] px-4 py-4 sm:px-6">
                                            <CardTitle className="text-base text-[#2C4A5E]">
                                                Firmas
                                            </CardTitle>
                                        </CardHeader>
                                        <CardContent className="grid gap-5 px-4 py-5 sm:px-6 lg:grid-cols-2">
                                            <section className="rounded-xl border border-[#DCE3DF] bg-[#FBFCFB] p-4 sm:p-5">
                                                <div className="mb-4 flex items-center justify-between gap-3">
                                                    <h3 className="text-sm font-semibold text-[#2C4A5E]">
                                                        Responsable
                                                    </h3>
                                                    <span className="rounded-full bg-[#FCEBD7] px-2 py-0.5 text-xs font-semibold text-[#8A5D10]">
                                                        Obligatoria
                                                    </span>
                                                </div>
                                                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                                                    <div>
                                                        <Label htmlFor="firma_nombre">
                                                            Nombre completo
                                                        </Label>
                                                        <input
                                                            id="firma_nombre"
                                                            value={
                                                                data.firma_nombre
                                                            }
                                                            onChange={(event) =>
                                                                setData(
                                                                    'firma_nombre',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            className={
                                                                inputClass
                                                            }
                                                            placeholder="Nombre y apellido"
                                                        />
                                                    </div>
                                                    <div>
                                                        <Label htmlFor="firma_aclaracion">
                                                            Cargo / aclaración
                                                        </Label>
                                                        <input
                                                            id="firma_aclaracion"
                                                            value={
                                                                data.firma_aclaracion
                                                            }
                                                            onChange={(event) =>
                                                                setData(
                                                                    'firma_aclaracion',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            className={
                                                                inputClass
                                                            }
                                                            placeholder="Cargo o función"
                                                        />
                                                    </div>
                                                </div>
                                                <div className="mt-4">
                                                    <FirmaDigital
                                                        label="Dibujar firma"
                                                        permitirFirmaGuardada
                                                        value={
                                                            data.firma_responsable_dibujo
                                                        }
                                                        onChange={(value) =>
                                                            setData(
                                                                'firma_responsable_dibujo',
                                                                value,
                                                            )
                                                        }
                                                    />
                                                </div>
                                                <label className="mt-3 flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-[#DCE3DF] bg-white px-3 text-xs font-semibold text-[#2C4A5E] transition hover:border-[#2C4A5E]/40 hover:bg-[#F5F8F6]">
                                                    <FileUp size={15} />
                                                    <span className="truncate">
                                                        {data.firma_responsable_archivo
                                                            ? data
                                                                  .firma_responsable_archivo
                                                                  .name
                                                            : 'Subir archivo de firma'}
                                                    </span>
                                                    <input
                                                        type="file"
                                                        accept=".png,.jpg,.jpeg,.pdf"
                                                        className="sr-only"
                                                        onChange={(event) =>
                                                            setData(
                                                                'firma_responsable_archivo',
                                                                event.target
                                                                    .files?.[0] ??
                                                                    null,
                                                            )
                                                        }
                                                    />
                                                </label>
                                            </section>

                                            <section className="rounded-xl border border-[#DCE3DF] bg-[#FBFCFB] p-4 sm:p-5">
                                                <div className="mb-4 flex items-center justify-between gap-3">
                                                    <h3 className="text-sm font-semibold text-[#2C4A5E]">
                                                        Entrevistado
                                                    </h3>
                                                    <span className="rounded-full bg-[#EEF0ED] px-2 py-0.5 text-xs font-semibold text-[#616c7c]">
                                                        Opcional
                                                    </span>
                                                </div>
                                                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                                                    <div>
                                                        <Label htmlFor="firma_entrevistado_nombre">
                                                            Nombre completo
                                                        </Label>
                                                        <input
                                                            id="firma_entrevistado_nombre"
                                                            value={
                                                                data.firma_entrevistado_nombre
                                                            }
                                                            onChange={(event) =>
                                                                setData(
                                                                    'firma_entrevistado_nombre',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            className={
                                                                inputClass
                                                            }
                                                            placeholder="Nombre y apellido"
                                                        />
                                                    </div>
                                                    <div>
                                                        <Label htmlFor="firma_entrevistado_aclaracion">
                                                            Vínculo / aclaración
                                                        </Label>
                                                        <input
                                                            id="firma_entrevistado_aclaracion"
                                                            value={
                                                                data.firma_entrevistado_aclaracion
                                                            }
                                                            onChange={(event) =>
                                                                setData(
                                                                    'firma_entrevistado_aclaracion',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            className={
                                                                inputClass
                                                            }
                                                            placeholder="Entrevistado/a, familiar…"
                                                        />
                                                    </div>
                                                </div>
                                                <div className="mt-4">
                                                    <FirmaDigital
                                                        label="Dibujar firma"
                                                        value={
                                                            data.firma_entrevistado_dibujo
                                                        }
                                                        onChange={(value) =>
                                                            setData(
                                                                'firma_entrevistado_dibujo',
                                                                value,
                                                            )
                                                        }
                                                    />
                                                </div>
                                                <label className="mt-3 flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-[#DCE3DF] bg-white px-3 text-xs font-semibold text-[#2C4A5E] transition hover:border-[#2C4A5E]/40 hover:bg-[#F5F8F6]">
                                                    <FileUp size={15} />
                                                    <span className="truncate">
                                                        {data.firma_entrevistado_archivo
                                                            ? data
                                                                  .firma_entrevistado_archivo
                                                                  .name
                                                            : 'Subir archivo de firma'}
                                                    </span>
                                                    <input
                                                        type="file"
                                                        accept=".png,.jpg,.jpeg,.pdf"
                                                        className="sr-only"
                                                        onChange={(event) =>
                                                            setData(
                                                                'firma_entrevistado_archivo',
                                                                event.target
                                                                    .files?.[0] ??
                                                                    null,
                                                            )
                                                        }
                                                    />
                                                </label>
                                            </section>
                                        </CardContent>
                                    </Card>
                                )}
                            </div>

                            <aside className="space-y-5 lg:sticky lg:top-5">
                                <Card className="gap-0 overflow-hidden border-[#DCE3DF] !bg-white py-0 shadow-sm">
                                    <CardHeader className="border-b border-[#E4E8E5] bg-[#F8FAF9] px-4 py-4 sm:px-5">
                                        <CardTitle className="text-base text-[#2C4A5E]">
                                            Documentación
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="px-4 py-5 sm:px-5">
                                        <label className="flex cursor-pointer flex-col items-center justify-center rounded-xl border border-dashed border-[#B9C5BD] bg-[#FAFBFA] px-4 py-5 text-center transition hover:border-[#2C4A5E]/50 hover:bg-[#F4F6F5]">
                                            <span className="inline-flex items-center gap-2 text-sm font-semibold text-[#2C4A5E]">
                                                <FileUp
                                                    size={16}
                                                    aria-hidden="true"
                                                />
                                                {data.archivos.length > 0
                                                    ? `${data.archivos.length} archivo(s) seleccionado(s)`
                                                    : 'Agregar archivos'}
                                            </span>
                                            <span className="mt-1 text-xs text-[#616c7c]">
                                                PDF, JPG o PNG · hasta 10 MB por
                                                archivo
                                            </span>
                                            <input
                                                id="archivos"
                                                type="file"
                                                multiple
                                                accept=".pdf,.jpg,.jpeg,.png"
                                                className="sr-only"
                                                onChange={(event) =>
                                                    setData(
                                                        'archivos',
                                                        Array.from(
                                                            event.target
                                                                .files ?? [],
                                                        ),
                                                    )
                                                }
                                            />
                                        </label>
                                        {adjuntos.length > 0 && (
                                            <div className="mt-5 border-t border-[#E4E8E5] pt-4">
                                                <p className="mb-2 text-xs font-semibold text-[#2B2F36]/80">
                                                    Ya asociados
                                                </p>
                                                <div className="space-y-2">
                                                    {adjuntos.map((adjunto) => (
                                                        <a
                                                            key={adjunto.id}
                                                            href={`/intervenciones/documentos/${adjunto.id}/descargar`}
                                                            className="flex min-h-11 items-center gap-2 rounded-lg px-2 text-xs text-[#2C4A5E] transition hover:bg-[#F4F6F5] hover:underline sm:min-h-8"
                                                        >
                                                            <Paperclip
                                                                size={13}
                                                                className="shrink-0 text-[#56735b]"
                                                            />
                                                            <span className="truncate">
                                                                {adjunto.nombre}
                                                            </span>
                                                        </a>
                                                    ))}
                                                </div>
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>
                            </aside>
                        </div>

                        <div className="sticky bottom-[calc(80px+env(safe-area-inset-bottom))] z-10 flex items-center justify-end gap-2 rounded-xl border border-[#DCE3DF] bg-white p-2 shadow-sm sm:p-3 md:bottom-4">
                            <div className="flex w-full gap-2 sm:w-auto">
                                <Button
                                    asChild
                                    type="button"
                                    variant="outline"
                                    className="h-11 sm:h-9"
                                >
                                    <Link href={`/legajos/${legajo.id}`}>
                                        Cancelar
                                    </Link>
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="h-11 flex-1 bg-[#2C4A5E] text-white shadow-sm hover:bg-[#1F394B] sm:h-9 sm:flex-none"
                                >
                                    {processing ? (
                                        'Guardando…'
                                    ) : (
                                        <>
                                            <Save size={16} />
                                            {editando
                                                ? 'Guardar cambios'
                                                : 'Registrar intervención'}
                                        </>
                                    )}
                                </Button>
                            </div>
                        </div>
                    </form>
                </div>
            </main>
        </>
    );
}
