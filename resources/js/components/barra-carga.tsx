import { useSyncExternalStore } from 'react';
import { cargaGlobal } from '@/lib/carga-global';

/**
 * Línea de carga de 2 px en el borde superior. Avanza con el porcentaje real cuando se conoce,
 * se desliza cuando no, y al terminar se completa y se desvanece.
 */
export default function BarraCarga() {
    const estado = useSyncExternalStore(
        cargaGlobal.suscribir,
        cargaGlobal.estado,
        cargaGlobal.estado,
    );

    if (estado.fase === 'inactiva') {
        return null;
    }

    const porcentaje = estado.fase === 'terminando' ? 100 : estado.porcentaje;
    const indeterminada = porcentaje === null;

    return (
        <div
            className={`pointer-events-none fixed inset-x-0 top-0 z-[90] h-0.5 overflow-hidden transition-opacity duration-300 ${
                estado.fase === 'terminando'
                    ? 'opacity-0 delay-150'
                    : 'opacity-100'
            }`}
            role="progressbar"
            aria-label="Cargando archivo"
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={indeterminada ? undefined : Math.round(porcentaje)}
            data-testid="barra-carga"
        >
            {indeterminada ? (
                <div className="h-full w-1/4 animate-[loading-progress_1.4s_ease-in-out_infinite] rounded-full bg-[#2C4A5E]/60 motion-reduce:w-full motion-reduce:animate-none" />
            ) : (
                <div
                    className="h-full rounded-r-full bg-[#2C4A5E]/60 transition-[width] duration-200 ease-out"
                    style={{ width: `${Math.max(porcentaje, 4)}%` }}
                />
            )}
        </div>
    );
}
