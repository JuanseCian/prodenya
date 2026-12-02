import { Clock3 } from 'lucide-react';

type Props = {
    label: string;
    visible?: boolean;
    compact?: boolean;
    iconOnly?: boolean;
    className?: string;
};

export function MessageSendingIndicator({
    label,
    visible = true,
    compact = false,
    iconOnly = false,
    className = '',
}: Props) {
    return (
        <div
            className={`flex items-center gap-2.5 rounded-xl border border-[#CFE1D4] bg-[#F1F8F3] text-xs font-semibold text-[#267148] transition-opacity duration-150 ${iconOnly ? 'size-10 justify-center p-2' : compact ? 'px-3 py-2' : 'px-3.5 py-2.5'} ${visible ? 'opacity-100' : 'pointer-events-none invisible opacity-0'} ${className}`}
            role="status"
            aria-live="polite"
            aria-hidden={!visible}
            title={iconOnly ? label : undefined}
        >
            <span className="relative flex size-7 shrink-0 items-center justify-center rounded-lg bg-white text-[#39795B] shadow-sm">
                <Clock3 className="size-4 motion-safe:animate-pulse" />
                <span className="absolute -right-0.5 -bottom-0.5 size-2 rounded-full bg-[#7DB493] motion-safe:animate-ping" />
            </span>
            <span className={iconOnly ? 'sr-only' : undefined}>{label}</span>
        </div>
    );
}
