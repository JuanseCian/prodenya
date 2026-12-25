import { ChevronDown, Download } from 'lucide-react';
import type { ReactNode } from 'react';

import { EnlaceReuna } from '@/components/reuna-carga';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { usePlegable } from '@/hooks/use-plegable';

type Ubicacion = 'familia_ampliada' | 'institucion';
type TipoActa = 'per' | 'solicitud_vacante' | 'informe';

interface Acta {
    id: number;
    tipo: TipoActa;
    tipo_label: string;
    nombre: string;
    tamanio: number;
    descarga_url: string;
}

export interface MedidaAbrigoResumen {
    id: number;
    ubicacion: Ubicacion;
    ubicacion_label: string;
    duracion_dias: number;
    fecha_inicio: string;
    fecha_fin: string;
    estado: string;
    dias_restantes: number;
    observaciones: string | null;
    actas: Acta[];
}

interface Props {
    legajoId: number;
    /** Muestra el acceso para bajar cada acta para REUNA. */
    reuna?: boolean;
    medidas: MedidaAbrigoResumen[];
    /** Contenido que sigue a las medidas, como las planillas PER. */
    children?: ReactNode;
}

const formatDate = (value: string): string =>
    new Intl.DateTimeFormat('es-AR').format(new Date(`${value}T12:00:00`));

const formatSize = (bytes: number): string =>
    bytes < 1024 * 1024
        ? `${Math.max(1, Math.round(bytes / 1024))} KB`
        : `${(bytes / (1024 * 1024)).toFixed(1)} MB`;

export default function MedidasAbrigoModule({
    legajoId,
    reuna = false,
    medidas,
    children,
}: Props) {
    const [abierta, alternar] = usePlegable('medidas-abrigo');
    const vigentes = medidas.filter(
        (medida) => medida.estado === 'Vigente',
    ).length;
    const resumen =
        medidas.length === 0
            ? 'Sin medidas'
            : `${vigentes} vigente${vigentes === 1 ? '' : 's'} · ${medidas.length} en total`;

    return (
        <Card className="gap-0 overflow-hidden rounded-2xl border-[#DCE3DF] !bg-white py-0">
            <CardHeader
                className={`bg-[#F8FAF9] px-5 py-4 ${abierta ? 'border-b border-[#E4E8E5]' : ''}`}
            >
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <button
                        type="button"
                        onClick={alternar}
                        aria-expanded={abierta}
                        aria-controls="seccion-medidas-abrigo"
                        className="-m-1 flex min-h-11 min-w-0 flex-1 flex-wrap items-center gap-2 rounded-lg p-1 text-left transition hover:bg-[#EEF3F0] sm:min-h-0"
                    >
                        <ChevronDown
                            className={`size-4 shrink-0 text-[#616c7c] transition-transform ${abierta ? '' : '-rotate-90'}`}
                        />
                        <CardTitle className="text-base font-semibold text-[#2C4A5E]">
                            Medidas de abrigo
                        </CardTitle>
                        <Badge
                            className={`ml-1 border-0 ${vigentes > 0 ? 'bg-[#EAF6EE] text-[#397461]' : 'bg-[#F2F7FB] text-[#35627A]'}`}
                        >
                            {resumen}
                        </Badge>
                    </button>
                </div>
            </CardHeader>

            <CardContent
                id="seccion-medidas-abrigo"
                hidden={!abierta}
                className="space-y-4 px-5 py-5"
            >
                {medidas.length > 0 ? (
                    medidas.map((medida) => (
                        <article
                            key={medida.id}
                            className="rounded-xl border border-[#DCE3DF] bg-[#FBFCFB] p-4"
                        >
                            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Badge
                                            className={
                                                medida.estado === 'Vigente'
                                                    ? 'border-0 bg-[#EAF6EE] text-[#397461]'
                                                    : 'border-0 bg-[#FCF1F3] text-[#9B5964]'
                                            }
                                        >
                                            {medida.estado}
                                        </Badge>
                                        <span className="text-sm font-semibold text-[#173247]">
                                            {medida.ubicacion_label}
                                        </span>
                                    </div>
                                    <p className="mt-2 text-sm text-[#2B2F36]">
                                        Del {formatDate(medida.fecha_inicio)} al{' '}
                                        {formatDate(medida.fecha_fin)} ·{' '}
                                        {medida.duracion_dias} días
                                    </p>
                                    {medida.estado === 'Vigente' && (
                                        <p className="mt-1 text-xs text-[#56735b]">
                                            {medida.dias_restantes} días
                                            restantes
                                        </p>
                                    )}
                                </div>
                                <Badge className="w-fit border-0 bg-[#F2F7FB] text-[#35627A]">
                                    {medida.actas.length} acta(s)
                                </Badge>
                            </div>

                            {medida.observaciones && (
                                <p className="mt-3 text-sm leading-6 whitespace-pre-line text-[#2B2F36]/75">
                                    {medida.observaciones}
                                </p>
                            )}

                            <div className="mt-4 flex flex-wrap gap-2">
                                {medida.actas.map((acta) => (
                                    <span
                                        key={acta.id}
                                        className="inline-flex flex-wrap gap-1.5"
                                    >
                                        <a
                                            href={acta.descarga_url}
                                            className="inline-flex min-h-11 items-center gap-2 rounded-lg border border-[#DCE3DF] bg-white px-3 py-2 text-xs font-semibold text-[#2C4A5E] transition hover:bg-[#F4F6F5] sm:min-h-0"
                                        >
                                            <Download className="size-3.5" />
                                            {acta.tipo_label}
                                            <span className="font-normal text-[#616c7c]">
                                                {formatSize(acta.tamanio)}
                                            </span>
                                        </a>
                                        {reuna && (
                                            <EnlaceReuna
                                                legajoId={legajoId}
                                                tipo="medida_acta"
                                                id={acta.id}
                                                nombre={acta.tipo_label}
                                            />
                                        )}
                                    </span>
                                ))}
                            </div>
                        </article>
                    ))
                ) : (
                    <p className="rounded-lg border border-dashed border-[#DCE3DF] bg-[#FAFBFA] px-4 py-5 text-sm text-[#616c7c]">
                        Sin medidas de abrigo.
                    </p>
                )}

                {children}
            </CardContent>
        </Card>
    );
}
