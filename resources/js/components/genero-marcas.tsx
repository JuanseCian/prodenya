import { AlertTriangle, ExternalLink } from 'lucide-react';
import type { ReactNode } from 'react';

import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

export interface MarcasGenero {
    estado: 'encontrado' | 'sin_registro' | 'sin_configurar' | 'error';
    personas: {
        rol: string;
        nombre: string;
        url: string | null;
        victima: { casos: number; abiertos: number };
        agresor_genero: boolean;
        masculinidades: { casos: number; abiertos: number };
        ive_menor: boolean;
    }[];
}

function conEstado(texto: string, abiertos: number): string {
    return abiertos > 0
        ? `${texto} · ${abiertos === 1 ? 'abierto' : `${abiertos} abiertos`}`
        : texto;
}

function Encabezado({
    tituloClassName,
    fontHeading,
}: {
    tituloClassName: string;
    fontHeading: string;
}) {
    return (
        <CardHeader className="border-b border-[#E4E8E5] bg-[#F8FAF9] px-5 py-4">
            <CardTitle
                className={tituloClassName}
                style={{ fontFamily: fontHeading }}
            >
                Dirección de Género
            </CardTitle>
            <p className="mt-1 text-sm text-[#5d6f78]">
                Solo lectura. El detalle se consulta en Género.
            </p>
        </CardHeader>
    );
}

/** Etiqueta del bloque cuando va dentro de otra tarjeta: mismo estilo que los demás datos del legajo. */
function EncabezadoEmbebido() {
    return (
        <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <h3 className="text-[length:calc(0.68rem_+_2px)] font-bold tracking-[0.12em] text-[#56735b] uppercase">
                Dirección de Género
            </h3>
            <span className="text-xs text-[#5d6f78]">
                Solo lectura · el detalle se consulta en Género
            </span>
        </div>
    );
}

interface PropsPresentacion {
    tituloClassName: string;
    fontHeading: string;
    /** Sin tarjeta propia: se muestra como un bloque dentro de "Situación del caso". */
    embebida?: boolean;
}

function Contenedor({
    tituloClassName,
    fontHeading,
    embebida = false,
    children,
}: PropsPresentacion & { children: ReactNode }) {
    if (embebida) {
        return (
            <div className="mt-5 border-t border-[#E4E8E5] pt-5">
                <EncabezadoEmbebido />
                <div className="mt-3">{children}</div>
            </div>
        );
    }

    return (
        <Card className="rounded-2xl border-[#DCE3DF] !bg-white py-0">
            <Encabezado
                tituloClassName={tituloClassName}
                fontHeading={fontHeading}
            />
            <CardContent className="px-5 py-5">{children}</CardContent>
        </Card>
    );
}

/** Esqueleto mientras se consulta a Género (la prop llega diferida). */
export function MarcasGeneroCargando(props: PropsPresentacion) {
    return (
        <Contenedor {...props}>
            <div className="space-y-3" aria-busy="true">
                <div className="h-4 w-2/3 animate-pulse rounded bg-[#E4E8E5]" />
                <div className="h-4 w-1/2 animate-pulse rounded bg-[#E4E8E5]" />
            </div>
        </Contenedor>
    );
}

/** Marcas de víctima, agresor e IVE de la Dirección de Género. */
export default function GeneroMarcas({
    marcas,
    ...presentacion
}: PropsPresentacion & { marcas: MarcasGenero }) {
    return (
        <Contenedor {...presentacion}>
            {marcas.estado === 'error' ? (
                <p
                    role="alert"
                    className="flex items-start gap-2 rounded-lg border border-[#E8D7DA] bg-[#FCF1F3] px-3 py-2.5 text-sm text-[#9B4553]"
                >
                    <AlertTriangle size={16} className="mt-0.5 shrink-0" />
                    No se pudo consultar la Dirección de Género. Puede haber
                    registros: intentá de nuevo más tarde.
                </p>
            ) : marcas.personas.length === 0 ? (
                <p className="text-sm text-[#5d6f78]">
                    Sin registros en la Dirección de Género.
                </p>
            ) : (
                <ul className="divide-y divide-[#E4E8E5]">
                    {marcas.personas.map((persona) => (
                        <li
                            key={`${persona.rol}-${persona.nombre}`}
                            className="flex flex-wrap items-start justify-between gap-3 py-3 first:pt-0 last:pb-0"
                        >
                            <div className="min-w-0">
                                <p className="text-sm font-semibold text-[#173247]">
                                    {persona.nombre}
                                </p>
                                <p className="text-xs text-[#616c7c]">
                                    {persona.rol}
                                </p>
                                <div className="mt-2 flex flex-wrap gap-1.5">
                                    {persona.victima.casos > 0 && (
                                        <Badge className="bg-[#F7F2FA] text-[#5B3B73] hover:bg-[#F7F2FA]">
                                            {conEstado(
                                                'Víctima en caso de género',
                                                persona.victima.abiertos,
                                            )}
                                        </Badge>
                                    )}
                                    {persona.agresor_genero && (
                                        <Badge className="bg-[#FCF1F3] text-[#9B4553] hover:bg-[#FCF1F3]">
                                            Agresor en caso de género
                                        </Badge>
                                    )}
                                    {persona.masculinidades.casos > 0 && (
                                        <Badge className="bg-[#FCF1F3] text-[#9B4553] hover:bg-[#FCF1F3]">
                                            {conEstado(
                                                'En Masculinidades',
                                                persona.masculinidades.abiertos,
                                            )}
                                        </Badge>
                                    )}
                                    {persona.ive_menor && (
                                        <Badge className="bg-[#FFF8E6] text-[#5F4310] hover:bg-[#FFF8E6]">
                                            Caso IVE siendo menor de edad
                                        </Badge>
                                    )}
                                </div>
                            </div>
                            {persona.url && (
                                <a
                                    href={persona.url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-[#2C4A5E] underline sm:min-h-0 sm:no-underline sm:hover:underline"
                                >
                                    Ver en Género
                                    <ExternalLink size={13} />
                                </a>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </Contenedor>
    );
}
