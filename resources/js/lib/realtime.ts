import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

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
};

/** Evento del DOM que reenvía cada notificación recibida por WebSocket. */
export const REALTIME_NOTIFICATION_EVENT = 'prodenya:realtime-notification';

export const isMensajePrivado = (notification: RealtimeNotification): boolean =>
    notification.evento === 'mensaje_privado';

let echo: Echo<'pusher'> | null = null;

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
            document.dispatchEvent(
                new CustomEvent<RealtimeNotification>(
                    REALTIME_NOTIFICATION_EVENT,
                    { detail: notification },
                ),
            );
        },
    );
}
