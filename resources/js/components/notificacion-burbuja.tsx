import {
    Bell,
    CalendarClock,
    FolderInput,
    Megaphone,
    MessageCircle,
    X,
} from 'lucide-react';
import type { ReactNode } from 'react';

import type { RealtimeNotification } from '@/lib/realtime';

type NotificacionBurbujaProps = {
    notification: RealtimeNotification;
    onOpen: () => void;
    onDismiss: () => void;
};

type Variante = {
    etiqueta: string;
    icon: ReactNode;
    iconClass: string;
};

const variantes: Record<string, Variante> = {
    mensaje_privado: {
        etiqueta: 'Mensaje',
        icon: <MessageCircle size={18} strokeWidth={2.2} />,
        iconClass: 'bg-[#E3F0E6] text-[#41634A]',
    },
    aviso_publicado: {
        etiqueta: 'Aviso',
        icon: <Megaphone size={18} strokeWidth={2.2} />,
        iconClass: 'bg-[#E4EEF3] text-[#2C4A5E]',
    },
    derivacion_por_vencer: {
        etiqueta: 'Vencimiento',
        icon: <CalendarClock size={18} strokeWidth={2.2} />,
        iconClass: 'bg-[#FBF1DC] text-[#8A6420]',
    },
    medida_abrigo_por_vencer: {
        etiqueta: 'Vencimiento',
        icon: <CalendarClock size={18} strokeWidth={2.2} />,
        iconClass: 'bg-[#FBF1DC] text-[#8A6420]',
    },
};

const varianteDerivacion: Variante = {
    etiqueta: 'Derivación',
    icon: <FolderInput size={18} strokeWidth={2.2} />,
    iconClass: 'bg-[#EEE8F6] text-[#5B4380]',
};

const varianteGeneral: Variante = {
    etiqueta: 'Notificación',
    icon: <Bell size={18} strokeWidth={2.2} />,
    iconClass: 'bg-[#E4EEF3] text-[#2C4A5E]',
};

function obtenerVariante(evento: string | undefined): Variante {
    if (!evento) {
        return varianteGeneral;
    }

    if (variantes[evento]) {
        return variantes[evento];
    }

    return evento.startsWith('derivacion')
        ? varianteDerivacion
        : varianteGeneral;
}

/**
 * Burbuja emergente (abajo a la derecha) que muestra un mensaje o una
 * notificación recibida en tiempo real. Toda la burbuja es clickeable y lleva
 * al destino de la notificación cuando tiene uno.
 */
export function NotificacionBurbuja({
    notification,
    onOpen,
    onDismiss,
}: NotificacionBurbujaProps) {
    const variante = obtenerVariante(notification.evento);
    const tieneDestino = Boolean(notification.url);

    return (
        <div
            role="status"
            aria-live="polite"
            className="prodenya-toast-motion pointer-events-auto relative w-[min(calc(100vw-2rem),370px)] rounded-2xl rounded-br-md border border-[#DFE4EA] bg-white text-[#243140] shadow-xl shadow-[#173247]/12 dark:border-[#3B4552] dark:bg-[#232A34] dark:text-[#EDF1F5]"
        >
            <button
                type="button"
                onClick={tieneDestino ? onOpen : onDismiss}
                className="flex w-full items-start gap-3 rounded-2xl rounded-br-md p-3.5 pr-10 text-left transition hover:bg-[#F7F9F8] focus-visible:ring-2 focus-visible:ring-[#6B8F71]/50 focus-visible:outline-none dark:hover:bg-white/5"
            >
                <span
                    aria-hidden="true"
                    className={`grid size-10 shrink-0 place-items-center rounded-full ${variante.iconClass}`}
                >
                    {variante.icon}
                </span>
                <span className="min-w-0 flex-1">
                    <span className="block text-[11px] leading-4 font-semibold tracking-wide text-[#2B2F36]/50 uppercase dark:text-white/50">
                        {variante.etiqueta}
                    </span>
                    <span className="block truncate text-sm leading-5 font-semibold">
                        {notification.titulo ?? 'Nueva notificación'}
                    </span>
                    {notification.mensaje && (
                        <span className="mt-0.5 line-clamp-3 block text-sm leading-5 break-words text-[#2B2F36]/70 dark:text-white/70">
                            {notification.mensaje}
                        </span>
                    )}
                    {tieneDestino && (
                        <span className="mt-1.5 block text-xs font-semibold text-[#41634A] dark:text-[#9CC5A5]">
                            Ver
                        </span>
                    )}
                </span>
            </button>
            <button
                type="button"
                aria-label="Cerrar notificación"
                onClick={onDismiss}
                className="absolute top-2 right-2 grid size-7 place-items-center rounded-lg text-[#2B2F36]/45 transition hover:bg-[#F4F6F5] hover:text-[#173247] focus-visible:ring-2 focus-visible:ring-[#6B8F71]/50 focus-visible:outline-none dark:text-white/45 dark:hover:bg-white/10 dark:hover:text-white"
            >
                <X size={16} />
            </button>
        </div>
    );
}
