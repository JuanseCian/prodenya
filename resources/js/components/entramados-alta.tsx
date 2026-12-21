import { Scale } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import legajosRoutes from '@/routes/legajos';

/** Legajo de Entramados encontrado por DNI al crear un legajo en Prodenya. */
export interface LegajoEntramadosAlta {
    id: number;
    numero: string | null;
    url: string | null;
    organismo: string | null;
    archivado: boolean;
    nombre: string | null;
    apellido: string | null;
    fecha_nacimiento: string | null;
    telefono: string | null;
    direccion: string | null;
    /** Ids de Prodenya, buscados por nombre. */
    provincia_id: number | null;
    localidad_id: number | null;
    barrio_id: number | null;
    problematica: { id: number; nombre: string } | null;
    sub_problematica: { id: number; nombre: string } | null;
}

/**
 * Busca en Entramados el DNI escrito (7 u 8 dígitos). Devuelve el legajo si existe y
 * avisa con `onEncontrado` cuando llega la respuesta (para precargar el formulario).
 * Si Entramados no responde, no avisa nada: el alta sigue normalmente.
 */
export function useLegajoEntramados(
    dniEscrito: string,
    onEncontrado: (legajo: LegajoEntramadosAlta) => void,
): LegajoEntramadosAlta | null {
    const avisar = useRef(onEncontrado);

    useEffect(() => {
        avisar.current = onEncontrado;
    });

    const dni = dniEscrito.replace(/\D/g, '');
    const consulta = dni.length >= 7 && dni.length <= 8 ? dni : '';
    const [resultado, setResultado] = useState<{
        consulta: string;
        legajo: LegajoEntramadosAlta | null;
    }>({ consulta: '', legajo: null });

    useEffect(() => {
        if (consulta === '') {
            return;
        }

        const controller = new AbortController();
        const timeout = setTimeout(() => {
            fetch(
                legajosRoutes.entramados.buscar.url({
                    query: { dni: consulta },
                }),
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
                            legajo: LegajoEntramadosAlta | null;
                        } | null,
                    ) => {
                        const legajo =
                            datos?.estado === 'encontrado'
                                ? datos.legajo
                                : null;

                        setResultado({ consulta, legajo });

                        if (legajo) {
                            avisar.current(legajo);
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
        ? resultado.legajo
        : null;
}

/** Aviso: «este DNI ya tiene legajo en Entramados», con la opción de no vincularlo. */
export function AvisoLegajoEntramados({
    legajo,
    vincular,
    onVincularChange,
}: {
    legajo: LegajoEntramadosAlta;
    vincular: boolean;
    onVincularChange: (vincular: boolean) => void;
}) {
    return (
        <div
            role="status"
            className="rounded-xl border border-[#C9D6E2] bg-[#F2F6FA] px-4 py-3 sm:col-span-2"
        >
            <div className="flex items-start gap-3">
                <Scale size={18} className="mt-0.5 shrink-0 text-[#35627A]" />
                <div className="min-w-0 flex-1 text-sm">
                    <p className="font-semibold text-[#173247]">
                        Este DNI ya tiene un legajo en Entramados
                        {legajo.numero ? ` (${legajo.numero})` : ''}
                        {legajo.archivado ? ', archivado' : ''}.
                    </p>
                    <p className="mt-0.5 text-xs text-[#35627A]">
                        {[
                            legajo.organismo,
                            legajo.problematica &&
                                `Problemática: ${legajo.problematica.nombre}${
                                    legajo.sub_problematica
                                        ? ` · ${legajo.sub_problematica.nombre}`
                                        : ''
                                }`,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                    <p className="mt-1 text-xs text-[#35627A]/90">
                        Se completaron los datos que faltaban y la problemática
                        con los de Entramados. Revisalos antes de guardar.
                    </p>
                    <label className="mt-2 inline-flex cursor-pointer items-center gap-2 text-sm font-medium text-[#173247]">
                        <input
                            type="checkbox"
                            checked={vincular}
                            onChange={(event) =>
                                onVincularChange(event.target.checked)
                            }
                            className="size-4 rounded border-input"
                        />
                        Vincular este legajo con el de Entramados al crearlo
                    </label>
                </div>
            </div>
        </div>
    );
}
