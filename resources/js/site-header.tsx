import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import PasskeyOnboardingModal from '@/components/passkey-onboarding-modal';
import { Toaster } from '@/components/ui/sonner';
import {
    avisarNotificacionesPendientes,
    marcarNotificacionesAvisadas,
    mostrarNotificacionBurbuja,
} from '@/lib/notificaciones-burbujas';
import {
    REALTIME_NOTIFICATION_EVENT,
    isMensajeEntregado,
    isMensajePrivado,
    startRealtimeNotifications,
} from '@/lib/realtime';
import type { RealtimeNotification } from '@/lib/realtime';

const currentUserId = document.querySelector<HTMLMetaElement>(
    'meta[name="prodenya-user-id"]',
)?.content;

document.addEventListener(REALTIME_NOTIFICATION_EVENT, (event) => {
    const notification = (event as CustomEvent<RealtimeNotification>).detail;

    if (isMensajeEntregado(notification)) {
        return;
    }

    if (currentUserId) {
        marcarNotificacionesAvisadas(currentUserId, [notification.id]);
    }

    const url = notification.url ?? null;
    const isViewingTarget =
        url !== null &&
        new URL(url, window.location.origin).pathname ===
            window.location.pathname;

    if (isMensajePrivado(notification) && isViewingTarget) {
        return;
    }

    mostrarNotificacionBurbuja(notification);
});

startRealtimeNotifications();

if (currentUserId) {
    void avisarNotificacionesPendientes(currentUserId);
}

type ReactMount = HTMLElement & {
    __prodenyaRoot?: Root;
};

const headerExtrasMount = document.querySelector<ReactMount>(
    '[data-site-header-extras]',
);

if (headerExtrasMount) {
    try {
        const standalone = headerExtrasMount.dataset.mode !== 'inertia';
        const passkeyEnabled = headerExtrasMount.dataset.passkeyEnabled === '1';
        const passkeyPasswordConfirmed =
            headerExtrasMount.dataset.passkeyPasswordConfirmed === '1';

        const root =
            headerExtrasMount.__prodenyaRoot ?? createRoot(headerExtrasMount);
        headerExtrasMount.__prodenyaRoot = root;

        root.render(
            <>
                <PasskeyOnboardingModal
                    enabled={passkeyEnabled}
                    passwordConfirmed={passkeyPasswordConfirmed}
                />
                {standalone && <Toaster />}
            </>,
        );
    } catch {
        headerExtrasMount.remove();
    }
}
