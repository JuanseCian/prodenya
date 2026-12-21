import { CheckCircle2, Info, TriangleAlert, X } from 'lucide-react';
import type { ReactNode } from 'react';

import type { FlashToast } from '@/types/ui';

type ProdenyaToastProps = FlashToast & {
    onDismiss: () => void;
};

const styles: Record<
    FlashToast['type'],
    { title: string; icon: ReactNode; iconClass: string; accentClass: string }
> = {
    success: {
        title: 'Listo',
        icon: <CheckCircle2 size={20} strokeWidth={2.2} />,
        iconClass: 'bg-[#E3F0E6] text-[#285E46]',
        accentClass: 'bg-[#39795B]',
    },
    info: {
        title: 'Información',
        icon: <Info size={20} strokeWidth={2.2} />,
        iconClass: 'bg-[#E4EEF3] text-[#2C4A5E]',
        accentClass: 'bg-[#2C4A5E]',
    },
    warning: {
        title: 'Atención',
        icon: <TriangleAlert size={20} strokeWidth={2.2} />,
        iconClass: 'bg-[#FBF1DC] text-[#8A5D10]',
        accentClass: 'bg-[#8A5D10]',
    },
    error: {
        title: 'No se pudo completar',
        icon: <TriangleAlert size={20} strokeWidth={2.2} />,
        iconClass: 'bg-[#F8E1DD] text-[#A84635]',
        accentClass: 'bg-[#A84635]',
    },
};

export function ProdenyaToast({
    type,
    title,
    message,
    onDismiss,
}: ProdenyaToastProps) {
    const variant = styles[type];

    return (
        <div
            role={type === 'error' ? 'alert' : 'status'}
            className="prodenya-toast-motion pointer-events-auto relative flex w-[min(calc(100vw-2rem),390px)] items-start gap-3 overflow-hidden rounded-lg border border-[#DFE4EA] bg-white p-4 text-[#243140] dark:border-[#3B4552] dark:bg-[#232A34] dark:text-[#EDF1F5]"
        >
            <span
                aria-hidden="true"
                className={`absolute inset-y-0 left-0 w-1 ${variant.accentClass}`}
            />
            <span
                aria-hidden="true"
                className={`mt-0.5 grid size-9 shrink-0 place-items-center rounded-lg ${variant.iconClass}`}
            >
                {variant.icon}
            </span>
            <div className="min-w-0 flex-1 pr-1">
                <p className="text-sm leading-5 font-semibold">
                    {title ?? variant.title}
                </p>
                <p className="mt-0.5 text-sm leading-5 break-words text-[#2B2F36]/80 dark:text-white/70">
                    {message}
                </p>
            </div>
            <button
                type="button"
                aria-label="Cerrar notificación"
                onClick={onDismiss}
                className="-mt-2 -mr-2 grid size-10 shrink-0 place-items-center rounded-lg text-[#5d6f78] transition hover:bg-[#F4F6F5] hover:text-[#173247] focus-visible:ring-2 focus-visible:ring-[#6B8F71]/50 focus-visible:outline-none dark:text-white/70 dark:hover:bg-white/10 dark:hover:text-white"
            >
                <X size={16} />
            </button>
        </div>
    );
}
