import { toast } from 'sonner';

import { NotificacionBurbuja } from '@/components/notificacion-burbuja';
import type { RealtimeNotification } from '@/lib/realtime';
import { pendientes } from '@/routes/notificaciones';

/** Notificación sin leer agrupada (ver NotificacionController::pendientes). */
type NotificacionPendiente = RealtimeNotification & {
    ids: string[];
};

/** Cuántas burbujas se muestran al ingresar antes de resumir el resto. */
const MAXIMO_BURBUJAS = 3;

/** Cuántos ids de notificaciones ya mostradas se recuerdan por usuario. */
const MAXIMO_RECORDADOS = 300;

/** Espera para que el Toaster de la página termine de montarse. */
const DEMORA_MS = 800;

const DURACION_MS = 8000;

const claveAlmacenamiento = (userId: string): string =>
    `prodenya.notificaciones-avisadas.${userId}`;

const leerAvisadas = (userId: string): string[] => {
    try {
        const guardado = JSON.parse(
            localStorage.getItem(claveAlmacenamiento(userId)) ?? '[]',
        );

        return Array.isArray(guardado) ? guardado.map(String) : [];
    } catch {
        return [];
    }
};

/**
 * Recuerda que estas notificaciones ya se mostraron como burbuja, para no
 * repetirlas en cada recarga de página.
 */
export function marcarNotificacionesAvisadas(
    userId: string,
    ids: string[],
): void {
    if (ids.length === 0) {
        return;
    }

    const avisadas = [...new Set([...leerAvisadas(userId), ...ids])].slice(
        -MAXIMO_RECORDADOS,
    );

    try {
        localStorage.setItem(
            claveAlmacenamiento(userId),
            JSON.stringify(avisadas),
        );
    } catch {
        // Sin localStorage solo se pierde la deduplicación entre recargas.
    }
}

/** Muestra una notificación como burbuja abajo a la derecha. */
export function mostrarNotificacionBurbuja(
    notification: RealtimeNotification,
): void {
    const url = notification.url ?? null;

    toast.custom(
        (id) => (
            <NotificacionBurbuja
                notification={notification}
                onOpen={() => {
                    toast.dismiss(id);

                    if (url) {
                        window.location.assign(url);
                    }
                }}
                onDismiss={() => toast.dismiss(id)}
            />
        ),
        { id: `notificacion-${notification.id}`, duration: DURACION_MS },
    );
}

const pedirPendientes = async (): Promise<NotificacionPendiente[]> => {
    try {
        const response = await fetch(pendientes.url(), {
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        return response.ok
            ? ((await response.json()) as NotificacionPendiente[])
            : [];
    } catch {
        return [];
    }
};

/**
 * Al ingresar, muestra como burbujas los mensajes y notificaciones que el
 * usuario recibió mientras no estaba conectado. Cada notificación se muestra
 * una sola vez por navegador, aunque siga sin leer.
 */
export async function avisarNotificacionesPendientes(
    userId: string,
): Promise<void> {
    const [notificaciones] = await Promise.all([
        pedirPendientes(),
        new Promise((resolve) => window.setTimeout(resolve, DEMORA_MS)),
    ]);

    const avisadas = new Set(leerAvisadas(userId));
    const nuevas = notificaciones.filter((notificacion) =>
        notificacion.ids.some((id) => !avisadas.has(id)),
    );

    if (nuevas.length === 0) {
        return;
    }

    nuevas.slice(0, MAXIMO_BURBUJAS).forEach(mostrarNotificacionBurbuja);

    const restantes = nuevas.length - MAXIMO_BURBUJAS;

    if (restantes > 0) {
        mostrarNotificacionBurbuja({
            id: 'pendientes-restantes',
            type: 'resumen',
            titulo:
                restantes === 1
                    ? 'Tenés 1 notificación más sin leer'
                    : `Tenés ${restantes} notificaciones más sin leer`,
            mensaje: 'Revisalas en la campana de notificaciones.',
            url: null,
        });
    }

    marcarNotificacionesAvisadas(
        userId,
        nuevas.flatMap((notificacion) => notificacion.ids),
    );
}
