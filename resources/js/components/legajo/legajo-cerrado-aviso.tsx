import { Lock, LockOpen } from 'lucide-react';

type Props = {
    fechaCierre?: string | null;
    motivo?: string | null;
    puedeReabrir?: boolean;
    onReabrir?: () => void;
};

/** Franja que avisa que el legajo está cerrado y en solo lectura. */
export default function LegajoCerradoAviso({
    fechaCierre = null,
    motivo = null,
    puedeReabrir = false,
    onReabrir,
}: Props) {
    return (
        <div
            role="status"
            className="mb-4 flex flex-col gap-3 rounded-lg border border-[#E8D7DA] bg-[#FFF8F8] px-4 py-3 text-sm text-[#5E2A33] sm:flex-row sm:items-center sm:justify-between"
        >
            <p className="flex min-w-0 items-start gap-2">
                <Lock size={15} className="mt-0.5 shrink-0" aria-hidden />
                <span className="min-w-0">
                    <span className="font-semibold">
                        Legajo cerrado
                        {fechaCierre ? ` el ${fechaCierre}` : ''}
                    </span>
                    <span className="text-[#7E3845]"> · Solo lectura</span>
                    {motivo && (
                        <span className="mt-0.5 line-clamp-2 block break-words text-[#7E3845]">
                            {motivo}
                        </span>
                    )}
                </span>
            </p>
            {puedeReabrir && onReabrir && (
                <button
                    type="button"
                    onClick={onReabrir}
                    className="inline-flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-lg border border-[#E3C9CE] bg-white px-3.5 text-[13px] font-medium text-[#7E3845] transition hover:bg-[#FCF1F3] focus-visible:ring-2 focus-visible:ring-[#E8A49B] sm:h-9"
                >
                    <LockOpen size={15} aria-hidden />
                    Reabrir
                </button>
            )}
        </div>
    );
}
