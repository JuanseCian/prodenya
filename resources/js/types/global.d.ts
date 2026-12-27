import type { Auth } from '@/types/auth';

declare module 'react' {
    // eslint-disable-next-line @typescript-eslint/no-unused-vars
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            can: {
                accessMailbox: boolean;
                accessStatistics: boolean;
                accessTasks: boolean;
                accessAgenda: boolean;
                accessActas: boolean;
            };
            notificacionesNoLeidas: number;
            [key: string]: unknown;
        };
    }
}
