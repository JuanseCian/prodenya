import { HeartHandshake } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import legajosRoutes from '@/routes/legajos';

/** Datos personales de la Dirección de Género, para precargar el alta. */
export interface PersonaGeneroAlta {
    nombre: string | null;
    apellido: string | null;
    fecha_nacimiento: string | null;
    telefono: string | null;
    direccion: string | null;
    genero: 'M' | 'F' | 'X' | null;
    /** Ids de Prodenya, buscados por nombre. */
    provincia_id: number | null;
    localidad_id: number | null;
    barrio_id: number | null;
}

/**
 * Busca en la Dirección de Género el DNI escrito (7 u 8 dígitos) y avisa con `onEncontrado`
 * cuando llega la respuesta. Si Género no responde, no avisa nada: el alta sigue normalmente.
 */
export function usePersonaGenero(
    dniEscrito: string,
    onEncontrado: (persona: PersonaGeneroAlta, dni: string) => void,
): PersonaGeneroAlta | null {
    const avisar = useRef(onEncontrado);

    useEffect(() => {
        avisar.current = onEncontrado;
    });

    const dni = dniEscrito.replace(/\D/g, '');
    const consulta = dni.length >= 7 && dni.length <= 8 ? dni : '';
    const [resultado, setResultado] = useState<{
        consulta: string;
        persona: PersonaGeneroAlta | null;
    }>({ consulta: '', persona: null });

    useEffect(() => {
        if (consulta === '') {
            return;
        }

        const controller = new AbortController();
        const timeout = setTimeout(() => {
            fetch(
                legajosRoutes.genero.buscar.url({ query: { dni: consulta } }),
                {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                },
            )
                .then((response) => (response.ok ? response.json() : null))
                .then(
                    (
                        datos: {
                            estado: string;
                            persona: PersonaGeneroAlta | null;
                        } | null,
                    ) => {
                        const persona =
                            datos?.estado === 'encontrado'
                                ? datos.persona
                                : null;

                        setResultado({ consulta, persona });

                        if (persona) {
                            avisar.current(persona, consulta);
                        }
                    },
                )
                .catch(() => undefined);
        }, 400);

        return () => {
            clearTimeout(timeout);
            controller.abort();
        };
    }, [consulta]);

    return consulta !== '' && resultado.consulta === consulta
        ? resultado.persona
        : null;
}

/** Aviso: «esta persona está registrada en la Dirección de Género». */
export function AvisoPersonaGenero() {
    return (
        <div
            role="status"
            className="rounded-xl border border-[#DCCDE6] bg-[#F7F2FA] px-4 py-3 sm:col-span-2"
        >
            <div className="flex items-start gap-3">
                <HeartHandshake
                    size={18}
                    className="mt-0.5 shrink-0 text-[#5B3B73]"
                />
                <div className="min-w-0 flex-1 text-sm">
                    <p className="font-semibold text-[#3B2350]">
                        Esta persona está registrada en la Dirección de Género.
                    </p>
                    <p className="mt-1 text-xs text-[#5B3B73]/90">
                        Se completaron los datos personales que faltaban con los
                        de Género. Revisalos antes de guardar. El detalle se ve
                        en el legajo, una vez creado.
                    </p>
                </div>
            </div>
        </div>
    );
}
