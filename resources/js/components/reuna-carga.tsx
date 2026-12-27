import { router } from '@inertiajs/react';
import { CheckCircle2, FileArchive, Undo2 } from 'lucide-react';
import { useState } from 'react';

import EnlaceDescarga from '@/components/enlace-descarga';
import legajoReunaRoutes from '@/routes/legajos/reuna';
import cargasRoutes from '@/routes/reuna/cargas';

export interface CargaReuna {
    cargado_en: string | null;
    cargado_por: string | null;
}

const formatoFechaHora = new Intl.DateTimeFormat('es-AR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
});

export function fechaCorta(valor: string | null): string {
    if (!valor) {
        return 'Sin fecha';
    }

    const fecha =
        valor.length === 10 ? new Date(`${valor}T12:00:00`) : new Date(valor);

    return formatoFechaHora.format(fecha);
}

/**
 * Estado de carga en REUNA: "Cargado · fecha · usuario", "Pendiente" (hay que cargarlo)
 * o "Sin cargar" (anterior a la fecha de corte, no se exige).
 */
export function EstadoCarga({
    carga,
    pendiente = false,
}: {
    carga: CargaReuna | null;
    pendiente?: boolean;
}) {
    if (!carga && pendiente) {
        return (
            <span className="inline-flex h-6 items-center rounded-md bg-[#FBEFD9] px-2 text-[11px] font-semibold text-[#7A4E0F]">
                Pendiente
            </span>
        );
    }

    if (!carga) {
        return (
            <span className="inline-flex h-6 items-center rounded-md bg-[#F6F1E6] px-2 text-[11px] font-medium text-[#6E5A2E]">
                Sin cargar
            </span>
        );
    }

    return (
        <span className="inline-flex min-h-6 flex-wrap items-center gap-1 rounded-md bg-[#EEF3EF] px-2 py-0.5 text-[11px] font-medium text-[#4A5E50]">
            <CheckCircle2 className="size-3.5" aria-hidden />
            Cargado {fechaCorta(carga.cargado_en)}
            {carga.cargado_por && <span>· {carga.cargado_por}</span>}
        </span>
    );
}

/**
 * Botón para marcar o desmarcar un elemento como cargado en REUNA.
 */
export function BotonMarcarCarga({
    tipo,
    id,
    cargado,
}: {
    tipo: string;
    id: number;
    cargado: boolean;
}) {
    const [enviando, setEnviando] = useState(false);
    const opciones = {
        preserveScroll: true,
        onStart: () => setEnviando(true),
        onFinish: () => setEnviando(false),
    };

    const alternar = () => {
        if (cargado) {
            router.delete(cargasRoutes.destroy.url({ tipo, id }), opciones);

            return;
        }

        router.post(
            cargasRoutes.store.url(),
            { items: [{ tipo, id }] },
            opciones,
        );
    };

    return (
        <button
            type="button"
            onClick={alternar}
            disabled={enviando}
            className={`inline-flex h-10 items-center justify-center gap-1.5 rounded-md px-3 text-[13px] font-medium transition focus-visible:ring-2 focus-visible:ring-[#2C4A5E]/30 focus-visible:outline-none disabled:opacity-60 sm:h-9 ${
                cargado
                    ? 'border border-[#D5DDD8] bg-white text-[#4D5D64] hover:bg-[#F3F6F4]'
                    : 'bg-[#2C4A5E] text-white hover:bg-[#233D4E]'
            }`}
        >
            {cargado ? (
                <>
                    <Undo2 className="size-4" aria-hidden />
                    Desmarcar
                </>
            ) : (
                <>
                    <CheckCircle2 className="size-4" aria-hidden />
                    Marcar cargado
                </>
            )}
        </button>
    );
}

/**
 * Enlace compacto para bajar un documento con el nombre y formato para REUNA.
 */
export function EnlaceReuna({
    legajoId,
    tipo,
    id,
    nombre,
}: {
    legajoId: number;
    tipo: string;
    id: number;
    nombre?: string;
}) {
    const descripcion = `Descargar para REUNA${nombre ? `: ${nombre}` : ''}`;

    return (
        <EnlaceDescarga
            href={legajoReunaRoutes.documento.url({
                legajo: legajoId,
                tipo,
                id,
            })}
            title={descripcion}
            aria-label={descripcion}
            className="inline-flex h-11 shrink-0 items-center justify-center gap-1 rounded-lg border border-[#DCE3DF] bg-white px-2.5 text-[11px] font-semibold tracking-wide text-[#4D5D64] transition hover:bg-[#F4F6F5] focus-visible:ring-2 focus-visible:ring-[#2C4A5E]/30 focus-visible:outline-none sm:h-9"
        >
            <FileArchive className="size-3.5" aria-hidden />
            REUNA
        </EnlaceDescarga>
    );
}
