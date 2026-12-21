import { AlertTriangle, ExternalLink, HeartHandshake } from 'lucide-react';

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
            <div className="flex items-center gap-2">
                <HeartHandshake size={17} className="text-[#6B8F71]" />
                <CardTitle
                    className={tituloClassName}
                    style={{ fontFamily: fontHeading }}
                >
                    Dirección de Género
                </CardTitle>
            </div>
            <p className="mt-1 text-sm text-[#2B2F36]/60">
                Marcas de solo lectura de la persona del legajo y de su red
                familiar. El detalle se consulta en el sistema de Género.
            </p>
        </CardHeader>
    );
}

/** Esqueleto mientras se consulta a Género (la prop llega diferida). */
export function MarcasGeneroCargando({
    tituloClassName,
    fontHeading,
}: {
    tituloClassName: string;
    fontHeading: string;
}) {
    return (
        <Card className="rounded-2xl border-[#DCE3DF] !bg-white py-0 shadow-[0_14px_35px_rgba(23,50,71,0.06)]">
            <Encabezado
                tituloClassName={tituloClassName}
                fontHeading={fontHeading}
            />
            <CardContent className="space-y-3 px-5 py-5" aria-busy="true">
                <div className="h-4 w-2/3 animate-pulse rounded bg-[#E4E8E5]" />
                <div className="h-4 w-1/2 animate-pulse rounded bg-[#E4E8E5]" />
            </CardContent>
        </Card>
    );
}

/** Marcas de víctima, agresor e IVE de la Dirección de Género. */
export default function GeneroMarcas({
    marcas,
    tituloClassName,
    fontHeading,
}: {
    marcas: MarcasGenero;
    tituloClassName: string;
    fontHeading: string;
}) {
    return (
        <Card className="rounded-2xl border-[#DCE3DF] !bg-white py-0 shadow-[0_14px_35px_rgba(23,50,71,0.06)]">
            <Encabezado
                tituloClassName={tituloClassName}
                fontHeading={fontHeading}
            />
            <CardContent className="px-5 py-5">
                {marcas.estado === 'error' ? (
                    <p
                        role="alert"
                        className="flex items-start gap-2 rounded-lg border border-[#E8D7DA] bg-[#FCF1F3] px-3 py-2.5 text-sm text-[#9B4553]"
                    >
                        <AlertTriangle size={16} className="mt-0.5 shrink-0" />
                        No se pudo consultar la Dirección de Género. Esto no
                        significa que no haya registros: volvé a intentar en
                        unos minutos.
                    </p>
                ) : marcas.personas.length === 0 ? (
                    <p className="text-sm text-[#2B2F36]/60">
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
                                    <p className="text-xs text-[#697586]">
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
                                                    persona.masculinidades
                                                        .abiertos,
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
                                        className="inline-flex items-center gap-1 text-sm font-semibold text-[#2C4A5E] hover:underline"
                                    >
                                        Ver en Género
                                        <ExternalLink size={13} />
                                    </a>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </CardContent>
        </Card>
    );
}
