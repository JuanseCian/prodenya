import { router } from '@inertiajs/react';
import { UsersRound, X } from 'lucide-react';
import { useEffect, useState } from 'react';

import legajosRoutes from '@/routes/legajos';

/** Persona registrada sin legajo (por ejemplo, un familiar de otra red), con los datos para precargar el alta. */
export interface PersonaExistente {
    id: number;
    nombre: string;
    apellido: string;
    dni: string;
    motivo_sin_dni: string;
    fecha_nacimiento: string;
    edad: number | null;
    genero: string;
    telefono: string;
    email: string;
    direccion_calle: string;
    direccion_numero: string;
    direccion_piso_depto: string;
    provincia_id: string;
    localidad_id: string;
    barrio_id: string;
    observaciones: string;
    red_familiar: {
        tipo: string;
        persona: string;
        numero_legajo: string | null;
    }[];
}

type RedFamiliarResumen = PersonaExistente['red_familiar'];

/** Coincidencia mínima para reconocer a la persona (DNI parcial, sin datos de contacto). */
export interface CoincidenciaPersona {
    id: number;
    nombre: string;
    apellido: string;
    dni: string;
    edad: number | null;
    red_familiar: RedFamiliarResumen;
}

/** Recarga el alta precargada con la persona elegida (o vacía, si se quita). */
export const abrirAltaCon = (personaId: number | null) =>
    router.get(
        legajosRoutes.create.url(
            personaId === null ? undefined : { query: { persona: personaId } },
        ),
        {},
        { preserveState: false, preserveScroll: true },
    );

/** Datos del formulario de alta que salen de la persona ya registrada. */
export const datosDesdePersona = (persona: PersonaExistente) => ({
    persona_id: String(persona.id),
    nombre: persona.nombre,
    apellido: persona.apellido,
    dni: persona.dni,
    sin_dni: persona.dni === '' && persona.motivo_sin_dni !== '',
    motivo_sin_dni: persona.dni === '' ? persona.motivo_sin_dni : '',
    fecha_nacimiento: persona.fecha_nacimiento,
    genero: persona.genero,
    telefono: persona.telefono,
    email: persona.email,
    direccion_calle: persona.direccion_calle,
    direccion_numero: persona.direccion_numero,
    direccion_piso_depto: persona.direccion_piso_depto,
    provincia_id: persona.provincia_id,
    localidad_id: persona.localidad_id,
    barrio_id: persona.barrio_id,
    observaciones: persona.observaciones,
});

const capitalizar = (texto: string) =>
    texto.charAt(0).toUpperCase() + texto.slice(1);

function RedFamiliar({
    persona,
}: {
    persona: { red_familiar: RedFamiliarResumen };
}) {
    if (persona.red_familiar.length === 0) {
        return null;
    }

    return (
        <ul className="mt-2 space-y-1 text-sm">
            {persona.red_familiar.map((vinculo) => (
                <li
                    key={`${vinculo.tipo}-${vinculo.persona}`}
                    className="text-[#2B2F36]/80"
                >
                    <span className="font-medium text-[#173247]">
                        {capitalizar(vinculo.tipo)}
                    </span>
                    : {vinculo.persona}
                    {vinculo.numero_legajo && (
                        <span className="text-[#697586]">
                            {' '}
                            · Legajo {vinculo.numero_legajo}
                        </span>
                    )}
                </li>
            ))}
        </ul>
    );
}

/**
 * Personas sin legajo que coinciden con lo que se va escribiendo (DNI, o apellido y nombre).
 * No busca mientras ya se eligió a alguien.
 */
export function useCoincidenciasAlta(
    datos: {
        dni: string;
        apellido: string;
        nombre: string;
        fecha_nacimiento: string;
    },
    activo: boolean,
): CoincidenciaPersona[] {
    const dni = datos.dni.replace(/\D/g, '');
    const porNombre =
        datos.apellido.trim().length >= 2 && datos.nombre.trim().length >= 2;
    // Con el DNI completo alcanza: no se vuelve a buscar a cada letra del nombre.
    const consulta = !activo
        ? ''
        : dni.length >= 7
          ? JSON.stringify({ dni })
          : porNombre
            ? JSON.stringify({
                  apellido: datos.apellido.trim(),
                  nombre: datos.nombre.trim(),
                  fecha_nacimiento: datos.fecha_nacimiento,
              })
            : '';
    const [resultado, setResultado] = useState<{
        consulta: string;
        personas: CoincidenciaPersona[];
    }>({ consulta: '', personas: [] });

    useEffect(() => {
        if (consulta === '') {
            return;
        }

        const controller = new AbortController();
        const timeout = setTimeout(() => {
            fetch(
                legajosRoutes.coincidencias.url({
                    query: JSON.parse(consulta) as Record<string, string>,
                }),
                {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                },
            )
                .then((response) => (response.ok ? response.json() : []))
                .then((personas: CoincidenciaPersona[]) =>
                    setResultado({ consulta, personas }),
                )
                .catch(() => undefined);
        }, 400);

        return () => {
            clearTimeout(timeout);
            controller.abort();
        };
    }, [consulta]);

    return consulta !== '' && resultado.consulta === consulta
        ? resultado.personas
        : [];
}

/** Sugerencia: «esta persona ya está registrada, ¿es ella?». */
export function SugerenciaPersonaExistente({
    persona,
    onDescartar,
}: {
    persona: CoincidenciaPersona;
    onDescartar: () => void;
}) {
    return (
        <div
            role="status"
            className="rounded-xl border border-[#E7D3A6] bg-[#FFF8E6] px-4 py-3 sm:col-span-2"
        >
            <div className="flex items-start gap-3">
                <UsersRound
                    size={18}
                    className="mt-0.5 shrink-0 text-[#8A5D10]"
                />
                <div className="min-w-0 flex-1">
                    <p className="text-sm font-semibold text-[#5F4310]">
                        {persona.apellido}, {persona.nombre} ya está registrada
                        {persona.red_familiar.length > 0
                            ? ' en una red familiar'
                            : ' sin legajo'}
                        . ¿Es la misma persona?
                    </p>
                    <p className="mt-0.5 text-xs text-[#8A5D10]">
                        {[
                            persona.dni && `DNI ${persona.dni}`,
                            persona.edad !== null && `${persona.edad} años`,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                    <RedFamiliar persona={persona} />
                    <div className="mt-3 flex flex-wrap gap-2">
                        <button
                            type="button"
                            onClick={() => abrirAltaCon(persona.id)}
                            className="inline-flex h-9 items-center rounded-lg bg-[#2C4A5E] px-4 text-sm font-semibold text-white transition hover:bg-[#1F394B]"
                        >
                            Sí, usar sus datos
                        </button>
                        <button
                            type="button"
                            onClick={onDescartar}
                            className="inline-flex h-9 items-center rounded-lg px-3 text-sm font-medium text-[#8A5D10] hover:bg-[#F7EBCB]"
                        >
                            No, es otra persona
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
}

/** Aviso fijo cuando el legajo se abre sobre una persona ya registrada. */
export function AvisoPersonaExistente({
    persona,
}: {
    persona: PersonaExistente;
}) {
    return (
        <div
            role="status"
            className="flex items-start gap-3 rounded-xl border border-[#CFE1D4] bg-[#EAF3ED] px-4 py-3"
        >
            <UsersRound size={18} className="mt-0.5 shrink-0 text-[#397461]" />
            <div className="min-w-0 flex-1">
                <p className="text-sm font-semibold text-[#173247]">
                    {persona.red_familiar.length > 0
                        ? 'Esta persona ya forma parte de una red familiar'
                        : 'Esta persona ya estaba registrada sin legajo'}
                </p>
                <p className="mt-0.5 text-xs text-[#41634A]">
                    Se usan los datos que ya estaban cargados y el legajo
                    conserva sus vínculos familiares. El nombre y el documento
                    no se pueden cambiar desde acá.
                </p>
                <RedFamiliar persona={persona} />
            </div>
            <button
                type="button"
                onClick={() => abrirAltaCon(null)}
                className="shrink-0 rounded-md p-1.5 text-[#41634A] hover:bg-[#D9EADF]"
                aria-label="No es esta persona"
                title="No es esta persona"
            >
                <X size={16} />
            </button>
        </div>
    );
}
