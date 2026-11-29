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

let echo: Echo<'reverb'> | null = null;

/**
 * Se conecta a Reverb y se suscribe a las notificaciones del usuario logueado.
 * Cada notificación se reenvía como evento del DOM para que la escuchen tanto
 * el header (Blade) como las páginas de Inertia.
 */
export function startRealtimeNotifications(): void {
    const userId = document.querySelector<HTMLMetaElement>(
        'meta[name="prodenya-user-id"]',
    )?.content;
    const key = import.meta.env.VITE_REVERB_APP_KEY;

    if (echo || !userId || !key) {
        return;
    }

    const scheme = import.meta.env.VITE_REVERB_SCHEME ?? 'https';
    const port = Number(
        import.meta.env.VITE_REVERB_PORT ?? (scheme === 'https' ? 443 : 80),
    );

    echo = new Echo({
        broadcaster: 'reverb',
        Pusher,
        key,
        wsHost: import.meta.env.VITE_REVERB_HOST ?? window.location.hostname,
        wsPort: port,
        wssPort: port,
        forceTLS: scheme === 'https',
        enabledTransports: ['ws', 'wss'],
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
