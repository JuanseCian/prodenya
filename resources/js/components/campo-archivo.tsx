import { CheckCircle2, UploadCloud, X } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import type { ChangeEvent, DragEvent } from 'react';
import { cn } from '@/lib/utils';

interface Props {
    label: string;
    /** Atributo accept del input, por ejemplo "application/pdf,image/jpeg,image/png". */
    accept: string;
    /** Texto de ayuda con formatos y tamaño, por ejemplo "PDF, JPG o PNG · hasta 10 MB". */
    formatos: string;
    archivos: File[];
    onCambiar: (archivos: File[]) => void;
    multiple?: boolean;
    /** Porcentaje de subida (0-100) mientras se envía el formulario. */
    progreso?: number | null;
    subiendo?: boolean;
    error?: string;
    disabled?: boolean;
    /** Versión más baja, para formularios con varios archivos o modales. */
    compacto?: boolean;
    id?: string;
    name?: string;
}

export function tamanoLegible(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1).replace('.', ',')} MB`;
}

function extension(archivo: File): string {
    const partes = archivo.name.split('.');

    return partes.length > 1 ? partes.pop()!.toUpperCase().slice(0, 4) : 'ARCH';
}

/** true si el archivo coincide con alguno de los tipos del atributo accept. */
export function coincideConAccept(archivo: File, accept: string): boolean {
    const tipos = accept
        .split(',')
        .map((tipo) => tipo.trim().toLowerCase())
        .filter(Boolean);

    if (tipos.length === 0) {
        return true;
    }

    const nombre = archivo.name.toLowerCase();
    const mime = archivo.type.toLowerCase();

    return tipos.some((tipo) => {
        if (tipo.startsWith('.')) {
            return nombre.endsWith(tipo);
        }

        if (tipo.endsWith('/*')) {
            return mime.startsWith(tipo.slice(0, -1));
        }

        return mime === tipo;
    });
}

/**
 * Zona para elegir o arrastrar archivos, con la lista de lo elegido y una línea fina
 * con el progreso mientras se sube.
 */
export default function CampoArchivo({
    label,
    accept,
    formatos,
    archivos,
    onCambiar,
    multiple = false,
    progreso = null,
    subiendo = false,
    error,
    disabled = false,
    compacto = false,
    id,
    name,
}: Props) {
    const idGenerado = useId();
    const idCampo = id ?? `archivo-${idGenerado}`;
    const input = useRef<HTMLInputElement>(null);
    const [arrastrando, setArrastrando] = useState(false);
    const [rechazados, setRechazados] = useState(false);

    const elegir = (lista: File[]) => {
        const validos = lista.filter((archivo) =>
            coincideConAccept(archivo, accept),
        );

        setRechazados(validos.length < lista.length);

        if (validos.length === 0) {
            return;
        }

        onCambiar(multiple ? [...archivos, ...validos] : validos.slice(0, 1));
    };

    const alElegir = (event: ChangeEvent<HTMLInputElement>) => {
        elegir(Array.from(event.target.files ?? []));
        event.target.value = '';
    };

    const alSoltar = (event: DragEvent<HTMLLabelElement>) => {
        event.preventDefault();
        setArrastrando(false);

        if (!disabled) {
            elegir(Array.from(event.dataTransfer.files));
        }
    };

    const quitar = (indice: number) => {
        onCambiar(archivos.filter((_, posicion) => posicion !== indice));
    };

    const porcentaje = progreso === null ? null : Math.round(progreso);

    return (
        <div className="grid gap-2">
            <span className="text-sm font-semibold text-[#2B2F36]">
                {label}
            </span>

            {(multiple || archivos.length === 0) && (
                <label
                    htmlFor={idCampo}
                    onDragEnter={(event) => {
                        event.preventDefault();
                        setArrastrando(true);
                    }}
                    onDragOver={(event) => event.preventDefault()}
                    onDragLeave={(event) => {
                        event.preventDefault();
                        setArrastrando(false);
                    }}
                    onDrop={alSoltar}
                    className={cn(
                        'flex cursor-pointer items-center gap-3 rounded-lg border border-dashed px-4 text-left transition-colors',
                        compacto ? 'min-h-14 py-2.5' : 'min-h-20 py-4',
                        arrastrando
                            ? 'border-[#2C4A5E] bg-[#2C4A5E]/5'
                            : 'border-[#C9D3CE] bg-[#FAFBFA] hover:border-[#2C4A5E]/50',
                        disabled && 'cursor-not-allowed opacity-60',
                        error && 'border-[#C24B4B]',
                    )}
                >
                    <UploadCloud
                        className="size-5 shrink-0 text-[#5B6B73]"
                        aria-hidden
                    />
                    <span className="min-w-0">
                        <span className="block text-sm font-medium text-[#2B2F36]">
                            {arrastrando
                                ? 'Soltá el archivo acá'
                                : 'Elegí un archivo o arrastralo acá'}
                        </span>
                        <span className="mt-0.5 block text-xs text-[#5B6B73]">
                            {formatos}
                        </span>
                    </span>
                    <input
                        ref={input}
                        id={idCampo}
                        name={name}
                        type="file"
                        accept={accept}
                        multiple={multiple}
                        disabled={disabled}
                        onChange={alElegir}
                        className="sr-only"
                    />
                </label>
            )}

            {archivos.length > 0 && (
                <ul className="grid gap-2">
                    {archivos.map((archivo, indice) => (
                        <li
                            key={`${archivo.name}-${archivo.size}-${indice}`}
                            className="flex animate-in items-center gap-3 rounded-lg border border-[#E1E7E3] bg-white px-3 py-2.5 fade-in-0 slide-in-from-top-1 motion-reduce:animate-none"
                        >
                            <span className="flex h-9 w-10 shrink-0 items-center justify-center rounded-md bg-[#F1F4F2] text-[10px] font-bold tracking-wide text-[#4D5D64]">
                                {extension(archivo)}
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="block truncate text-sm font-medium text-[#2B2F36]">
                                    {archivo.name}
                                </span>
                                <span className="mt-0.5 flex items-center gap-1.5 text-xs text-[#5B6B73]">
                                    {tamanoLegible(archivo.size)}
                                    <span aria-hidden>·</span>
                                    {subiendo ? (
                                        <span className="text-[#2C4A5E]">
                                            Subiendo
                                            {porcentaje !== null
                                                ? ` ${porcentaje}%`
                                                : '…'}
                                        </span>
                                    ) : (
                                        <span>Listo para guardar</span>
                                    )}
                                </span>
                                {subiendo && (
                                    <span
                                        className="mt-1.5 block h-0.5 overflow-hidden rounded-full bg-[#E5EBE8]"
                                        role="progressbar"
                                        aria-label={`Subiendo ${archivo.name}`}
                                        aria-valuemin={0}
                                        aria-valuemax={100}
                                        aria-valuenow={porcentaje ?? undefined}
                                    >
                                        {porcentaje === null ? (
                                            <span className="block h-full w-1/4 animate-[loading-progress_1.4s_ease-in-out_infinite] rounded-full bg-[#2C4A5E]/60 motion-reduce:w-full motion-reduce:animate-none" />
                                        ) : (
                                            <span
                                                className="block h-full rounded-full bg-[#2C4A5E]/60 transition-[width] duration-200 ease-out"
                                                style={{
                                                    width: `${Math.max(porcentaje, 4)}%`,
                                                }}
                                            />
                                        )}
                                    </span>
                                )}
                            </span>
                            {!subiendo && !multiple && (
                                <CheckCircle2
                                    className="size-4 shrink-0 text-[#39795B]"
                                    aria-hidden
                                />
                            )}
                            <button
                                type="button"
                                onClick={() => quitar(indice)}
                                disabled={subiendo || disabled}
                                className="inline-flex size-11 shrink-0 items-center justify-center rounded-md text-[#5B6B73] hover:bg-[#F1F4F2] hover:text-[#2B2F36] disabled:opacity-40 sm:size-8"
                                aria-label={`Quitar ${archivo.name}`}
                            >
                                <X className="size-4" aria-hidden />
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            {rechazados && (
                <p role="alert" className="text-xs text-[#9B3D3D]">
                    Ese formato no se acepta. {formatos}
                </p>
            )}
            {error && (
                <p role="alert" className="text-xs text-[#9B3D3D]">
                    {error}
                </p>
            )}
        </div>
    );
}
