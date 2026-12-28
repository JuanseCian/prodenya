import { Link, router, useForm } from '@inertiajs/react';
import {
    Check,
    ChevronDown,
    FolderOpen,
    FolderPlus,
    Link2,
    LoaderCircle,
    Pencil,
    Plus,
    Search,
    Unlink,
    UserPlus,
    UserRound,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';

import type { PersonaEncontrada } from '@/components/buscador-personas';
import SelectorBarrio from '@/components/selector-barrio';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import actasRoutes from '@/routes/actas';
import legajosRoutes from '@/routes/legajos';
import vinculosRoutes from '@/routes/legajos/vinculos';

export interface FamiliarVinculado {
    id: number;
    nombre: string;
    apellido: string;
    nombre_propio: string;
    dni: string | null;
    fecha_nacimiento: string | null;
    edad: number | null;
    genero: string | null;
    telefono: string | null;
    direccion_calle: string | null;
    direccion_numero: string | null;
    barrio: string | null;
    observaciones: string | null;
    externo: boolean;
    legajo: { id: number; numero_legajo: string } | null;
}

export interface VinculoFamiliar {
    id: number;
    tipo: string;
    grupo: string | null;
    persona: FamiliarVinculado;
}

interface DatosFamiliar {
    apellido: string;
    nombre: string;
    dni: string;
    telefono: string;
    fecha_nacimiento: string;
    genero: string;
    direccion_calle: string;
    direccion_numero: string;
    barrio: string;
    observaciones: string;
}

interface Props {
    legajoId: number;
    /** Persona del legajo: no se puede vincular consigo misma. */
    personaId: number | null;
    vinculos: VinculoFamiliar[];
    tiposVinculo: string[];
    barrios: string[];
    fontHeading?: string;
    /** Falso en un legajo cerrado: la red se ve, pero no se edita. */
    puedeGestionar?: boolean;
}

/** Vínculos que se eligen con un toque; el resto queda en «Otro vínculo…». */
const VINCULOS_FRECUENTES = [
    'madre',
    'padre',
    'abuelo/a',
    'tío/a',
    'hermano/a',
    'tutor/a',
    'otro responsable',
];

const familiarVacio: DatosFamiliar = {
    apellido: '',
    nombre: '',
    dni: '',
    telefono: '',
    fecha_nacimiento: '',
    genero: 'NO_ESPECIFICA',
    direccion_calle: '',
    direccion_numero: '',
    barrio: '',
    observaciones: '',
};

const GENEROS: Record<string, string> = {
    F: 'Femenino',
    M: 'Masculino',
    X: 'No binario / X',
    NO_ESPECIFICA: 'No especifica',
};

const capitalizar = (texto: string) =>
    texto.charAt(0).toUpperCase() + texto.slice(1);

const campoClass =
    'mt-1.5 block h-10 w-full rounded-lg border bg-white px-3 text-sm text-[#2B2F36] outline-none placeholder:text-[#616c7c] focus:border-[#2C4A5E] focus:ring-2 focus:ring-[#2C4A5E]/20';

const etiquetaClass = 'text-xs font-semibold text-[#2C4A5E]';

function ErrorCampo({ mensaje }: { mensaje?: string }) {
    return mensaje ? (
        <span className="mt-1 block text-xs text-[#A8493C]">{mensaje}</span>
    ) : null;
}

/**
 * Campos de un familiar: los esenciales a la vista y el resto en «Más datos».
 */
function CamposFamiliar({
    datos,
    set,
    errores,
    barrios,
    prefijoId,
    masDatosAbiertos = false,
}: {
    datos: DatosFamiliar;
    set: (campo: keyof DatosFamiliar, valor: string) => void;
    errores: Record<string, string | undefined>;
    barrios: string[];
    prefijoId: string;
    masDatosAbiertos?: boolean;
}) {
    const extrasConError = [
        'fecha_nacimiento',
        'direccion_calle',
        'direccion_numero',
        'barrio',
        'observaciones',
    ].some((campo) => errores[campo]);
    const [abiertos, setAbiertos] = useState(masDatosAbiertos);
    const mostrarExtras = abiertos || extrasConError;

    const texto = (
        campo: keyof DatosFamiliar,
        etiqueta: string,
        opciones: {
            tipo?: string;
            obligatorio?: boolean;
            placeholder?: string;
            inputMode?: 'numeric' | 'tel';
        } = {},
    ) => (
        <label className={etiquetaClass} htmlFor={`${prefijoId}-${campo}`}>
            {etiqueta}
            {opciones.obligatorio && <span className="text-[#A84635]"> *</span>}
            <input
                id={`${prefijoId}-${campo}`}
                type={opciones.tipo ?? 'text'}
                inputMode={opciones.inputMode}
                value={datos[campo]}
                onChange={(event) => set(campo, event.target.value)}
                placeholder={opciones.placeholder}
                aria-invalid={errores[campo] ? true : undefined}
                className={`${campoClass} ${errores[campo] ? 'border-[#D59A8E]' : 'border-[#D5D1C6]'}`}
            />
            <ErrorCampo mensaje={errores[campo]} />
        </label>
    );

    return (
        <div className="space-y-3">
            <div className="grid gap-3 sm:grid-cols-2">
                {texto('apellido', 'Apellido', { obligatorio: true })}
                {texto('nombre', 'Nombre', { obligatorio: true })}
                {texto('dni', 'DNI', {
                    placeholder: 'Sin puntos',
                    inputMode: 'numeric',
                })}
                {texto('telefono', 'Teléfono', { inputMode: 'tel' })}
            </div>

            <button
                type="button"
                onClick={() => setAbiertos(!abiertos)}
                aria-expanded={mostrarExtras}
                className="inline-flex min-h-11 items-center gap-1.5 text-xs font-semibold text-[#2C4A5E] hover:underline sm:min-h-0"
            >
                <ChevronDown
                    size={14}
                    className={`transition-transform ${mostrarExtras ? '' : '-rotate-90'}`}
                />
                Más datos (nacimiento, domicilio, barrio…)
            </button>

            {mostrarExtras && (
                <div className="grid gap-3 rounded-lg border border-[#E4E8E5] bg-[#FAFBFA] p-3 sm:grid-cols-2">
                    {texto('fecha_nacimiento', 'Fecha de nacimiento', {
                        tipo: 'date',
                    })}
                    <label
                        className={etiquetaClass}
                        htmlFor={`${prefijoId}-genero`}
                    >
                        Género
                        <select
                            id={`${prefijoId}-genero`}
                            value={datos.genero}
                            onChange={(event) =>
                                set('genero', event.target.value)
                            }
                            className={`${campoClass} border-[#D5D1C6]`}
                        >
                            {Object.entries(GENEROS).map(
                                ([valor, etiqueta]) => (
                                    <option key={valor} value={valor}>
                                        {etiqueta}
                                    </option>
                                ),
                            )}
                        </select>
                    </label>
                    {texto('direccion_calle', 'Calle')}
                    {texto('direccion_numero', 'Número')}
                    <div className="sm:col-span-2">
                        <label
                            className={etiquetaClass}
                            htmlFor={`${prefijoId}-barrio`}
                        >
                            Barrio
                        </label>
                        <div className="mt-1.5">
                            <SelectorBarrio
                                id={`${prefijoId}-barrio`}
                                variante="campo"
                                value={datos.barrio}
                                onChange={(valor) => set('barrio', valor)}
                                barrios={barrios}
                                placeholder="Escribí para buscar el barrio"
                                error={errores.barrio}
                            />
                        </div>
                        <ErrorCampo mensaje={errores.barrio} />
                    </div>
                    <label
                        className={`${etiquetaClass} sm:col-span-2`}
                        htmlFor={`${prefijoId}-observaciones`}
                    >
                        Observaciones
                        <textarea
                            id={`${prefijoId}-observaciones`}
                            value={datos.observaciones}
                            onChange={(event) =>
                                set('observaciones', event.target.value)
                            }
                            rows={2}
                            className={`${campoClass} h-auto border-[#D5D1C6] py-2`}
                        />
                    </label>
                </div>
            )}
        </div>
    );
}

/**
 * Personas del sistema que coinciden con un texto (DNI o apellido y nombre).
 * Devuelve vacío mientras el texto tenga menos de 2 caracteres.
 */
function useBuscarPersonas(termino: string): {
    personas: PersonaEncontrada[];
    buscando: boolean;
} {
    const consulta = termino.trim().length >= 2 ? termino.trim() : '';
    const [resultado, setResultado] = useState<{
        consulta: string;
        personas: PersonaEncontrada[];
    }>({ consulta: '', personas: [] });

    useEffect(() => {
        if (consulta === '') {
            return;
        }

        const controller = new AbortController();
        const timeout = setTimeout(() => {
            fetch(actasRoutes.personas.url({ query: { q: consulta } }), {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            })
                .then((response) => (response.ok ? response.json() : []))
                .then((personas: PersonaEncontrada[]) =>
                    setResultado({ consulta, personas }),
                )
                .catch((error: unknown) => {
                    // Si falla, se muestra «sin resultados» en lugar de quedar cargando.
                    if (!(
                        error instanceof DOMException &&
                        error.name === 'AbortError'
                    )) {
                        setResultado({ consulta, personas: [] });
                    }
                });
        }, 300);

        return () => {
            clearTimeout(timeout);
            controller.abort();
        };
    }, [consulta]);

    return {
        personas:
            consulta !== '' && resultado.consulta === consulta
                ? resultado.personas
                : [],
        buscando: consulta !== '' && resultado.consulta !== consulta,
    };
}

/** Término para avisar duplicados al registrar: DNI si tiene 5 números o más; si no, apellido y nombre. */
const terminoDuplicados = (datos: DatosFamiliar): string => {
    const dni = datos.dni.replace(/\D/g, '');

    if (dni.length >= 5) {
        return dni;
    }

    return datos.apellido.trim().length >= 2
        ? `${datos.apellido} ${datos.nombre}`.trim()
        : '';
};

const edadDesde = (fecha: string): number | null => {
    if (!fecha) {
        return null;
    }

    const nacimiento = new Date(`${fecha}T12:00:00`);
    const hoy = new Date();
    let edad = hoy.getFullYear() - nacimiento.getFullYear();

    if (
        hoy.getMonth() < nacimiento.getMonth() ||
        (hoy.getMonth() === nacimiento.getMonth() &&
            hoy.getDate() < nacimiento.getDate())
    ) {
        edad--;
    }

    return edad;
};

const detallePersona = (persona: PersonaEncontrada): string => {
    const edad = edadDesde(persona.fecha_nacimiento);

    return [
        persona.dni && `DNI ${persona.dni}`,
        edad !== null && `${edad} años`,
        persona.legajo
            ? `Legajo ${persona.legajo.numero_legajo}`
            : 'Externo · sin legajo',
    ]
        .filter(Boolean)
        .join(' · ');
};

/** Resultado de búsqueda: tarjeta con la acción de vincular (o por qué no se puede). */
function ResultadoPersona({
    persona,
    personaId,
    vinculadas,
    resaltar = false,
    onUsar,
}: {
    persona: PersonaEncontrada;
    personaId: number | null;
    vinculadas: Set<number>;
    resaltar?: boolean;
    onUsar: (persona: PersonaEncontrada) => void;
}) {
    const esElLegajo = persona.id === personaId;
    const yaVinculada = vinculadas.has(persona.id);

    return (
        <li
            className={`flex items-center justify-between gap-3 px-4 py-3 ${resaltar ? 'bg-[#FFF8E6]' : ''}`}
        >
            <div className="flex min-w-0 items-center gap-3">
                <span
                    className={`flex size-9 shrink-0 items-center justify-center rounded-full text-xs font-bold ${
                        persona.legajo
                            ? 'bg-[#EDF3EF] text-[#397461]'
                            : 'bg-[#F2F7FB] text-[#35627A]'
                    }`}
                    aria-hidden
                >
                    {persona.legajo ? (
                        <FolderOpen size={16} />
                    ) : (
                        <UserRound size={16} />
                    )}
                </span>
                <div className="min-w-0 text-sm">
                    <p className="truncate font-semibold text-[#173247]">
                        {persona.nombre}
                        {resaltar && (
                            <span className="ml-2 text-xs font-semibold text-[#8A6A35]">
                                Coincide el DNI
                            </span>
                        )}
                    </p>
                    <p className="truncate text-xs text-[#616c7c]">
                        {detallePersona(persona)}
                    </p>
                </div>
            </div>
            {esElLegajo || yaVinculada ? (
                <span className="shrink-0 text-xs text-[#616c7c]">
                    {esElLegajo ? 'Es este legajo' : 'Ya vinculada'}
                </span>
            ) : (
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => onUsar(persona)}
                    className="min-h-11 shrink-0 sm:min-h-0"
                >
                    <Link2 size={14} />
                    Vincular
                </Button>
            )}
        </li>
    );
}

function AgregarFamiliar({
    legajoId,
    personaId,
    vinculadas,
    tiposVinculo,
    barrios,
    onClose,
}: {
    legajoId: number;
    personaId: number | null;
    vinculadas: Set<number>;
    tiposVinculo: string[];
    barrios: string[];
    onClose: () => void;
}) {
    const [modo, setModo] = useState<'buscar' | 'registrar'>('buscar');
    const [busqueda, setBusqueda] = useState('');
    const [elegida, setElegida] = useState<PersonaEncontrada | null>(null);
    const form = useForm({
        tipo_vinculo: '',
        persona_relacionada_id: '',
        familiar: { ...familiarVacio },
    });
    const errores = form.errors as Record<string, string | undefined>;
    const erroresFamiliar = Object.fromEntries(
        Object.entries(errores)
            .filter(([campo]) => campo.startsWith('familiar.'))
            .map(([campo, mensaje]) => [
                campo.slice('familiar.'.length),
                mensaje,
            ]),
    );
    const resultados = useBuscarPersonas(modo === 'buscar' ? busqueda : '');
    const duplicados = useBuscarPersonas(
        modo === 'registrar' ? terminoDuplicados(form.data.familiar) : '',
    );
    const dniEscrito = form.data.familiar.dni.replace(/\D/g, '');
    const otrosVinculos = tiposVinculo.filter(
        (tipo) => !VINCULOS_FRECUENTES.includes(tipo),
    );
    const sinResultados =
        busqueda.trim().length >= 2 &&
        !resultados.buscando &&
        resultados.personas.length === 0;

    const usar = (persona: PersonaEncontrada) => {
        setElegida(persona);
        form.setData('persona_relacionada_id', String(persona.id));
        form.clearErrors();
    };

    const cambiarPersona = () => {
        setElegida(null);
        form.setData('persona_relacionada_id', '');
    };

    /** Pasa a «Registrar externo» con lo que se buscó: DNI si son números; si no, apellido y nombre. */
    const registrarConBusqueda = () => {
        const texto = busqueda.trim();
        const digitos = texto.replace(/\D/g, '');
        const [apellido = '', ...nombre] = texto.split(/[\s,]+/);

        form.setData('familiar', {
            ...form.data.familiar,
            ...(digitos !== '' && digitos === texto.replace(/[\s.]/g, '')
                ? { dni: digitos }
                : { apellido, nombre: nombre.join(' ') }),
        });
        setModo('registrar');
    };

    const listo =
        form.data.tipo_vinculo !== '' &&
        (modo === 'buscar'
            ? elegida !== null
            : form.data.familiar.apellido.trim() !== '' &&
              form.data.familiar.nombre.trim() !== '');

    const agregar = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.transform((datos) =>
            modo === 'buscar'
                ? {
                      tipo_vinculo: datos.tipo_vinculo,
                      persona_relacionada_id: datos.persona_relacionada_id,
                  }
                : {
                      tipo_vinculo: datos.tipo_vinculo,
                      familiar: datos.familiar,
                  },
        );
        form.post(vinculosRoutes.store.url(legajoId), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    const botonVinculo = (tipo: string) => {
        const activo = form.data.tipo_vinculo === tipo;

        return (
            <button
                key={tipo}
                type="button"
                onClick={() => form.setData('tipo_vinculo', tipo)}
                aria-pressed={activo}
                className={`inline-flex h-11 items-center gap-1.5 rounded-full border px-3.5 text-sm transition sm:h-9 ${
                    activo
                        ? 'border-[#2C4A5E] bg-[#2C4A5E] text-white shadow-sm'
                        : 'border-[#D5D1C6] bg-white text-[#2B2F36] hover:border-[#2C4A5E]/50 hover:bg-[#F4F7F5]'
                }`}
            >
                {activo && <Check size={14} strokeWidth={2.5} />}
                {capitalizar(tipo)}
            </button>
        );
    };

    const pestana = (
        valor: 'buscar' | 'registrar',
        etiqueta: string,
        icono: ReactNode,
    ) => (
        <button
            type="button"
            role="tab"
            id={`familiar-tab-${valor}`}
            aria-controls="familiar-panel"
            aria-selected={modo === valor}
            onClick={() => {
                setModo(valor);
                form.clearErrors();
            }}
            className={`flex min-h-11 flex-1 items-center justify-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold transition sm:min-h-0 ${
                modo === valor
                    ? 'bg-white text-[#173247] shadow-sm'
                    : 'text-[#616c7c] hover:text-[#2C4A5E]'
            }`}
        >
            {icono}
            {etiqueta}
        </button>
    );

    return (
        <Dialog open onOpenChange={(abierto) => !abierto && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Agregar familiar</DialogTitle>
                    <DialogDescription>
                        Buscá primero si ya está en el sistema. Si no está,
                        registralo como externo.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={agregar} className="space-y-6">
                    <fieldset>
                        <legend className="text-sm font-semibold text-[#173247]">
                            1. ¿Qué es para esta persona?
                        </legend>
                        <div className="mt-2 flex flex-wrap gap-2">
                            {VINCULOS_FRECUENTES.filter((tipo) =>
                                tiposVinculo.includes(tipo),
                            ).map(botonVinculo)}
                            {otrosVinculos.length > 0 && (
                                <select
                                    value={
                                        otrosVinculos.includes(
                                            form.data.tipo_vinculo,
                                        )
                                            ? form.data.tipo_vinculo
                                            : ''
                                    }
                                    onChange={(event) =>
                                        form.setData(
                                            'tipo_vinculo',
                                            event.target.value,
                                        )
                                    }
                                    aria-label="Otro vínculo"
                                    className={`h-11 rounded-full border px-3 text-sm outline-none focus:ring-2 focus:ring-[#2C4A5E]/20 sm:h-9 ${
                                        otrosVinculos.includes(
                                            form.data.tipo_vinculo,
                                        )
                                            ? 'border-[#2C4A5E] bg-[#2C4A5E] text-white'
                                            : 'border-[#D5D1C6] bg-white text-[#616c7c]'
                                    }`}
                                >
                                    <option value="">Otro vínculo…</option>
                                    {otrosVinculos.map((tipo) => (
                                        <option key={tipo} value={tipo}>
                                            {capitalizar(tipo)}
                                        </option>
                                    ))}
                                </select>
                            )}
                        </div>
                        <ErrorCampo mensaje={errores.tipo_vinculo} />
                    </fieldset>

                    <fieldset className="space-y-3">
                        <legend className="text-sm font-semibold text-[#173247]">
                            2. ¿Quién es?
                        </legend>

                        <div
                            role="tablist"
                            aria-label="Cómo agregar al familiar"
                            className="flex gap-1 rounded-xl bg-[#EEF2F0] p-1"
                        >
                            {pestana(
                                'buscar',
                                'Buscar en el sistema',
                                <Search size={15} />,
                            )}
                            {pestana(
                                'registrar',
                                'Registrar externo',
                                <UserPlus size={15} />,
                            )}
                        </div>

                        <div
                            id="familiar-panel"
                            role="tabpanel"
                            aria-labelledby={`familiar-tab-${modo}`}
                            className="space-y-3"
                        >
                            {modo === 'buscar' &&
                                (elegida ? (
                                    <div className="flex items-start justify-between gap-3 rounded-xl border border-[#CFE1D4] bg-[#EAF3ED] px-4 py-3">
                                        <div className="min-w-0 text-sm">
                                            <p className="font-semibold text-[#173247]">
                                                {elegida.nombre}
                                            </p>
                                            <p className="mt-0.5 text-xs text-[#41634A]">
                                                {detallePersona(elegida)}
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={cambiarPersona}
                                            className="min-h-11 shrink-0 text-xs font-semibold text-[#2C4A5E] underline sm:min-h-0"
                                        >
                                            Cambiar
                                        </button>
                                    </div>
                                ) : (
                                    <div className="space-y-3">
                                        <label className="relative block">
                                            <span className="sr-only">
                                                Buscar por nombre, apellido o
                                                DNI
                                            </span>
                                            <Search
                                                size={16}
                                                className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-[#616c7c]"
                                            />
                                            <input
                                                type="search"
                                                value={busqueda}
                                                onChange={(event) =>
                                                    setBusqueda(
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="Apellido, nombre o DNI…"
                                                className={`${campoClass} mt-0 border-[#D5D1C6] pl-9`}
                                            />
                                            {resultados.buscando && (
                                                <LoaderCircle
                                                    size={15}
                                                    className="absolute top-1/2 right-3 -translate-y-1/2 animate-spin text-[#616c7c]"
                                                />
                                            )}
                                        </label>

                                        {resultados.personas.length > 0 && (
                                            <ul
                                                aria-live="polite"
                                                className="divide-y divide-[#E4E8E5] overflow-hidden rounded-xl border border-[#DCE3DF] bg-white"
                                            >
                                                {resultados.personas.map(
                                                    (persona) => (
                                                        <ResultadoPersona
                                                            key={persona.id}
                                                            persona={persona}
                                                            personaId={
                                                                personaId
                                                            }
                                                            vinculadas={
                                                                vinculadas
                                                            }
                                                            onUsar={usar}
                                                        />
                                                    ),
                                                )}
                                            </ul>
                                        )}

                                        {sinResultados && (
                                            <div className="rounded-xl border border-dashed border-[#DCE3DF] bg-[#FAFBFA] px-4 py-4 text-sm text-[#616c7c]">
                                                No encontramos a nadie con «
                                                {busqueda.trim()}».
                                                <button
                                                    type="button"
                                                    onClick={
                                                        registrarConBusqueda
                                                    }
                                                    className="ml-1 font-semibold text-[#2C4A5E] hover:underline"
                                                >
                                                    Registrarlo como externo
                                                </button>
                                            </div>
                                        )}

                                        {busqueda.trim().length < 2 && (
                                            <p className="text-xs text-[#616c7c]">
                                                Incluye personas con legajo y
                                                familiares de otras redes.
                                            </p>
                                        )}
                                    </div>
                                ))}

                            {modo === 'registrar' && (
                                <>
                                    <CamposFamiliar
                                        datos={form.data.familiar}
                                        set={(campo, valor) =>
                                            form.setData('familiar', {
                                                ...form.data.familiar,
                                                [campo]: valor,
                                            })
                                        }
                                        errores={erroresFamiliar}
                                        barrios={barrios}
                                        prefijoId="familiar-nuevo"
                                    />
                                    <p className="text-xs text-[#616c7c]">
                                        Si es menor, cargá DNI y fecha de
                                        nacimiento: sirven para reconocerlo si
                                        abre su propio legajo.
                                    </p>

                                    {duplicados.personas.length > 0 && (
                                        <section
                                            aria-live="polite"
                                            className="overflow-hidden rounded-xl border border-[#E7D3A6] bg-white"
                                        >
                                            <h4 className="border-b border-[#F0E3C2] bg-[#FFF8E6] px-4 py-2 text-xs font-semibold text-[#8A5D10]">
                                                Puede que ya esté en el sistema.
                                                Vinculalo en vez de registrarlo.
                                            </h4>
                                            <ul className="divide-y divide-[#E4E8E5]">
                                                {duplicados.personas.map(
                                                    (persona) => (
                                                        <ResultadoPersona
                                                            key={persona.id}
                                                            persona={persona}
                                                            personaId={
                                                                personaId
                                                            }
                                                            vinculadas={
                                                                vinculadas
                                                            }
                                                            resaltar={
                                                                dniEscrito !==
                                                                    '' &&
                                                                persona.dni ===
                                                                    dniEscrito
                                                            }
                                                            onUsar={(
                                                                elegido,
                                                            ) => {
                                                                usar(elegido);
                                                                setModo(
                                                                    'buscar',
                                                                );
                                                            }}
                                                        />
                                                    ),
                                                )}
                                            </ul>
                                        </section>
                                    )}
                                </>
                            )}
                        </div>
                        <ErrorCampo mensaje={errores.persona_relacionada_id} />
                    </fieldset>

                    {form.data.tipo_vinculo === '' && (
                        <p className="text-right text-xs text-[#616c7c]">
                            Elegí el vínculo (paso 1) para continuar.
                        </p>
                    )}

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={onClose}
                            className="min-h-11 sm:min-h-0"
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            disabled={!listo || form.processing}
                            className="min-h-11 bg-[#2C4A5E] text-white hover:bg-[#1F394B] sm:min-h-0"
                        >
                            <Plus size={15} />
                            {form.processing
                                ? 'Guardando…'
                                : modo === 'buscar'
                                  ? 'Vincular familiar'
                                  : 'Registrar y vincular'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function datosDe(persona: FamiliarVinculado): DatosFamiliar {
    return {
        apellido: persona.apellido ?? '',
        nombre: persona.nombre_propio ?? '',
        dni: persona.dni ?? '',
        telefono: persona.telefono ?? '',
        fecha_nacimiento: persona.fecha_nacimiento ?? '',
        genero: persona.genero ?? 'NO_ESPECIFICA',
        direccion_calle: persona.direccion_calle ?? '',
        direccion_numero: persona.direccion_numero ?? '',
        barrio: persona.barrio ?? '',
        observaciones: persona.observaciones ?? '',
    };
}

function EditarFamiliar({
    legajoId,
    vinculo,
    barrios,
    onClose,
}: {
    legajoId: number;
    vinculo: VinculoFamiliar;
    barrios: string[];
    onClose: () => void;
}) {
    const form = useForm<DatosFamiliar>(datosDe(vinculo.persona));

    const guardar = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.patch(
            vinculosRoutes.familiar.url({
                legajo: legajoId,
                vinculo: vinculo.id,
            }),
            { preserveScroll: true, onSuccess: onClose },
        );
    };

    return (
        <Dialog open onOpenChange={(abierto) => !abierto && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Datos de {vinculo.persona.nombre}</DialogTitle>
                    <DialogDescription>
                        Registrada sin legajo. Estos datos se reutilizan en
                        actas y planillas.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={guardar} className="space-y-4">
                    <CamposFamiliar
                        datos={form.data}
                        set={(campo, valor) => form.setData(campo, valor)}
                        errores={form.errors}
                        barrios={barrios}
                        prefijoId={`editar-${vinculo.id}`}
                        masDatosAbiertos
                    />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={onClose}
                            className="min-h-11 sm:min-h-0"
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            disabled={form.processing}
                            className="min-h-11 sm:min-h-0"
                        >
                            {form.processing ? 'Guardando…' : 'Guardar datos'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Vínculos familiares del legajo: familiares con legajo propio y adultos
 * registrados sin legajo (padres, abuelos, tutores…), reutilizables en el sistema.
 */
export default function RedFamiliarModule({
    legajoId,
    personaId,
    vinculos,
    tiposVinculo,
    barrios,
    fontHeading,
    puedeGestionar = true,
}: Props) {
    const [agregando, setAgregando] = useState(false);
    const [editando, setEditando] = useState<VinculoFamiliar | null>(null);
    const vinculadas = new Set(vinculos.map((vinculo) => vinculo.persona.id));

    const desvincular = (vinculo: VinculoFamiliar) => {
        if (
            !window.confirm(
                `¿Desvincular a ${vinculo.persona.nombre} de este legajo?`,
            )
        ) {
            return;
        }

        router.delete(
            vinculosRoutes.destroy.url({
                legajo: legajoId,
                vinculo: vinculo.id,
            }),
            { preserveScroll: true },
        );
    };

    return (
        <Card className="rounded-2xl border-[#DCE3DF] !bg-white py-0">
            <CardHeader className="border-b border-[#E4E8E5] bg-[#F8FAF9] px-5 py-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <CardTitle
                        className="text-base font-semibold text-[#2C4A5E]"
                        style={{ fontFamily: fontHeading }}
                    >
                        Vínculos familiares
                    </CardTitle>
                    {puedeGestionar && (
                        <Button
                            type="button"
                            onClick={() => setAgregando(true)}
                            className="min-h-11 w-full bg-[#2C4A5E] text-white hover:bg-[#1F394B] sm:min-h-0 sm:w-auto"
                        >
                            <Plus size={15} />
                            Agregar familiar
                        </Button>
                    )}
                </div>
            </CardHeader>
            <CardContent className="px-5 py-5">
                {vinculos.length > 0 ? (
                    <ul className="grid gap-3 sm:grid-cols-2">
                        {vinculos.map((vinculo) => {
                            const persona = vinculo.persona;
                            const menorSinLegajo =
                                persona.externo &&
                                persona.edad !== null &&
                                persona.edad < 18;
                            const detalle = [
                                persona.dni && `DNI ${persona.dni}`,
                                persona.edad !== null && `${persona.edad} años`,
                                persona.telefono && `Tel. ${persona.telefono}`,
                                [
                                    persona.direccion_calle,
                                    persona.direccion_numero,
                                ]
                                    .filter(Boolean)
                                    .join(' '),
                                persona.barrio,
                            ].filter(Boolean);

                            return (
                                <li
                                    key={vinculo.id}
                                    className="flex items-start justify-between gap-3 rounded-lg border border-[#DCE3DF] bg-[#FBFCFB] p-3"
                                >
                                    <div className="min-w-0">
                                        <div className="flex flex-wrap items-center gap-2 text-xs font-semibold text-[#56735b]">
                                            {capitalizar(vinculo.tipo)}
                                            {persona.externo && (
                                                <Badge
                                                    className={`border-0 text-[length:calc(10px_+_2px)] ${
                                                        menorSinLegajo
                                                            ? 'bg-[#FFF3DC] text-[#8A5D10]'
                                                            : 'bg-[#F2F7FB] text-[#35627A]'
                                                    }`}
                                                >
                                                    {menorSinLegajo
                                                        ? 'Menor sin legajo'
                                                        : 'Externo'}
                                                </Badge>
                                            )}
                                        </div>
                                        {persona.legajo ? (
                                            <Link
                                                href={`/legajos/${persona.legajo.id}`}
                                                className="mt-1 block truncate text-sm font-semibold text-[#2C4A5E] hover:underline"
                                            >
                                                {persona.nombre}
                                            </Link>
                                        ) : (
                                            <p className="mt-1 truncate text-sm font-semibold text-[#2C4A5E]">
                                                {persona.nombre}
                                            </p>
                                        )}
                                        <p className="mt-1 text-xs leading-5 text-[#616c7c]">
                                            {persona.legajo
                                                ? `Legajo ${persona.legajo.numero_legajo}`
                                                : detalle.length > 0
                                                  ? detalle.join(' · ')
                                                  : 'Sin datos de contacto'}
                                        </p>
                                        {menorSinLegajo && (
                                            <Link
                                                href={legajosRoutes.create.url({
                                                    query: {
                                                        persona: persona.id,
                                                    },
                                                })}
                                                className="mt-2 inline-flex min-h-11 items-center gap-1.5 rounded-md border border-[#C9D9CE] bg-white px-2.5 py-1 text-xs font-semibold text-[#2C4A5E] transition hover:bg-[#EEF3F0] sm:min-h-0"
                                            >
                                                <FolderPlus size={13} />
                                                Abrir legajo
                                            </Link>
                                        )}
                                    </div>
                                    {puedeGestionar && (
                                        <div className="flex shrink-0 items-center">
                                            {persona.externo && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setEditando(vinculo)
                                                    }
                                                    className="grid size-11 place-items-center rounded-md text-[#616c7c] transition hover:bg-[#EEF3F0] hover:text-[#2C4A5E] sm:size-9"
                                                    aria-label={`Editar datos de ${persona.nombre}`}
                                                >
                                                    <Pencil size={15} />
                                                </button>
                                            )}
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    desvincular(vinculo)
                                                }
                                                className="grid size-11 place-items-center rounded-md text-[#8A6A63] transition hover:bg-[#FFF1EF] hover:text-[#A8493C] sm:size-9"
                                                aria-label={`Desvincular a ${persona.nombre}`}
                                            >
                                                <Unlink size={15} />
                                            </button>
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                ) : (
                    <div className="rounded-lg border border-dashed border-[#DCE3DF] bg-[#FAFBFA] px-4 py-6 text-center text-sm text-[#616c7c]">
                        <p>Sin familiares vinculados.</p>
                        {puedeGestionar && (
                            <button
                                type="button"
                                onClick={() => setAgregando(true)}
                                className="mt-1 min-h-11 font-semibold text-[#2C4A5E] underline sm:min-h-0"
                            >
                                Agregar familiar
                            </button>
                        )}
                    </div>
                )}
            </CardContent>

            {agregando && (
                <AgregarFamiliar
                    legajoId={legajoId}
                    personaId={personaId}
                    vinculadas={vinculadas}
                    tiposVinculo={tiposVinculo}
                    barrios={barrios}
                    onClose={() => setAgregando(false)}
                />
            )}

            {editando && (
                <EditarFamiliar
                    legajoId={legajoId}
                    vinculo={editando}
                    barrios={barrios}
                    onClose={() => setEditando(null)}
                />
            )}
        </Card>
    );
}
