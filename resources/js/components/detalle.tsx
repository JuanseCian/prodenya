import type { ReactNode } from 'react';

import { Badge } from '@/components/ui/badge';

export const FONT_HEADING = "'Lora', serif";
export const FONT_BODY = "'Public Sans', sans-serif";

export const NIVEL_ESTILO: Record<string, string> = {
    Bajo: 'bg-[#EEF3EF] text-[#4A5E50]',
    Medio: 'bg-[#F6F1E6] text-[#6E5A2E]',
    Alto: 'bg-[#F6EDE6] text-[#7A4E33]',
    Critico: 'bg-[#F5E7E4] text-[#8A3F33]',
};

export function NivelBadge({
    nivel,
    className = '',
}: {
    nivel: string;
    className?: string;
}) {
    return (
        <Badge
            className={`border-0 ${NIVEL_ESTILO[nivel] ?? 'bg-[#EEF0ED] text-[#2B2F36]'} ${className}`}
        >
            {nivel === 'Critico' ? 'Crítico' : nivel}
        </Badge>
    );
}

export function Dato({
    etiqueta,
    children,
    className,
}: {
    etiqueta: string;
    children?: ReactNode;
    /** Clases del contenedor del par etiqueta/valor (por ejemplo, para ocupar dos columnas). */
    className?: string;
}) {
    return (
        <div className={className}>
            <dt className="text-[length:calc(0.68rem_+_2px)] font-bold tracking-[0.12em] text-[#56735b] uppercase">
                {etiqueta}
            </dt>
            <dd className="mt-1 text-sm whitespace-pre-line text-[#2B2F36]">
                {children || '—'}
            </dd>
        </div>
    );
}

export function AvisoEstado({ mensaje }: { mensaje?: string | null }) {
    if (!mensaje) {
        return null;
    }

    return (
        <div
            role="status"
            className="mb-6 rounded-lg border border-[#BDE3CB] bg-[#E8F7EF] px-4 py-3 text-sm font-medium text-[#267148]"
        >
            {mensaje}
        </div>
    );
}
