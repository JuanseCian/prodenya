import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

import mensajesRoutes from '@/routes/comunicacion/mensajes';

/**
 * Notificación de base de datos recibida en tiempo real por el canal privado
 * del usuario (ver `toArray()` de cada clase en app/Notifications).
 */
export type RealtimeNotification = {
    id: string;
    type: string;
    evento?: string;
    titulo?: string;
    mensaje?: string;
    url?: string | null;
    conversacion_id?: number;
    mensaje_id?: number;
};

/** Evento del DOM que reenvía cada notificación recibida por WebSocket. */
export const REALTIME_NOTIFICATION_EVENT = 'prodenya:realtime-notification';

export const isMensajePrivado = (notification: RealtimeNotification): boolean =>
    notification.evento === 'mensaje_privado';

export const isMensajeEntregado = (
    notification: RealtimeNotification,
): boolean => notification.evento === 'mensaje_entregado';

let echo: Echo<'pusher'> | null = null;

function reconocerEntrega(notification: RealtimeNotification): void {
    if (
        !notification.mensaje_id ||
        !notification.conversacion_id ||
        notification.mensaje_id < 1
    ) {
        return;
    }

    const csrfToken = document.querySelector<HTMLMetaElement>(
        'meta[name="csrf-token"]',
    )?.content;

    void fetch(
        mensajesRoutes.entregado.url({
            conversacion: notification.conversacion_id,
            mensaje: notification.mensaje_id,
        }),
        {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
            },
        },
    ).catch(() => undefined);
}

/**
 * Se conecta a Pusher y se suscribe a las notificaciones del usuario logueado.
 * Cada notificación se reenvía como evento del DOM para que la escuchen tanto
 * el header (Blade) como las páginas de Inertia.
 */
export function startRealtimeNotifications(): void {
    const userId = document.querySelector<HTMLMetaElement>(
        'meta[name="prodenya-user-id"]',
    )?.content;
    const key = import.meta.env.VITE_PUSHER_APP_KEY;

    if (echo || !userId || !key) {
        return;
    }

    echo = new Echo({
        broadcaster: 'pusher',
        Pusher,
        key,
        cluster: import.meta.env.VITE_PUSHER_APP_CLUSTER ?? 'mt1',
        forceTLS: true,
    });

    echo.private(`App.Models.User.${userId}`).notification(
        (notification: RealtimeNotification) => {
            if (isMensajePrivado(notification)) {
                reconocerEntrega(notification);
            }

            document.dispatchEvent(
                new CustomEvent<RealtimeNotification>(
                    REALTIME_NOTIFICATION_EVENT,
                    { detail: notification },
                ),
            );
        },
    );
}
