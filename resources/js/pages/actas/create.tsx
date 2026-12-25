import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, FileDown, Save, X } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';

import ActaHoja from '@/components/acta-hoja';
import type { DatosActa, TipoActa } from '@/components/acta-hoja';
import type {
    DatosPlanilla,
    MiembroGrupo,
    Responsable,
    TipoPlanilla,
} from '@/components/auh-planilla-dialog';
import AuhPlanillaHoja from '@/components/auh-planilla-hoja';
import type { FirmaEnCurso } from '@/components/auh-planilla-hoja';
import BuscadorPersonas from '@/components/buscador-personas';
import type { PersonaEncontrada } from '@/components/buscador-personas';
import { Button } from '@/components/ui/button';
import actasRoutes from '@/routes/actas';

interface LegajoResumen {
    id: number;
    numero_legajo: string;
    url: string;
    /** Persona del legajo, cuando se eligió desde el buscador. */
    nombre?: string;
}

interface Props {
    tipo: string;
    tipoLabel: string;
    grupo: string;
    esAuh: boolean;
    tipoAuh: TipoPlanilla | null;
    firmantes: Record<string, string>;
    legajo: LegajoResumen | null;
    datos: DatosActa | DatosPlanilla;
    barrios: string[];
    escuelas: string[];
    /** Profesionales que pueden ser responsables del acta (vacío en las planillas de AUH). */
    profesionales: Profesional[];
    /** Quien carga el acta, si es profesional: viene elegido. */
    profesionalPorDefecto: number | null;
}

interface Profesional {
    id: number;
    name: string;
    profesion: string | null;
}

/** Firmantes del Servicio cuya aclaración es el profesional responsable. */
const FIRMANTES_DEL_SERVICIO = ['equipo', 'autoridad'];

/** Firmantes cuya aclaración es el adulto responsable de la planilla de AUH. */
const FIRMANTES_RESPONSABLE = ['responsable', 'solicitante'];

const miembroVacio: MiembroGrupo = {
    nombre: '',
    vinculo: '',
    fecha_relacion: '',
    dni: '',
    fecha_nacimiento: '',
};

const conFilasMinimas = (miembros: MiembroGrupo[]): MiembroGrupo[] => [
    ...miembros,
    ...Array.from({ length: Math.max(0, 5 - miembros.length) }, () => ({
        ...miembroVacio,
    })),
];

const xsrfToken = (): string => {
    const cookie = document.cookie
        .split('; ')
        .find((item) => item.startsWith('XSRF-TOKEN='));

    return cookie ? decodeURIComponent(cookie.split('=')[1]) : '';
};

export default function ActaCreate({
    tipo,
    tipoLabel,
    esAuh,
    tipoAuh,
    firmantes,
    legajo: legajoInicial,
    datos: datosIniciales,
    barrios,
    escuelas,
    profesionales = [],
    profesionalPorDefecto = null,
}: Props) {
    const [profesionalId, setProfesionalId] = useState<string>(
        profesionalPorDefecto ? String(profesionalPorDefecto) : '',
    );
    const nombreProfesional =
        profesionales.find(
            (profesional) => String(profesional.id) === profesionalId,
        )?.name ?? '';
    const [legajo, setLegajo] = useState<LegajoResumen | null>(legajoInicial);
    const [personaId, setPersonaId] = useState<number | null>(null);
    /** Otros legajos donde también se guarda el acta (hermanos, grupo familiar). */
    const [adicionales, setAdicionales] = useState<LegajoResumen[]>([]);
    const [datosActa, setDatosActa] = useState<DatosActa>(() => ({
        ...(datosIniciales as DatosActa),
        operador: nombreProfesional,
    }));
    const [datosAuh, setDatosAuh] = useState<DatosPlanilla>(() => {
        const datos = datosIniciales as DatosPlanilla;

        return esAuh
            ? {
                  ...datos,
                  grupo_familiar: conFilasMinimas(datos.grupo_familiar ?? []),
              }
            : datos;
    });
    const [firmas, setFirmas] = useState<Record<string, FirmaEnCurso>>(() =>
        Object.fromEntries(
            Object.keys(firmantes).map((rol) => [
                rol,
                {
                    nombre:
                        FIRMANTES_RESPONSABLE.includes(rol) || esAuh
                            ? ''
                            : FIRMANTES_DEL_SERVICIO.includes(rol)
                              ? nombreProfesional
                              : '',
                    dibujo: '',
                },
            ]),
        ),
    );
    const [errores, setErrores] = useState<Record<string, string>>({});
    const [guardando, setGuardando] = useState(false);
    const [descargando, setDescargando] = useState(false);

    // El profesional elegido es el operador/a del acta y quien firma por el Servicio.
    const elegirProfesional = (id: string) => {
        const nombre =
            profesionales.find((profesional) => String(profesional.id) === id)
                ?.name ?? '';

        setProfesionalId(id);
        setErrores((actual) => {
            const resto = { ...actual };
            delete resto.profesional_id;

            return resto;
        });
        setDatosActa((actual) => ({ ...actual, operador: nombre }));
        setFirmas((actual) =>
            Object.fromEntries(
                Object.entries(actual).map(([rol, firma]) => [
                    rol,
                    FIRMANTES_DEL_SERVICIO.includes(rol)
                        ? { ...firma, nombre }
                        : firma,
                ]),
            ),
        );
    };

    const setFirma = (rol: string, campo: keyof FirmaEnCurso, valor: string) =>
        setFirmas((actual) => ({
            ...actual,
            [rol]: { ...actual[rol], [campo]: valor },
        }));

    /**
     * Al elegir una persona del sistema se completan sus datos. Si tiene legajo,
     * el acta se vincula a él; las siguientes personas con legajo se suman como
     * otros legajos del acta (hermanos, grupo familiar). Si es un familiar
     * registrado sin legajo (un adulto), completa los datos de quien comparece
     * o del responsable.
     */
    const elegirPersona = (persona: PersonaEncontrada) => {
        const esFamiliarExterno = persona.legajo === null;

        if (!esFamiliarExterno && legajo) {
            const otro = { ...persona.legajo!, nombre: persona.nombre };

            if (
                otro.id !== legajo.id &&
                !adicionales.some((item) => item.id === otro.id)
            ) {
                setAdicionales((actual) => [...actual, otro]);
            }

            return;
        }

        if (esAuh && !esFamiliarExterno) {
            router.get(
                actasRoutes.create.url(tipo, {
                    query: { legajo: persona.legajo!.id },
                }),
            );

            return;
        }

        if (!esFamiliarExterno) {
            setLegajo({ ...persona.legajo!, nombre: persona.nombre });
            setPersonaId(persona.id);
        }

        if (esAuh) {
            setDatosAuh((actual) => ({
                ...actual,
                responsable: {
                    ...actual.responsable,
                    nombre: persona.nombre,
                    dni: persona.dni,
                    fecha_nacimiento: persona.fecha_nacimiento,
                    domicilio: persona.domicilio,
                    barrio: persona.barrio,
                    telefono: persona.telefono,
                },
            }));

            return;
        }

        const comoAdulto =
            esFamiliarExterno || tipo === 'citacion' || tipo === 'constancia';
        setDatosActa((actual) =>
            comoAdulto
                ? {
                      ...actual,
                      compareciente_nombre: persona.nombre,
                      compareciente_dni: persona.dni,
                      compareciente_domicilio: persona.domicilio,
                      compareciente_barrio: persona.barrio,
                      compareciente_telefono: persona.telefono,
                  }
                : {
                      ...actual,
                      nino_nombre: persona.nombre,
                      nino_dni: persona.dni,
                      nino_fecha_nacimiento: persona.fecha_nacimiento,
                  },
        );
    };

    const quitarLegajoPrincipal = () => {
        const [siguiente, ...resto] = adicionales;
        setLegajo(siguiente ?? null);
        setAdicionales(resto);
        setPersonaId(null);
    };

    const legajosElegidos = legajo ? [legajo, ...adicionales] : [];

    const cuerpo = () =>
        JSON.parse(
            JSON.stringify({
                ...(esAuh
                    ? { ...datosAuh, per_archivos: undefined }
                    : datosActa),
                legajo_id: legajo?.id ?? null,
                legajos_adicionales: adicionales.map((item) => item.id),
                persona_id: personaId,
                profesional_id: esAuh ? undefined : profesionalId || null,
                firmas,
            }),
        );

    const guardar = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setErrores({});
        router.post(
            actasRoutes.store.url(tipo),
            // Con archivos adjuntos (PER inicial), Inertia lo envía como multipart.
            {
                ...cuerpo(),
                per_archivos: esAuh ? (datosAuh.per_archivos ?? []) : [],
            },
            {
                preserveScroll: true,
                onStart: () => setGuardando(true),
                onFinish: () => setGuardando(false),
                onError: (errs) => setErrores(errs as Record<string, string>),
            },
        );
    };

    const descargarBorrador = async () => {
        setDescargando(true);
        setErrores({});

        try {
            const sinFirmas = { ...cuerpo(), firmas: undefined };
            const response = await fetch(actasRoutes.borrador.url(tipo), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                body: JSON.stringify(sinFirmas),
            });

            if (response.status === 422) {
                const body = (await response.json()) as {
                    errors?: Record<string, string[]>;
                };
                setErrores(
                    Object.fromEntries(
                        Object.entries(body.errors ?? {}).map(
                            ([campo, mensajes]) => [campo, mensajes[0]],
                        ),
                    ),
                );

                return;
            }

            if (!response.ok) {
                throw new Error();
            }

            const url = URL.createObjectURL(await response.blob());
            const enlace = document.createElement('a');
            enlace.href = url;
            enlace.download = `${tipo}-borrador.docx`;
            document.body.appendChild(enlace);
            enlace.click();
            enlace.remove();
            URL.revokeObjectURL(url);
        } catch {
            setErrores({ general: 'No se pudo generar el borrador.' });
        } finally {
            setDescargando(false);
        }
    };

    const mensajesError = [...new Set(Object.values(errores))];

    return (
        <>
            <Head title={`Acta rápida · ${tipoLabel}`} />
            <main className="admin-page-shell min-h-screen bg-background px-4 py-6 sm:px-6 lg:px-8">
                <form
                    onSubmit={guardar}
                    className="mx-auto max-w-5xl space-y-5"
                >
                    <Link
                        href={actasRoutes.index.url()}
                        className="inline-flex min-h-11 items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground sm:min-h-0"
                    >
                        <ArrowLeft className="size-4" />
                        Actas rápidas
                    </Link>

                    <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <h1 className="min-w-0 text-2xl font-semibold tracking-tight break-words text-foreground">
                            {tipoLabel}
                        </h1>
                        <div className="w-full sm:w-80">
                            <BuscadorPersonas
                                onElegir={elegirPersona}
                                placeholder="Buscar persona por DNI o nombre…"
                            />
                        </div>
                    </header>

                    <section
                        aria-label="Legajos del acta"
                        className="space-y-3 rounded-xl border border-border bg-card px-4 py-3 text-sm"
                    >
                        {legajosElegidos.length === 0 ? (
                            <p className="text-muted-foreground">
                                Sin legajo: queda pendiente para vincular. Si la
                                persona ya está cargada, buscala arriba.
                            </p>
                        ) : (
                            <p className="text-foreground">
                                {legajosElegidos.length === 1
                                    ? 'Se guarda en el legajo:'
                                    : `Se guarda en ${legajosElegidos.length} legajos, cada uno con su copia:`}
                            </p>
                        )}

                        {legajosElegidos.length > 0 && (
                            <ul className="flex flex-wrap gap-2">
                                {legajosElegidos.map((item, index) => (
                                    <li
                                        key={item.id}
                                        className="inline-flex max-w-full min-w-0 items-center gap-1.5 rounded-full border border-border bg-background py-0.5 pr-0.5 pl-3"
                                    >
                                        <Link
                                            href={item.url}
                                            className="font-semibold text-primary underline-offset-4 hover:underline"
                                        >
                                            {item.numero_legajo}
                                        </Link>
                                        {item.nombre && (
                                            <span className="min-w-0 truncate text-xs text-muted-foreground">
                                                {item.nombre}
                                            </span>
                                        )}
                                        <button
                                            type="button"
                                            onClick={() =>
                                                index === 0
                                                    ? quitarLegajoPrincipal()
                                                    : setAdicionales((actual) =>
                                                          actual.filter(
                                                              (otro) =>
                                                                  otro.id !==
                                                                  item.id,
                                                          ),
                                                      )
                                            }
                                            className="inline-flex size-10 shrink-0 items-center justify-center rounded-full text-muted-foreground hover:bg-accent hover:text-foreground sm:size-7"
                                            aria-label={`Quitar el legajo ${item.numero_legajo}`}
                                        >
                                            <X className="size-3" />
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}

                        {legajosElegidos.length > 0 && (
                            <p className="text-xs text-muted-foreground">
                                Para sumar otro legajo (por ejemplo, un
                                hermano), buscá a esa persona arriba.
                            </p>
                        )}
                    </section>

                    {!esAuh && (
                        <section
                            aria-label="Profesional responsable"
                            className="rounded-xl border border-border bg-card px-4 py-3 text-sm"
                        >
                            <label
                                htmlFor="profesional_id"
                                className="font-medium text-foreground"
                            >
                                Profesional responsable
                            </label>
                            <select
                                id="profesional_id"
                                value={profesionalId}
                                onChange={(event) =>
                                    elegirProfesional(event.target.value)
                                }
                                aria-invalid={Boolean(errores.profesional_id)}
                                aria-describedby={
                                    errores.profesional_id
                                        ? 'profesional_id-error'
                                        : undefined
                                }
                                className="mt-1.5 h-11 w-full rounded-md border border-input bg-background px-3 text-base text-foreground focus:border-ring focus:ring-2 focus:ring-ring/30 focus:outline-none sm:h-10 sm:max-w-md sm:text-sm"
                            >
                                <option value="">
                                    Seleccionar profesional…
                                </option>
                                {profesionales.map((profesional) => (
                                    <option
                                        key={profesional.id}
                                        value={profesional.id}
                                    >
                                        {profesional.name}
                                        {profesional.profesion
                                            ? ` · ${profesional.profesion}`
                                            : ''}
                                    </option>
                                ))}
                            </select>
                            {errores.profesional_id && (
                                <p
                                    id="profesional_id-error"
                                    className="mt-1.5 text-xs text-destructive"
                                >
                                    {errores.profesional_id}
                                </p>
                            )}
                        </section>
                    )}

                    <div className="rounded-2xl bg-[#EEF1EF] px-2 py-5 sm:px-6">
                        {esAuh && tipoAuh ? (
                            <AuhPlanillaHoja
                                barrios={barrios}
                                tipo={tipoAuh}
                                datos={datosAuh}
                                firmas={firmas}
                                errores={errores}
                                set={(campo, valor) =>
                                    setDatosAuh((actual) => ({
                                        ...actual,
                                        [campo]: valor,
                                    }))
                                }
                                setResponsable={(
                                    campo: keyof Responsable,
                                    valor,
                                ) =>
                                    setDatosAuh((actual) => ({
                                        ...actual,
                                        responsable: {
                                            ...actual.responsable,
                                            [campo]: valor,
                                        },
                                    }))
                                }
                                setMiembro={(index, campo, valor) =>
                                    setDatosAuh((actual) => ({
                                        ...actual,
                                        grupo_familiar:
                                            actual.grupo_familiar.map(
                                                (miembro, i) =>
                                                    i === index
                                                        ? {
                                                              ...miembro,
                                                              [campo]: valor,
                                                          }
                                                        : miembro,
                                            ),
                                    }))
                                }
                                agregarMiembro={() =>
                                    setDatosAuh((actual) => ({
                                        ...actual,
                                        grupo_familiar: [
                                            ...actual.grupo_familiar,
                                            { ...miembroVacio },
                                        ],
                                    }))
                                }
                                quitarMiembro={(index) =>
                                    setDatosAuh((actual) => ({
                                        ...actual,
                                        grupo_familiar:
                                            actual.grupo_familiar.filter(
                                                (_, i) => i !== index,
                                            ),
                                    }))
                                }
                                setFirma={setFirma}
                            />
                        ) : (
                            <ActaHoja
                                barrios={barrios}
                                escuelas={escuelas}
                                responsableFijo={nombreProfesional || null}
                                tipo={tipo as TipoActa}
                                datos={datosActa}
                                legajoNumero={legajo?.numero_legajo ?? null}
                                firmas={firmas}
                                errores={errores}
                                set={(campo, valor) =>
                                    setDatosActa((actual) => ({
                                        ...actual,
                                        [campo]: valor,
                                    }))
                                }
                                setFirma={setFirma}
                            />
                        )}
                    </div>

                    <footer className="-mx-4 border-t border-border bg-background px-4 py-3 md:sticky md:bottom-0 md:mx-0 md:rounded-xl md:border">
                        {mensajesError.length > 0 && (
                            <ul className="mb-3 list-disc space-y-0.5 pl-5 text-sm text-destructive">
                                {mensajesError.map((mensaje) => (
                                    <li key={mensaje}>{mensaje}</li>
                                ))}
                            </ul>
                        )}
                        <div className="flex flex-col-reverse gap-2 sm:flex-row sm:flex-wrap sm:items-center sm:justify-end">
                            {Object.keys(firmantes).length > 0 && (
                                <p className="pt-1 text-xs text-muted-foreground sm:mr-auto sm:pt-0">
                                    Las firmas son opcionales: si se firma en
                                    papel, descargá el borrador.
                                </p>
                            )}
                            <Button asChild variant="ghost">
                                <Link href={actasRoutes.index.url()}>
                                    Cancelar
                                </Link>
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={guardando || descargando}
                                onClick={() => void descargarBorrador()}
                            >
                                <FileDown className="size-4" />
                                {descargando
                                    ? 'Generando…'
                                    : 'Descargar borrador'}
                            </Button>
                            <Button
                                type="submit"
                                disabled={guardando || descargando}
                            >
                                <Save className="size-4" />
                                {guardando ? 'Guardando…' : 'Guardar acta'}
                            </Button>
                        </div>
                    </footer>
                </form>
            </main>
        </>
    );
}
