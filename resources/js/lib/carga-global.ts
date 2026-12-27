/**
 * Estado de la línea de carga fina del borde superior: subidas de archivos (con el progreso
 * real que informa Inertia) y descargas iniciadas con {@link descargarConProgreso}.
 */
export type EstadoCarga =
    | { fase: 'inactiva' }
    | { fase: 'activa'; porcentaje: number | null }
    | { fase: 'terminando' };

type Oyente = () => void;

let estado: EstadoCarga = { fase: 'inactiva' };
let activas = 0;
let temporizador: number | undefined;
const oyentes = new Set<Oyente>();

function emitir(nuevo: EstadoCarga): void {
    estado = nuevo;
    oyentes.forEach((oyente) => oyente());
}

export const cargaGlobal = {
    suscribir(oyente: Oyente): () => void {
        oyentes.add(oyente);

        return () => oyentes.delete(oyente);
    },

    estado(): EstadoCarga {
        return estado;
    },

    iniciar(): void {
        activas += 1;
        window.clearTimeout(temporizador);
        emitir({ fase: 'activa', porcentaje: null });
    },

    /** Porcentaje real de 0 a 100, o null si no se conoce el tamaño. */
    progreso(porcentaje: number | null): void {
        if (estado.fase !== 'activa') {
            activas = Math.max(activas, 1);
        }

        emitir({
            fase: 'activa',
            porcentaje:
                porcentaje === null
                    ? null
                    : Math.min(100, Math.max(0, porcentaje)),
        });
    },

    terminar(): void {
        activas = Math.max(0, activas - 1);

        if (activas > 0 || estado.fase === 'inactiva') {
            return;
        }

        emitir({ fase: 'terminando' });
        window.clearTimeout(temporizador);
        temporizador = window.setTimeout(
            () => emitir({ fase: 'inactiva' }),
            450,
        );
    },
};

/** true si los datos de una visita incluyen algún archivo. */
export function contieneArchivos(datos: unknown): boolean {
    if (datos instanceof Blob) {
        return true;
    }

    if (typeof FileList !== 'undefined' && datos instanceof FileList) {
        return datos.length > 0;
    }

    if (datos instanceof FormData) {
        return Array.from(datos.values()).some(
            (valor) => valor instanceof Blob,
        );
    }

    if (Array.isArray(datos)) {
        return datos.some(contieneArchivos);
    }

    if (datos && typeof datos === 'object') {
        return Object.values(datos).some(contieneArchivos);
    }

    return false;
}
