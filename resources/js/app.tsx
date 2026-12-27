import { createInertiaApp, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import BarraCarga from '@/components/barra-carga';
import { MessageSendingIndicator } from '@/components/message-sending-indicator';
import {
    NavigationSkeleton,
    SaveLoadingOverlay,
} from '@/components/navigation-skeleton';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { cargaGlobal, contieneArchivos } from '@/lib/carga-global';

const appName = import.meta.env.VITE_APP_NAME || 'Prodenya';

declare global {
    interface Window {
        __prodenyaInertiaAppInitialized?: boolean;
    }
}

type LoadingRequest = {
    kind: 'navigation' | 'mutation' | 'message';
    targetUrl: string;
    label?: string;
};

const hasText = (value: unknown): boolean =>
    typeof value === 'string' && value.trim() !== '';

const getVisitValue = (data: unknown, key: string): unknown => {
    if (data instanceof FormData) {
        return data.get(key);
    }

    if (typeof data === 'object' && data !== null) {
        return (data as Record<string, unknown>)[key];
    }

    return undefined;
};

const hasVisitFiles = (data: unknown, keys: string[]): boolean => {
    if (data instanceof FormData) {
        return Array.from(data.keys()).some((formKey) =>
            keys.some(
                (key) => formKey === key || formKey.startsWith(`${key}[`),
            ),
        );
    }

    return keys.some((key) => {
        const value = getVisitValue(data, key);

        return Array.isArray(value) && value.length > 0;
    });
};

const messageLoadingLabel = (
    targetUrl: string,
    data: unknown,
): string | null => {
    const path = new URL(targetUrl, window.location.origin).pathname;
    const isInternalMessage = /\/comunicacion\/\d+\/mensajes$/.test(path);
    const isInstitutionalMessage = /\/mailbox\/(send|\d+\/reply)$/.test(path);
    const isDerivation =
        /\/legajos\/\d+\/derivaciones$/.test(path) ||
        (/\/mailbox\/\d+\/clasificar$/.test(path) &&
            getVisitValue(data, 'estado') === 'Derivado');

    if (isDerivation) {
        return 'Enviando derivación';
    }

    if (!isInternalMessage && !isInstitutionalMessage) {
        return null;
    }

    const hasBody = hasText(
        getVisitValue(data, isInternalMessage ? 'cuerpo' : 'body'),
    );
    const hasDocumentation =
        hasVisitFiles(
            data,
            isInternalMessage
                ? ['archivos', 'archivos[]']
                : ['attachments', 'attachments[]'],
        ) ||
        (isInternalMessage &&
            hasText(getVisitValue(data, 'tipo_recurso')) &&
            hasText(getVisitValue(data, 'recurso_id')));

    if (hasBody && hasDocumentation) {
        return 'Enviando mensaje y documentación';
    }

    return hasDocumentation ? 'Enviando documentación' : 'Enviando mensaje';
};

function AppShell({ children }: { children: React.ReactNode }) {
    const [loadingRequest, setLoadingRequest] = useState<LoadingRequest | null>(
        null,
    );
    const mostrarIndicadorGlobal =
        loadingRequest?.kind === 'message' &&
        !/\/comunicacion\/\d+\/mensajes$/.test(
            new URL(loadingRequest.targetUrl, window.location.origin).pathname,
        );

    useEffect(() => {
        document.getElementById('initial-app-loader')?.remove();

        let timeout: number | undefined;
        let subiendoArchivos = false;

        const removeStartListener = router.on('start', (event) => {
            window.clearTimeout(timeout);
            const visit = event.detail.visit;
            const method = String(visit.method).toLowerCase();
            const targetUrl = String(visit.url);

            if (method !== 'get' && contieneArchivos(visit.data)) {
                subiendoArchivos = true;
                cargaGlobal.iniciar();

                return;
            }

            const label =
                method === 'get'
                    ? null
                    : messageLoadingLabel(targetUrl, visit.data);

            timeout = window.setTimeout(() => {
                setLoadingRequest({
                    kind:
                        method === 'get'
                            ? 'navigation'
                            : label
                              ? 'message'
                              : 'mutation',
                    targetUrl,
                    label: label ?? undefined,
                });
            }, 250);
        });

        const removeProgressListener = router.on('progress', (event) => {
            if (subiendoArchivos) {
                cargaGlobal.progreso(event.detail.progress?.percentage ?? null);
            }
        });

        const removeFinishListener = router.on('finish', () => {
            window.clearTimeout(timeout);
            setLoadingRequest(null);

            if (subiendoArchivos) {
                subiendoArchivos = false;
                cargaGlobal.terminar();
            }
        });

        return () => {
            window.clearTimeout(timeout);
            removeStartListener();
            removeProgressListener();
            removeFinishListener();
        };
    }, []);

    return (
        <>
            {children}
            {loadingRequest?.kind === 'navigation' && (
                <NavigationSkeleton targetUrl={loadingRequest.targetUrl} />
            )}
            <MessageSendingIndicator
                visible={mostrarIndicadorGlobal}
                label={loadingRequest?.label ?? 'Enviando mensaje'}
                iconOnly
                className="fixed right-4 bottom-4 z-[80] shadow-lg shadow-[#39795B]/10"
            />
            <SaveLoadingOverlay visible={loadingRequest?.kind === 'mutation'} />
            <BarraCarga />
            <Toaster />
        </>
    );
}

if (!window.__prodenyaInertiaAppInitialized) {
    window.__prodenyaInertiaAppInitialized = true;

    createInertiaApp({
        title: (title) => (title ? `${title} - ${appName}` : appName),
        layout: (name) => {
            switch (true) {
                case name === 'welcome':
                    return null;
                case name.startsWith('estadisticas/'):
                case name === 'mailbox/index':
                case name === 'tareas/index':
                case name === 'agenda/index':
                case name === 'auditoria/index':
                case name.startsWith('comunicacion/'):
                case name.startsWith('personas/'):
                case name.startsWith('legajos/'):
                case name.startsWith('intervenciones/'):
                case name.startsWith('actas/'):
                case name.startsWith('reuna/'):
                    return null;
                case name.startsWith('auth/'):
                    return AuthLayout;
                case name.startsWith('settings/'):
                    return [AppLayout, SettingsLayout];
                default:
                    return AppLayout;
            }
        },
        strictMode: true,
        withApp(app) {
            return (
                <TooltipProvider delayDuration={0}>
                    <AppShell>{app}</AppShell>
                </TooltipProvider>
            );
        },
        progress: false,
    });
}

router.on('start', () => {
    document.documentElement.classList.add('is-navigating');
});

// Lets the server-rendered site header (layouts/frontend) refresh its active links.
router.on('navigate', (event) => {
    const { page } = event.detail;

    document.dispatchEvent(
        new CustomEvent('prodenya:navigated', {
            detail: {
                url: page.url,
                comunicacionNoLeidos: page.props.comunicacionNoLeidos,
                notificacionesNoLeidas: page.props.notificacionesNoLeidas,
            },
        }),
    );
});

router.on('finish', () => {
    const root = document.documentElement;
    root.classList.remove('is-navigating', 'is-page-entering');
    requestAnimationFrame(() => {
        root.classList.add('is-page-entering');
        window.setTimeout(() => root.classList.remove('is-page-entering'), 220);
    });
});
