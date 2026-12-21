import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowDown,
    Check,
    ClipboardPlus,
    Home,
    MapPin,
    ShieldCheck,
    UserRound,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEventHandler, ReactNode } from 'react';

import {
    AvisoLegajoEntramados,
    useLegajoEntramados,
} from '@/components/entramados-alta';
import { AvisoPersonaGenero, usePersonaGenero } from '@/components/genero-alta';
import {
    AvisoPersonaExistente,
    SugerenciaPersonaExistente,
    datosDesdePersona,
    useCoincidenciasAlta,
} from '@/components/persona-existente-alta';
import type { PersonaExistente } from '@/components/persona-existente-alta';
import ResumenErrores from '@/components/resumen-errores';
import SelectorProblematicas from '@/components/selector-problematicas';
import type { ProblematicaOpcion } from '@/components/selector-problematicas';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';

interface Opcion {
    id: number;
    nombre: string;
}

interface Responsable {
    id: number;
    name: string;
    profesion?: string | null;
    rol?: string | null;
}

interface CreatePersonaProps {
    provincias: Opcion[];
    problematicas: ProblematicaOpcion[];
    modoLegajo?: boolean;
    problematicaOtrosId?: number | null;
    requiereResponsable?: boolean;
    responsables?: Responsable[];
    dniInicial?: string;
    motivosSinDni?: Record<string, string>;
    /** Persona ya registrada sin legajo (por ejemplo, desde «Abrir legajo» en una red familiar). */
    personaExistente?: PersonaExistente | null;
    /** Se pidió abrir el legajo de una persona que ya no está disponible. */
    avisoPersona?: string | null;
}

const FONT_HEADING = "'Lora', serif";
const FONT_BODY = "'Public Sans', sans-serif";

const inputClass =
    'mt-2 h-11 border-input bg-background text-foreground shadow-none placeholder:text-foreground/35 focus-visible:border-primary focus-visible:ring-primary/20 read-only:cursor-default read-only:bg-muted read-only:text-foreground/75';
const labelClass = 'text-sm font-semibold text-foreground';
const errorClass = 'mt-1.5 text-xs font-medium text-destructive';

function FieldError({ message }: { message?: string }) {
    return message ? <p className={errorClass}>{message}</p> : null;
}

const FIELD_LABELS: Record<string, string> = {
    nombre: 'Nombre',
    apellido: 'Apellido',
    dni: 'DNI',
    sin_dni: 'No tiene DNI',
    motivo_sin_dni: 'Motivo sin DNI',
    fecha_nacimiento: 'Fecha de nacimiento',
    genero: 'Género',
    telefono: 'Teléfono',
    email: 'Correo electrónico',
    direccion_calle: 'Calle',
    direccion_numero: 'Número',
    direccion_piso_depto: 'Piso / Depto',
    provincia_id: 'Provincia',
    localidad_id: 'Localidad',
    barrio_id: 'Barrio',
    observaciones: 'Observaciones',
    abrir_legajo: 'Abrir legajo',
    persona_id: 'Persona registrada',
    legajo_problematica_id: 'Problemática',
    legajo_sub_problematica_id: 'Subproblemática',
    legajo_problematica_otros: 'Especificación de «Otros»',
    legajo_nivel_riesgo: 'Nivel de riesgo',
    legajo_origen_derivacion: 'Origen de la derivación',
    legajo_observaciones: 'Observaciones del legajo',
    legajo_profesional_id: 'Responsable',
};

function SectionHeading({
    icon,
    eyebrow,
    title,
    description,
}: {
    icon: ReactNode;
    eyebrow: string;
    title: string;
    description: string;
}) {
    return (
        <CardHeader className="border-b border-border bg-surface-soft px-5 py-5 sm:px-6">
            <div className="flex items-start gap-3">
                <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-[#2C4A5E] text-white">
                    {icon}
                </div>
                <div>
                    <p className="text-[length:calc(0.65rem_+_2px)] font-bold tracking-[0.16em] text-primary uppercase">
                        {eyebrow}
                    </p>
                    <CardTitle
                        className="mt-1 text-lg font-semibold text-primary"
                        style={{ fontFamily: FONT_HEADING }}
                    >
                        {title}
                    </CardTitle>
                    <CardDescription className="mt-1 text-sm text-muted-foreground">
                        {description}
                    </CardDescription>
                </div>
            </div>
        </CardHeader>
    );
}

export default function CreatePersona({
    provincias,
    problematicas,
    modoLegajo = false,
    problematicaOtrosId = null,
    requiereResponsable = false,
    responsables = [],
    dniInicial = '',
    motivosSinDni = {},
    personaExistente = null,
    avisoPersona = null,
}: CreatePersonaProps) {
    const { data, setData, post, processing, errors, transform } = useForm({
        nombre: '',
        apellido: '',
        dni: dniInicial,
        sin_dni: false,
        motivo_sin_dni: '',
        fecha_nacimiento: '',
        genero: 'NO_ESPECIFICA',
        direccion_calle: '',
        direccion_numero: '',
        direccion_piso_depto: '',
        provincia_id: '',
        localidad_id: '',
        barrio_id: '',
        telefono: '',
        email: '',
        observaciones: '',
        abrir_legajo: modoLegajo,
        legajo_nivel_riesgo: '',
        legajo_origen_derivacion: '',
        legajo_problematica_id: null as number | null,
        legajo_sub_problematica_id: null as number | null,
        legajo_problematica_otros: '',
        legajo_observaciones: '',
        legajo_profesional_id: '',
        persona_id: '',
        entramados_legajo_id: '',
        ...(personaExistente ? datosDesdePersona(personaExistente) : {}),
    });

    type DatosAlta = typeof data;
    type CampoAlta = keyof DatosAlta;

    /** Valor de un campo antes de cualquier precarga. */
    const valorInicial = (campo: CampoAlta): unknown => {
        if (
            campo === 'legajo_problematica_id' ||
            campo === 'legajo_sub_problematica_id'
        ) {
            return null;
        }

        return campo === 'genero' ? 'NO_ESPECIFICA' : '';
    };

    /** Provincia, localidad y barrio: se precargan juntos. */
    const ubicacion: CampoAlta[] = [
        'provincia_id',
        'localidad_id',
        'barrio_id',
    ];

    /** Ids de ubicación como los usa el formulario (texto). */
    const textoId = (id: number | null | undefined) =>
        id ? String(id) : undefined;

    /** Campos que la precarga reemplaza aunque ya tengan valor (vienen de Entramados). */
    const reemplaza = (campo: CampoAlta): boolean =>
        campo === 'entramados_legajo_id' ||
        campo === 'legajo_problematica_id' ||
        campo === 'legajo_sub_problematica_id';

    /**
     * Precargas hechas desde Entramados o Género, con el DNI que las originó. Si después el
     * DNI cambia (por ejemplo, se precargó con 7 dígitos y faltaba uno), se deshacen los
     * campos que siguen con el valor precargado.
     */
    const precargas = useRef<
        {
            origen: 'entramados' | 'genero';
            dni: string;
            valores: Partial<Record<CampoAlta, unknown>>;
        }[]
    >([]);

    const precargar = (
        origen: 'entramados' | 'genero',
        dni: string,
        valores: Partial<Record<CampoAlta, unknown>>,
    ) => {
        if (
            precargas.current.some(
                (precarga) =>
                    precarga.origen === origen && precarga.dni === dni,
            )
        ) {
            return;
        }

        precargas.current.push({ origen, dni, valores });

        // Se parte del estado más reciente: Entramados y Género pueden responder a la vez.
        // Los datos personales solo se completan si están vacíos.
        setData((previo) => {
            const siguiente = { ...previo } as Record<CampoAlta, unknown>;

            (Object.keys(valores) as CampoAlta[]).forEach((campo) => {
                if (ubicacion.includes(campo)) {
                    return;
                }

                const valor = valores[campo];
                const vacio =
                    previo[campo] === '' ||
                    previo[campo] === null ||
                    previo[campo] === valorInicial(campo);

                if (
                    valor !== null &&
                    valor !== undefined &&
                    valor !== '' &&
                    (reemplaza(campo) || vacio)
                ) {
                    siguiente[campo] = valor;
                }
            });

            // La ubicación se completa en bloque y solo si todavía no se eligió la localidad,
            // para no mezclar la provincia de un sistema con la localidad de otro.
            if (valores.localidad_id && !previo.localidad_id) {
                siguiente.provincia_id = valores.provincia_id ?? '';
                siguiente.localidad_id = valores.localidad_id;
                siguiente.barrio_id = valores.barrio_id ?? '';
            }

            // La sub-problemática acompaña a la problemática de Entramados, aunque venga vacía.
            if (valores.legajo_problematica_id) {
                siguiente.legajo_sub_problematica_id =
                    valores.legajo_sub_problematica_id ?? null;
            }

            return siguiente as DatosAlta;
        });
    };

    /** Cambia el DNI y deshace lo precargado con otro DNI que nadie tocó después. */
    const cambiarDni = (valor: string, extra: Partial<DatosAlta> = {}) => {
        const dni = valor.replace(/\D/g, '');
        const vencidas = precargas.current.filter(
            (precarga) => precarga.dni !== dni,
        );

        precargas.current = precargas.current.filter(
            (precarga) => precarga.dni === dni,
        );

        setData((previo) => {
            const siguiente = { ...previo } as Record<CampoAlta, unknown>;

            vencidas.forEach((precarga) => {
                (Object.keys(precarga.valores) as CampoAlta[]).forEach(
                    (campo) => {
                        if (siguiente[campo] === precarga.valores[campo]) {
                            siguiente[campo] = valorInicial(campo);
                        }
                    },
                );
            });

            return { ...siguiente, ...extra, dni: valor } as DatosAlta;
        });
    };

    /** Problemática de Prodenya equivalente: por id y, si no coincide, por nombre. */
    const normalizar = (texto: string | undefined) =>
        (texto ?? '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '');

    const legajoEntramados = useLegajoEntramados(
        data.sin_dni ? '' : data.dni,
        (legajo) => {
            const problematica =
                problematicas.find(
                    (opcion) => opcion.id === legajo.problematica?.id,
                ) ??
                problematicas.find(
                    (opcion) =>
                        normalizar(opcion.nombre) ===
                        normalizar(legajo.problematica?.nombre),
                );
            const sub = problematica?.sub_problematicas.find(
                (opcion) =>
                    opcion.id === legajo.sub_problematica?.id ||
                    normalizar(opcion.nombre) ===
                        normalizar(legajo.sub_problematica?.nombre),
            );

            precargar('entramados', data.dni.replace(/\D/g, ''), {
                entramados_legajo_id: String(legajo.id),
                nombre: legajo.nombre,
                apellido: legajo.apellido,
                fecha_nacimiento: legajo.fecha_nacimiento,
                telefono: legajo.telefono,
                direccion_calle: legajo.direccion,
                provincia_id: textoId(legajo.provincia_id),
                localidad_id: textoId(legajo.localidad_id),
                barrio_id: textoId(legajo.barrio_id),
                legajo_problematica_id: problematica?.id ?? null,
                legajo_sub_problematica_id: problematica
                    ? (sub?.id ?? null)
                    : null,
            });
        },
    );

    const personaGenero = usePersonaGenero(
        data.sin_dni || personaExistente ? '' : data.dni,
        (persona, dni) => {
            precargar('genero', dni, {
                nombre: persona.nombre,
                apellido: persona.apellido,
                fecha_nacimiento: persona.fecha_nacimiento,
                telefono: persona.telefono,
                direccion_calle: persona.direccion,
                genero: persona.genero,
                provincia_id: textoId(persona.provincia_id),
                localidad_id: textoId(persona.localidad_id),
                barrio_id: textoId(persona.barrio_id),
            });
        },
    );

    /** Persona ya registrada sobre la que se abre el legajo (conserva su red familiar). */
    const personaElegida = personaExistente;
    const [descartadas, setDescartadas] = useState<number[]>([]);
    const sugerencia = useCoincidenciasAlta(data, !personaElegida).find(
        (persona) => !descartadas.includes(persona.id),
    );
    /** Con una persona ya registrada, su identidad no se edita desde el alta. */
    const nombreBloqueado = personaElegida !== null;
    const dniBloqueado = Boolean(personaElegida?.dni);
    const fechaBloqueada = Boolean(personaElegida?.fecha_nacimiento);

    const [localidades, setLocalidades] = useState<Opcion[]>([]);
    const [barrios, setBarrios] = useState<Opcion[]>([]);
    const [cargandoLocalidades, setCargandoLocalidades] = useState(false);
    const [cargandoBarrios, setCargandoBarrios] = useState(false);
    const [responsableDialogOpen, setResponsableDialogOpen] = useState(false);

    useEffect(() => {
        const controller = new AbortController();

        if (!data.provincia_id) {
            return () => controller.abort();
        }

        fetch(`/api/localidades?provincia_id=${data.provincia_id}`, {
            signal: controller.signal,
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error('No se pudieron cargar las localidades.');
                }

                return response.json();
            })
            .then(setLocalidades)
            .catch((error: unknown) => {
                if (
                    error instanceof DOMException &&
                    error.name === 'AbortError'
                ) {
                    return;
                }

                setLocalidades([]);
            })
            .finally(() => {
                if (!controller.signal.aborted) {
                    setCargandoLocalidades(false);
                }
            });

        return () => controller.abort();
    }, [data.provincia_id]);

    useEffect(() => {
        const controller = new AbortController();

        if (!data.localidad_id) {
            return () => controller.abort();
        }

        fetch(`/api/barrios?localidad_id=${data.localidad_id}`, {
            signal: controller.signal,
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error('No se pudieron cargar los barrios.');
                }

                return response.json();
            })
            .then(setBarrios)
            .catch((error: unknown) => {
                if (
                    error instanceof DOMException &&
                    error.name === 'AbortError'
                ) {
                    return;
                }

                setBarrios([]);
            })
            .finally(() => {
                if (!controller.signal.aborted) {
                    setCargandoBarrios(false);
                }
            });

        return () => controller.abort();
    }, [data.localidad_id]);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        if (modoLegajo && requiereResponsable && !data.legajo_profesional_id) {
            setResponsableDialogOpen(true);

            return;
        }

        guardar();
    };

    const guardar = () => {
        // Sin persona registrada en pantalla (por ejemplo, tras un rechazo) nunca se envía una oculta.
        transform((datos) => ({
            ...datos,
            persona_id: personaExistente ? datos.persona_id : '',
        }));
        post(modoLegajo ? '/legajos' : '/personas', {
            preserveScroll: true,
            onError: (errores) => {
                if (requiereResponsable && errores.legajo_profesional_id) {
                    setResponsableDialogOpen(true);
                }
            },
        });
    };

    const previaLegajo = (() => {
        const soloLetras = (value: string) =>
            value
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .toUpperCase()
                .replace(/[^A-Z]/g, '');
        const apellido = soloLetras(data.apellido).padEnd(3, 'X').slice(0, 3);
        const nombre = soloLetras(data.nombre).padEnd(3, 'X').slice(0, 3);
        const dni = data.dni.replace(/\D/g, '');
        const ultimosDigitos =
            dni.length >= 3 ? dni.slice(-3) : dni.padStart(3, '0');

        if (!data.apellido || !data.nombre || (!data.dni && !data.sin_dni)) {
            return null;
        }

        return `${apellido}-${nombre}-${ultimosDigitos}`;
    })();

    const secciones = [
        {
            id: 'datos-personales',
            label: 'Identificación',
            complete: Boolean(
                data.nombre &&
                data.apellido &&
                (data.sin_dni ? data.motivo_sin_dni : data.dni) &&
                data.fecha_nacimiento,
            ),
        },
        {
            id: 'domicilio',
            label: 'Domicilio',
            complete: Boolean(data.provincia_id && data.localidad_id),
        },
        {
            id: 'informacion-complementaria',
            label: 'Información complementaria',
            complete: Boolean(data.observaciones.trim()),
            opcional: true,
        },
        {
            id: 'abrir-legajo',
            label: 'Legajo',
            complete: data.abrir_legajo
                ? Boolean(
                      data.legajo_nivel_riesgo &&
                      data.legajo_origen_derivacion.trim() &&
                      data.legajo_problematica_id &&
                      (!problematicas.find(
                          (item) => item.id === data.legajo_problematica_id,
                      )?.sub_problematicas.length ||
                          data.legajo_sub_problematica_id) &&
                      (data.legajo_problematica_id !== problematicaOtrosId ||
                          data.legajo_problematica_otros.trim()),
                  )
                : true,
        },
    ];
    /** Las secciones opcionales no cuentan para el progreso. */
    const seccionesObligatorias = secciones.filter(
        (seccion) => !('opcional' in seccion),
    );
    const seccionesCompletas = seccionesObligatorias.filter(
        (seccion) => seccion.complete,
    ).length;
    const hoy = new Date().toLocaleDateString('en-CA');

    return (
        <>
            <Head title={modoLegajo ? 'Nuevo legajo' : 'Nueva persona'} />

            <main
                className="admin-page-shell bg-background px-4 py-7 sm:px-6 sm:py-9 lg:px-8"
                style={{ fontFamily: FONT_BODY }}
            >
                <div className="mx-auto w-full max-w-6xl">
                    <div className="mb-8 max-w-3xl">
                        <div className="flex items-center gap-2 text-xs font-semibold tracking-[0.14em] text-muted-foreground uppercase">
                            <span>{modoLegajo ? 'Legajos' : 'Personas'}</span>
                            <span className="text-muted-foreground">/</span>
                            <span className="text-foreground/45">
                                {modoLegajo ? 'Nuevo legajo' : 'Nueva alta'}
                            </span>
                        </div>
                        <h1
                            className="mt-3 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl"
                            style={{ fontFamily: FONT_HEADING }}
                        >
                            {modoLegajo
                                ? 'Crear un legajo'
                                : 'Registrar una persona'}
                        </h1>
                        <p className="mt-2 max-w-2xl text-sm leading-6 text-muted-foreground">
                            {modoLegajo
                                ? 'Completá los datos de la persona y del legajo. Se guardará todo en un único registro.'
                                : 'Completá la información básica para crear el registro.'}
                            Los campos marcados con asterisco son obligatorios.
                        </p>
                    </div>

                    <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_290px]">
                        <form onSubmit={submit} className="space-y-6">
                            <ResumenErrores
                                key={JSON.stringify(errors)}
                                errors={errors as Record<string, string>}
                                etiquetas={FIELD_LABELS}
                                floating
                            />

                            <Card
                                id="datos-personales"
                                className="scroll-mt-6 overflow-hidden border-border bg-card py-0 shadow-[0_14px_35px_rgba(23,50,71,0.06)]"
                            >
                                <SectionHeading
                                    icon={<UserRound size={19} />}
                                    eyebrow="Paso 01"
                                    title="Datos personales"
                                    description="Identificación y medios de contacto de la persona."
                                />
                                <CardContent className="grid gap-5 px-5 py-6 sm:grid-cols-2 sm:px-6">
                                    {avisoPersona && !personaElegida && (
                                        <p
                                            role="status"
                                            className="rounded-xl border border-[#E7D3A6] bg-[#FFF8E6] px-4 py-3 text-sm text-[#5F4310] sm:col-span-2"
                                        >
                                            {avisoPersona}
                                        </p>
                                    )}
                                    {legajoEntramados && (
                                        <AvisoLegajoEntramados
                                            legajo={legajoEntramados}
                                            vincular={
                                                data.entramados_legajo_id ===
                                                String(legajoEntramados.id)
                                            }
                                            onVincularChange={(vincular) =>
                                                setData(
                                                    'entramados_legajo_id',
                                                    vincular
                                                        ? String(
                                                              legajoEntramados.id,
                                                          )
                                                        : '',
                                                )
                                            }
                                        />
                                    )}
                                    {personaGenero && <AvisoPersonaGenero />}
                                    {personaElegida ? (
                                        <div className="sm:col-span-2">
                                            <AvisoPersonaExistente
                                                persona={personaElegida}
                                            />
                                        </div>
                                    ) : (
                                        sugerencia && (
                                            <SugerenciaPersonaExistente
                                                persona={sugerencia}
                                                onDescartar={() =>
                                                    setDescartadas(
                                                        (previas) => [
                                                            ...previas,
                                                            sugerencia.id,
                                                        ],
                                                    )
                                                }
                                            />
                                        )
                                    )}
                                    <div>
                                        <Label
                                            htmlFor="nombre"
                                            className={labelClass}
                                        >
                                            Nombre{' '}
                                            <span className="text-destructive">
                                                *
                                            </span>
                                        </Label>
                                        <Input
                                            id="nombre"
                                            readOnly={nombreBloqueado}
                                            value={data.nombre}
                                            onChange={(event) =>
                                                setData(
                                                    'nombre',
                                                    event.target.value,
                                                )
                                            }
                                            className={inputClass}
                                            autoComplete="given-name"
                                            required
                                        />
                                        <FieldError message={errors.nombre} />
                                    </div>
                                    <div>
                                        <Label
                                            htmlFor="apellido"
                                            className={labelClass}
                                        >
                                            Apellido{' '}
                                            <span className="text-destructive">
                                                *
                                            </span>
                                        </Label>
                                        <Input
                                            id="apellido"
                                            readOnly={nombreBloqueado}
                                            value={data.apellido}
                                            onChange={(event) =>
                                                setData(
                                                    'apellido',
                                                    event.target.value,
                                                )
                                            }
                                            className={inputClass}
                                            autoComplete="family-name"
                                            required
                                        />
                                        <FieldError message={errors.apellido} />
                                    </div>
                                    <div>
                                        <Label
                                            htmlFor="dni"
                                            className={labelClass}
                                        >
                                            DNI{' '}
                                            <span className="text-destructive">
                                                *
                                            </span>
                                        </Label>
                                        <Input
                                            id="dni"
                                            readOnly={dniBloqueado}
                                            value={data.dni}
                                            onChange={(event) =>
                                                cambiarDni(event.target.value)
                                            }
                                            className={`${inputClass} disabled:cursor-not-allowed disabled:bg-muted`}
                                            inputMode="numeric"
                                            autoComplete="off"
                                            required={!data.sin_dni}
                                            disabled={data.sin_dni}
                                            placeholder={
                                                data.sin_dni
                                                    ? 'Sin DNI'
                                                    : undefined
                                            }
                                        />
                                        <FieldError message={errors.dni} />
                                        <label className="mt-2.5 flex cursor-pointer items-center gap-2 text-sm text-foreground/75">
                                            <input
                                                type="checkbox"
                                                checked={data.sin_dni}
                                                disabled={dniBloqueado}
                                                onChange={(event) => {
                                                    const sinDni =
                                                        event.target.checked;

                                                    cambiarDni(
                                                        sinDni ? '' : data.dni,
                                                        {
                                                            sin_dni: sinDni,
                                                            motivo_sin_dni:
                                                                sinDni
                                                                    ? data.motivo_sin_dni
                                                                    : '',
                                                        },
                                                    );
                                                }}
                                                className="size-4 rounded border-input text-primary focus:ring-primary/30"
                                            />
                                            No tiene DNI o está en trámite
                                        </label>
                                        {data.sin_dni && (
                                            <div className="mt-3">
                                                <Label
                                                    htmlFor="motivo_sin_dni"
                                                    className={labelClass}
                                                >
                                                    Motivo{' '}
                                                    <span className="text-destructive">
                                                        *
                                                    </span>
                                                </Label>
                                                <select
                                                    id="motivo_sin_dni"
                                                    className={`${inputClass} block w-full rounded-md border px-3 text-sm`}
                                                    value={data.motivo_sin_dni}
                                                    required
                                                    onChange={(event) =>
                                                        setData(
                                                            'motivo_sin_dni',
                                                            event.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="">
                                                        Seleccionar motivo
                                                    </option>
                                                    {Object.entries(
                                                        motivosSinDni,
                                                    ).map(
                                                        ([valor, etiqueta]) => (
                                                            <option
                                                                key={valor}
                                                                value={valor}
                                                            >
                                                                {etiqueta}
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                                <p className="mt-1.5 text-xs text-foreground/55">
                                                    El número de legajo
                                                    terminará en 000. El DNI se
                                                    puede completar después, al
                                                    editar el legajo.
                                                </p>
                                                <FieldError
                                                    message={
                                                        errors.motivo_sin_dni
                                                    }
                                                />
                                            </div>
                                        )}
                                    </div>
                                    <div>
                                        <Label
                                            htmlFor="fecha_nacimiento"
                                            className={labelClass}
                                        >
                                            Fecha de nacimiento{' '}
                                            <span className="text-destructive">
                                                *
                                            </span>
                                        </Label>
                                        <Input
                                            id="fecha_nacimiento"
                                            readOnly={fechaBloqueada}
                                            type="date"
                                            max={hoy}
                                            value={data.fecha_nacimiento}
                                            onChange={(event) =>
                                                setData(
                                                    'fecha_nacimiento',
                                                    event.target.value,
                                                )
                                            }
                                            className={inputClass}
                                            required
                                        />
                                        <FieldError
                                            message={errors.fecha_nacimiento}
                                        />
                                    </div>
                                    <div>
                                        <Label
                                            htmlFor="genero"
                                            className={labelClass}
                                        >
                                            Género
                                        </Label>
                                        <select
                                            id="genero"
                                            className={`${inputClass} block w-full rounded-md border px-3 text-sm`}
                                            value={data.genero}
                                            onChange={(event) =>
                                                setData(
                                                    'genero',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            <option value="NO_ESPECIFICA">
                                                Prefiere no especificar
                                            </option>
                                            <option value="F">Femenino</option>
                                            <option value="M">Masculino</option>
                                            <option value="X">
                                                No binario / X
                                            </option>
                                        </select>
                                        <FieldError message={errors.genero} />
                                    </div>
                                    <div>
                                        <Label
                                            htmlFor="telefono"
                                            className={labelClass}
                                        >
                                            Teléfono
                                        </Label>
                                        <Input
                                            id="telefono"
                                            value={data.telefono}
                                            onChange={(event) =>
                                                setData(
                                                    'telefono',
                                                    event.target.value,
                                                )
                                            }
                                            className={inputClass}
                                            autoComplete="tel"
                                        />
                                        <FieldError message={errors.telefono} />
                                    </div>
                                    <div className="sm:col-span-2">
                                        <Label
                                            htmlFor="email"
                                            className={labelClass}
                                        >
                                            Correo electrónico
                                        </Label>
                                        <Input
                                            id="email"
                                            type="email"
                                            value={data.email}
                                            onChange={(event) =>
                                                setData(
                                                    'email',
                                                    event.target.value,
                                                )
                                            }
                                            className={inputClass}
                                            autoComplete="email"
                                        />
                                        <FieldError message={errors.email} />
                                    </div>
                                </CardContent>
                            </Card>

                            <Card
                                id="domicilio"
                                className="scroll-mt-6 overflow-hidden border-border bg-card py-0 shadow-[0_14px_35px_rgba(23,50,71,0.06)]"
                            >
                                <SectionHeading
                                    icon={<Home size={19} />}
                                    eyebrow="Paso 02"
                                    title="Domicilio"
                                    description="Ubicación actual y referencias territoriales."
                                />
                                <CardContent className="grid gap-5 px-5 py-6 sm:grid-cols-6 sm:px-6">
                                    <div className="sm:col-span-4">
                                        <Label
                                            htmlFor="direccion_calle"
                                            className={labelClass}
                                        >
                                            Calle
                                        </Label>
                                        <Input
                                            id="direccion_calle"
                                            value={data.direccion_calle}
                                            onChange={(event) =>
                                                setData(
                                                    'direccion_calle',
                                                    event.target.value,
                                                )
                                            }
                                            className={inputClass}
                                            autoComplete="street-address"
                                        />
                                        <FieldError
                                            message={errors.direccion_calle}
                                        />
                                    </div>
                                    <div className="sm:col-span-2">
                                        <Label
                                            htmlFor="direccion_numero"
                                            className={labelClass}
                                        >
                                            Número
                                        </Label>
                                        <Input
                                            id="direccion_numero"
                                            value={data.direccion_numero}
                                            onChange={(event) =>
                                                setData(
                                                    'direccion_numero',
                                                    event.target.value,
                                                )
                                            }
                                            className={inputClass}
                                        />
                                        <FieldError
                                            message={errors.direccion_numero}
                                        />
                                    </div>
                                    <div className="sm:col-span-6">
                                        <Label
                                            htmlFor="direccion_piso_depto"
                                            className={labelClass}
                                        >
                                            Piso / departamento{' '}
                                            <span className="font-normal text-foreground/45">
                                                (opcional)
                                            </span>
                                        </Label>
                                        <Input
                                            id="direccion_piso_depto"
                                            value={data.direccion_piso_depto}
                                            onChange={(event) =>
                                                setData(
                                                    'direccion_piso_depto',
                                                    event.target.value,
                                                )
                                            }
                                            className={inputClass}
                                        />
                                        <FieldError
                                            message={
                                                errors.direccion_piso_depto
                                            }
                                        />
                                    </div>
                                    <div className="sm:col-span-2">
                                        <Label
                                            htmlFor="provincia_id"
                                            className={labelClass}
                                        >
                                            Provincia{' '}
                                            <span className="text-destructive">
                                                *
                                            </span>
                                        </Label>
                                        <select
                                            id="provincia_id"
                                            className={`${inputClass} block w-full rounded-md border px-3 text-sm`}
                                            value={data.provincia_id}
                                            required
                                            onChange={(event) => {
                                                const provinciaId =
                                                    event.target.value;

                                                setData(
                                                    'provincia_id',
                                                    provinciaId,
                                                );
                                                setData('localidad_id', '');
                                                setData('barrio_id', '');
                                                setLocalidades([]);
                                                setBarrios([]);
                                                setCargandoLocalidades(
                                                    Boolean(provinciaId),
                                                );
                                                setCargandoBarrios(false);
                                            }}
                                        >
                                            <option value="">
                                                Seleccionar provincia
                                            </option>
                                            {provincias.map((provincia) => (
                                                <option
                                                    key={provincia.id}
                                                    value={provincia.id}
                                                >
                                                    {provincia.nombre}
                                                </option>
                                            ))}
                                        </select>
                                        <FieldError
                                            message={errors.provincia_id}
                                        />
                                    </div>
                                    <div className="sm:col-span-2">
                                        <Label
                                            htmlFor="localidad_id"
                                            className={labelClass}
                                        >
                                            Localidad{' '}
                                            <span className="text-destructive">
                                                *
                                            </span>
                                        </Label>
                                        <select
                                            id="localidad_id"
                                            className={`${inputClass} block w-full rounded-md border px-3 text-sm disabled:cursor-not-allowed disabled:bg-muted`}
                                            value={data.localidad_id}
                                            disabled={
                                                !data.provincia_id ||
                                                cargandoLocalidades
                                            }
                                            required
                                            aria-busy={cargandoLocalidades}
                                            onChange={(event) => {
                                                const localidadId =
                                                    event.target.value;

                                                setData(
                                                    'localidad_id',
                                                    localidadId,
                                                );
                                                setData('barrio_id', '');
                                                setBarrios([]);
                                                setCargandoBarrios(
                                                    Boolean(localidadId),
                                                );
                                            }}
                                        >
                                            <option value="">
                                                {cargandoLocalidades
                                                    ? 'Cargando localidades…'
                                                    : data.provincia_id
                                                      ? 'Seleccionar localidad'
                                                      : 'Primero elegí una provincia'}
                                            </option>
                                            {localidades.map((localidad) => (
                                                <option
                                                    key={localidad.id}
                                                    value={localidad.id}
                                                >
                                                    {localidad.nombre}
                                                </option>
                                            ))}
                                        </select>
                                        <FieldError
                                            message={errors.localidad_id}
                                        />
                                    </div>
                                    <div className="sm:col-span-2">
                                        <Label
                                            htmlFor="barrio_id"
                                            className={labelClass}
                                        >
                                            Barrio{' '}
                                            <span className="font-normal text-foreground/45">
                                                (opcional)
                                            </span>
                                        </Label>
                                        <select
                                            id="barrio_id"
                                            className={`${inputClass} block w-full rounded-md border px-3 text-sm disabled:cursor-not-allowed disabled:bg-muted`}
                                            value={data.barrio_id}
                                            disabled={
                                                !data.localidad_id ||
                                                cargandoBarrios
                                            }
                                            aria-busy={cargandoBarrios}
                                            onChange={(event) =>
                                                setData(
                                                    'barrio_id',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            <option value="">
                                                {cargandoBarrios
                                                    ? 'Cargando barrios…'
                                                    : data.localidad_id
                                                      ? 'Seleccionar barrio (opcional)'
                                                      : 'Primero elegí una localidad'}
                                            </option>
                                            {barrios.map((barrio) => (
                                                <option
                                                    key={barrio.id}
                                                    value={barrio.id}
                                                >
                                                    {barrio.nombre}
                                                </option>
                                            ))}
                                        </select>
                                        <FieldError
                                            message={errors.barrio_id}
                                        />
                                    </div>
                                </CardContent>
                            </Card>

                            <Card
                                id="informacion-complementaria"
                                className="scroll-mt-6 overflow-hidden border-border bg-card py-0 shadow-[0_14px_35px_rgba(23,50,71,0.06)]"
                            >
                                <SectionHeading
                                    icon={<MapPin size={19} />}
                                    eyebrow="Paso 03"
                                    title="Información complementaria"
                                    description="Notas útiles para el seguimiento institucional."
                                />
                                <CardContent className="px-5 py-6 sm:px-6">
                                    <Label
                                        htmlFor="observaciones"
                                        className={labelClass}
                                    >
                                        Observaciones{' '}
                                        <span className="font-normal text-foreground/45">
                                            (opcional)
                                        </span>
                                    </Label>
                                    <textarea
                                        id="observaciones"
                                        rows={4}
                                        value={data.observaciones}
                                        onChange={(event) =>
                                            setData(
                                                'observaciones',
                                                event.target.value,
                                            )
                                        }
                                        className="mt-2 block w-full resize-y rounded-md border border-input bg-background px-3.5 py-3 text-sm text-foreground shadow-none transition outline-none placeholder:text-foreground/35 focus:border-primary focus:ring-2 focus:ring-primary/20"
                                        placeholder="Agregá información relevante para la gestión…"
                                    />
                                    <FieldError
                                        message={errors.observaciones}
                                    />
                                </CardContent>
                            </Card>

                            <Card
                                id="abrir-legajo"
                                className={`scroll-mt-6 overflow-hidden bg-card py-0 shadow-[0_14px_35px_rgba(23,50,71,0.06)] ${data.abrir_legajo ? 'border-primary/35' : 'border-border'}`}
                            >
                                <SectionHeading
                                    icon={<ClipboardPlus size={19} />}
                                    eyebrow={
                                        modoLegajo
                                            ? 'Paso 04'
                                            : 'Paso 04 · Opcional'
                                    }
                                    title={
                                        modoLegajo
                                            ? 'Datos del legajo'
                                            : 'Abrir legajo'
                                    }
                                    description={
                                        modoLegajo
                                            ? 'Registrá el motivo, riesgo, derivación y problemáticas asociadas.'
                                            : 'Podés iniciar el legajo ahora o hacerlo más adelante.'
                                    }
                                />
                                <CardContent className="px-5 py-6 sm:px-6">
                                    {!modoLegajo && (
                                        <label className="flex cursor-pointer items-start gap-3 rounded-lg border border-border bg-surface-soft p-4 transition hover:border-primary/40">
                                            <input
                                                type="checkbox"
                                                checked={data.abrir_legajo}
                                                onChange={(event) =>
                                                    setData(
                                                        'abrir_legajo',
                                                        event.target.checked,
                                                    )
                                                }
                                                className="mt-0.5 size-4 rounded border-input text-primary focus:ring-primary/30"
                                            />
                                            <span>
                                                <span className="block text-sm font-semibold text-foreground">
                                                    Abrir un legajo para esta
                                                    persona
                                                </span>
                                                <span className="mt-1 block text-xs leading-5 text-foreground/60">
                                                    Se solicitarán los datos del
                                                    caso y se generará
                                                    automáticamente el número de
                                                    legajo.
                                                </span>
                                            </span>
                                        </label>
                                    )}

                                    {data.abrir_legajo && (
                                        <div className="mt-6 space-y-5 border-t border-border pt-5">
                                            {previaLegajo && (
                                                <div className="flex items-center justify-between gap-3 rounded-lg bg-secondary px-4 py-3">
                                                    <div>
                                                        <p className="text-[length:calc(0.65rem_+_2px)] font-bold tracking-[0.12em] text-secondary-foreground uppercase">
                                                            Número estimado
                                                        </p>
                                                        <p className="mt-1 font-mono text-sm font-semibold tracking-wide text-primary">
                                                            {previaLegajo}
                                                        </p>
                                                    </div>
                                                    <ShieldCheck
                                                        className="text-primary"
                                                        size={20}
                                                    />
                                                </div>
                                            )}
                                            <fieldset className="m-0 border-0 p-0">
                                                <legend className={labelClass}>
                                                    Problemática{' '}
                                                    <span className="text-destructive">
                                                        *
                                                    </span>
                                                </legend>
                                                <div className="mt-2">
                                                    <SelectorProblematicas
                                                        opciones={problematicas}
                                                        seleccionada={
                                                            data.legajo_problematica_id
                                                        }
                                                        onChange={(id) =>
                                                            setData(
                                                                'legajo_problematica_id',
                                                                id,
                                                            )
                                                        }
                                                        subSeleccionada={
                                                            data.legajo_sub_problematica_id
                                                        }
                                                        onSubChange={(id) =>
                                                            setData(
                                                                'legajo_sub_problematica_id',
                                                                id,
                                                            )
                                                        }
                                                        error={
                                                            errors.legajo_problematica_id
                                                        }
                                                        errorSub={
                                                            errors.legajo_sub_problematica_id
                                                        }
                                                        errorId="legajo_problematicas-error"
                                                        idOtros={
                                                            problematicaOtrosId
                                                        }
                                                        detalleOtros={
                                                            data.legajo_problematica_otros
                                                        }
                                                        onDetalleOtrosChange={(
                                                            detalle,
                                                        ) =>
                                                            setData(
                                                                'legajo_problematica_otros',
                                                                detalle,
                                                            )
                                                        }
                                                        errorOtros={
                                                            errors.legajo_problematica_otros
                                                        }
                                                    />
                                                </div>
                                                <div id="legajo_problematicas-error">
                                                    <FieldError
                                                        message={
                                                            errors.legajo_problematica_id
                                                        }
                                                    />
                                                </div>
                                            </fieldset>
                                            <div>
                                                <div>
                                                    <Label
                                                        htmlFor="legajo_nivel_riesgo"
                                                        className={labelClass}
                                                    >
                                                        Nivel de riesgo{' '}
                                                        <span className="text-destructive">
                                                            *
                                                        </span>
                                                    </Label>
                                                    <select
                                                        id="legajo_nivel_riesgo"
                                                        required
                                                        className={`${inputClass} block w-full rounded-md border px-3 text-sm`}
                                                        value={
                                                            data.legajo_nivel_riesgo
                                                        }
                                                        onChange={(event) =>
                                                            setData(
                                                                'legajo_nivel_riesgo',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    >
                                                        <option value="">
                                                            Seleccionar
                                                        </option>
                                                        <option value="Bajo">
                                                            Bajo
                                                        </option>
                                                        <option value="Medio">
                                                            Medio
                                                        </option>
                                                        <option value="Alto">
                                                            Alto
                                                        </option>
                                                        <option value="Critico">
                                                            Crítico
                                                        </option>
                                                    </select>
                                                    <FieldError
                                                        message={
                                                            errors.legajo_nivel_riesgo
                                                        }
                                                    />
                                                </div>
                                            </div>
                                            <div>
                                                <Label
                                                    htmlFor="legajo_origen_derivacion"
                                                    className={labelClass}
                                                >
                                                    Institución o referente que
                                                    deriva{' '}
                                                    <span className="text-destructive">
                                                        *
                                                    </span>
                                                </Label>
                                                <Input
                                                    id="legajo_origen_derivacion"
                                                    required
                                                    value={
                                                        data.legajo_origen_derivacion
                                                    }
                                                    onChange={(event) =>
                                                        setData(
                                                            'legajo_origen_derivacion',
                                                            event.target.value,
                                                        )
                                                    }
                                                    className={inputClass}
                                                    placeholder="Ej.: escuela, hospital o referente institucional"
                                                />
                                                <FieldError
                                                    message={
                                                        errors.legajo_origen_derivacion
                                                    }
                                                />
                                            </div>
                                            <div>
                                                <Label
                                                    htmlFor="legajo_observaciones"
                                                    className={labelClass}
                                                >
                                                    Observaciones del legajo{' '}
                                                    <span className="font-normal text-foreground/45">
                                                        (opcional)
                                                    </span>
                                                </Label>
                                                <textarea
                                                    id="legajo_observaciones"
                                                    rows={3}
                                                    value={
                                                        data.legajo_observaciones
                                                    }
                                                    onChange={(event) =>
                                                        setData(
                                                            'legajo_observaciones',
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="mt-2 block w-full resize-y rounded-md border border-input bg-background px-3.5 py-3 text-sm text-foreground transition outline-none placeholder:text-foreground/35 focus:border-primary focus:ring-2 focus:ring-primary/20"
                                                />
                                                <FieldError
                                                    message={
                                                        errors.legajo_observaciones
                                                    }
                                                />
                                            </div>
                                        </div>
                                    )}
                                </CardContent>
                            </Card>

                            <div className="sticky bottom-3 z-20 -mx-1 flex flex-col-reverse gap-3 rounded-lg border border-border bg-muted p-3 sm:flex-row sm:items-center sm:justify-end lg:static lg:mx-0 lg:border-0 lg:bg-transparent lg:p-0 lg:shadow-none">
                                <Link
                                    href={modoLegajo ? '/legajos' : '/'}
                                    className="inline-flex h-11 items-center justify-center rounded-md px-5 text-sm font-semibold text-foreground/65 transition hover:bg-card hover:text-foreground"
                                >
                                    Cancelar
                                </Link>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="h-11 bg-[#2C4A5E] px-6 text-sm font-semibold text-white shadow-sm hover:bg-[#1F394B] dark:hover:bg-[#3a5873]"
                                >
                                    {processing
                                        ? 'Guardando…'
                                        : modoLegajo
                                          ? 'Crear legajo'
                                          : 'Registrar persona'}
                                </Button>
                            </div>
                        </form>

                        <aside className="order-first space-y-4 lg:sticky lg:top-6 lg:order-none">
                            <Card className="border-border bg-card py-0 shadow-[0_14px_35px_rgba(23,50,71,0.06)]">
                                <CardHeader className="px-5 pt-5 pb-3">
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="flex items-center gap-2">
                                            <ShieldCheck
                                                size={17}
                                                className="text-primary"
                                            />
                                            <div>
                                                <CardTitle className="text-sm font-semibold text-foreground">
                                                    Tu progreso
                                                </CardTitle>
                                                <p className="mt-1 text-xs text-foreground/55">
                                                    {seccionesCompletas} de{' '}
                                                    {
                                                        seccionesObligatorias.length
                                                    }{' '}
                                                    secciones listas
                                                </p>
                                            </div>
                                        </div>
                                        <span className="text-xs font-semibold text-primary">
                                            {Math.round(
                                                (seccionesCompletas /
                                                    seccionesObligatorias.length) *
                                                    100,
                                            )}
                                            %
                                        </span>
                                    </div>
                                </CardHeader>
                                <CardContent className="space-y-2 px-5 pb-5 text-sm text-foreground/65">
                                    {secciones.map((seccion) => (
                                        <a
                                            key={seccion.id}
                                            href={`#${seccion.id}`}
                                            className="group flex items-center gap-3 rounded-lg px-2 py-2 transition hover:bg-muted"
                                        >
                                            <span
                                                className={`flex size-6 shrink-0 items-center justify-center rounded-full ${seccion.complete ? 'bg-secondary text-secondary-foreground' : 'bg-muted text-muted-foreground'}`}
                                            >
                                                {seccion.complete ? (
                                                    <Check
                                                        size={13}
                                                        strokeWidth={3}
                                                    />
                                                ) : (
                                                    <span className="size-1.5 rounded-full bg-current" />
                                                )}
                                            </span>
                                            <span className="flex-1">
                                                {seccion.label}
                                                {'opcional' in seccion && (
                                                    <span className="ml-1.5 text-xs text-foreground/40">
                                                        (opcional)
                                                    </span>
                                                )}
                                            </span>
                                            <ArrowDown
                                                size={14}
                                                className="text-foreground/30 transition group-hover:translate-y-0.5 group-hover:text-primary"
                                            />
                                        </a>
                                    ))}
                                    <Separator className="bg-border" />
                                    <p className="text-xs leading-5 text-foreground/50">
                                        Los campos con * son obligatorios. La
                                        información queda disponible para el
                                        equipo autorizado.
                                    </p>
                                </CardContent>
                            </Card>
                        </aside>
                    </div>
                </div>
            </main>
            <Dialog
                open={responsableDialogOpen}
                onOpenChange={setResponsableDialogOpen}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Vincular responsable</DialogTitle>
                        <DialogDescription>
                            Antes de crear el legajo, seleccioná quién quedará a
                            cargo del seguimiento del caso.
                        </DialogDescription>
                    </DialogHeader>
                    <div>
                        <Label htmlFor="legajo_profesional_id">
                            Equipo habilitado
                        </Label>
                        <select
                            id="legajo_profesional_id"
                            className={`${inputClass} block w-full rounded-md border px-3 text-sm`}
                            value={data.legajo_profesional_id}
                            onChange={(event) =>
                                setData(
                                    'legajo_profesional_id',
                                    event.target.value,
                                )
                            }
                        >
                            <option value="">Seleccionar responsable</option>
                            {responsables.map((responsable) => (
                                <option
                                    key={responsable.id}
                                    value={responsable.id}
                                >
                                    {responsable.name}
                                    {responsable.rol
                                        ? ` · ${responsable.rol}`
                                        : ''}
                                </option>
                            ))}
                        </select>
                        <FieldError message={errors.legajo_profesional_id} />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setResponsableDialogOpen(false)}
                        >
                            Volver
                        </Button>
                        <Button
                            type="button"
                            disabled={processing || !data.legajo_profesional_id}
                            onClick={guardar}
                            className="bg-[#2C4A5E] text-white hover:bg-[#1F394B]"
                        >
                            Vincular y crear
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
