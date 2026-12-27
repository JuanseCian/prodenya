import { Download, ExternalLink } from 'lucide-react';
import { useState } from 'react';
import EnlaceDescarga from '@/components/enlace-descarga';

import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';

export type DocumentoVistaPrevia = {
    titulo: string;
    detalle: string;
    urlVer: string;
    urlDescarga: string;
};

const boton =
    'inline-flex h-11 items-center justify-center gap-1.5 rounded-md px-3.5 text-[13px] font-semibold transition focus-visible:ring-2 focus-visible:ring-[#2C4A5E]/30 focus-visible:outline-none sm:h-9';

/**
 * Vista previa de un documento para REUNA dentro de la página: el PDF o la imagen tal cual,
 * o el Word pasado a HTML por el servidor. En el celular ocupa toda la pantalla.
 */
export function ReunaVistaPrevia({
    documento,
    onCerrar,
}: {
    documento: DocumentoVistaPrevia | null;
    onCerrar: () => void;
}) {
    return (
        <Dialog
            open={documento !== null}
            onOpenChange={(abierto) => !abierto && onCerrar()}
        >
            {documento && (
                <DialogContent
                    className="flex w-full max-w-full flex-col gap-0 overflow-hidden rounded-none border-0 p-0 outline-none max-sm:inset-0 max-sm:translate-x-0 max-sm:translate-y-0 sm:h-[88vh] sm:max-w-4xl sm:rounded-lg sm:border"
                    // El foco queda en la ventana y no dentro del documento, así Escape la cierra.
                    onOpenAutoFocus={(evento) => {
                        evento.preventDefault();
                        (evento.currentTarget as HTMLElement).focus();
                    }}
                    tabIndex={-1}
                >
                    <VistaPrevia key={documento.urlVer} documento={documento} />
                </DialogContent>
            )}
        </Dialog>
    );
}

function VistaPrevia({ documento }: { documento: DocumentoVistaPrevia }) {
    const [cargando, setCargando] = useState(true);

    return (
        <>
            <header className="border-b border-[#E5EBE8] px-4 py-3 pr-12 sm:px-5">
                <DialogTitle className="truncate text-sm font-semibold text-[#173247]">
                    {documento.titulo}
                </DialogTitle>
                <DialogDescription className="truncate text-xs text-[#5d6f78]">
                    {documento.detalle}
                </DialogDescription>
            </header>

            <div className="relative min-h-0 flex-1 bg-[#EEF2F0]">
                {cargando && (
                    <div
                        className="absolute inset-0 grid place-items-center text-sm text-[#5d6f78]"
                        aria-live="polite"
                    >
                        <span className="animate-pulse">
                            Cargando vista previa…
                        </span>
                    </div>
                )}
                <iframe
                    src={documento.urlVer}
                    title={`Vista previa: ${documento.titulo}`}
                    onLoad={() => setCargando(false)}
                    className="size-full border-0"
                />
            </div>

            <footer className="flex items-center justify-end gap-2 border-t border-[#E5EBE8] px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] sm:px-5">
                <a
                    href={documento.urlVer}
                    target="_blank"
                    rel="noopener"
                    className={`${boton} border border-[#D5DDD8] bg-white text-[#2C4A5E] hover:bg-[#F3F6F4]`}
                >
                    <ExternalLink className="size-4" aria-hidden />
                    Abrir en otra pestaña
                </a>
                <EnlaceDescarga
                    href={documento.urlDescarga}
                    className={`${boton} bg-[#2C4A5E] text-white hover:bg-[#233D4E]`}
                >
                    <Download className="size-4" aria-hidden />
                    Descargar
                </EnlaceDescarga>
            </footer>
        </>
    );
}
