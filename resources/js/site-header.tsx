import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import PasskeyOnboardingModal from '@/components/passkey-onboarding-modal';
import { NotificationCenter } from '@/components/notification-center';
import { Toaster } from '@/components/ui/sonner';
import notificaciones from '@/routes/notificaciones';
import type { NotificationItem } from '@/types';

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

const notificationsMount = document.querySelector<ReactMount>(
    '[data-site-header-notifications]',
);

if (notificationsMount) {
    try {
        const initialNotifications = JSON.parse(
            notificationsMount.dataset.notifications ?? '[]',
        ) as NotificationItem[];
        const initialUnreadCount = Number(
            notificationsMount.dataset.unreadCount ?? '0',
        );

        const root =
            notificationsMount.__prodenyaRoot ?? createRoot(notificationsMount);
        notificationsMount.__prodenyaRoot = root;

        root.render(
            <NotificationCenter
                initialNotifications={initialNotifications}
                initialUnreadCount={initialUnreadCount}
                standalone
                endpoint={notificaciones.index().url}
                placement="header"
            />,
        );
    } catch {
        notificationsMount.remove();
    }
}
