import { usePage } from '@inertiajs/react';
import { Eraser, PenLine } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { PointerEvent } from 'react';

import { edit as urlPerfil } from '@/routes/profile';
import type { Auth, FirmaGuardada } from '@/types';

interface Props {
    value: string;
    onChange: (value: string) => void;
    label: string;
    /**
     * Muestra "Usar mi firma" para estampar la firma guardada del usuario que inició sesión.
     * Solo en las firmas del Servicio, nunca en las de la familia o el entrevistado.
     */
    permitirFirmaGuardada?: boolean;
}

type Origen = 'dibujo' | 'guardada' | null;

function cargarImagen(url: string): Promise<HTMLImageElement> {
    return new Promise((resolver, rechazar) => {
        const imagen = new Image();
        imagen.onload = () => resolver(imagen);
        imagen.onerror = () => rechazar(new Error('imagen'));
        imagen.src = url;
    });
}

export default function FirmaDigital({
    value,
    onChange,
    label,
    permitirFirmaGuardada = false,
}: Props) {
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const dibujando = useRef(false);
    const selector = useRef<HTMLDivElement>(null);
    const { auth } = usePage<{ auth?: Auth }>().props;
    const firmasGuardadas = auth?.firmas ?? [];
    const tieneFirmaGuardada = firmasGuardadas.length > 0;
    const [origen, setOrigen] = useState<Origen>(null);
    const [cargando, setCargando] = useState(false);
    const [eligiendo, setEligiendo] = useState(false);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        if (!eligiendo) {
            return;
        }

        const cerrarConEscape = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setEligiendo(false);
            }
        };
        const cerrarAfuera = (event: MouseEvent) => {
            if (!selector.current?.contains(event.target as Node)) {
                setEligiendo(false);
            }
        };

        document.addEventListener('keydown', cerrarConEscape);
        document.addEventListener('mousedown', cerrarAfuera);

        return () => {
            document.removeEventListener('keydown', cerrarConEscape);
            document.removeEventListener('mousedown', cerrarAfuera);
        };
    }, [eligiendo]);

    useEffect(() => {
        const canvas = canvasRef.current;

        if (!canvas) {
            return;
        }

        const rect = canvas.getBoundingClientRect();
        const ratio = window.devicePixelRatio || 1;
        const contexto = canvas.getContext('2d');

        canvas.width = rect.width * ratio;
        canvas.height = rect.height * ratio;
        contexto?.scale(ratio, ratio);

        if (contexto) {
            contexto.strokeStyle = '#2C4A5E';
            contexto.lineWidth = 2;
            contexto.lineCap = 'round';
            contexto.lineJoin = 'round';
        }
    }, []);

    const posicion = (event: PointerEvent<HTMLCanvasElement>) => {
        const canvas = canvasRef.current;
        const rect = canvas?.getBoundingClientRect();

        if (!rect) {
            return null;
        }

        return {
            x: event.clientX - rect.left,
            y: event.clientY - rect.top,
        };
    };

    const comenzar = (event: PointerEvent<HTMLCanvasElement>) => {
        const canvas = canvasRef.current;
        const contexto = canvas?.getContext('2d');
        const punto = posicion(event);

        if (!contexto || !punto) {
            return;
        }

        canvas?.setPointerCapture(event.pointerId);
        contexto.beginPath();
        contexto.moveTo(punto.x, punto.y);
        dibujando.current = true;
    };

    const dibujar = (event: PointerEvent<HTMLCanvasElement>) => {
        if (!dibujando.current) {
            return;
        }

        const contexto = canvasRef.current?.getContext('2d');
        const punto = posicion(event);

        if (!contexto || !punto) {
            return;
        }

        contexto.lineTo(punto.x, punto.y);
        contexto.stroke();
        setOrigen('dibujo');
        onChange(canvasRef.current?.toDataURL('image/png') ?? '');
    };

    const limpiar = () => {
        const canvas = canvasRef.current;
        const contexto = canvas?.getContext('2d');

        setOrigen(null);
        setError(null);

        if (!canvas || !contexto) {
            onChange('');

            return;
        }

        contexto.clearRect(0, 0, canvas.clientWidth, canvas.clientHeight);
        onChange('');
    };

    const alTocarUsarFirma = () => {
        if (firmasGuardadas.length > 1) {
            setEligiendo((abierto) => !abierto);

            return;
        }

        void usarFirmaGuardada(firmasGuardadas[0]);
    };

    const usarFirmaGuardada = async (firma: FirmaGuardada) => {
        setEligiendo(false);
        setCargando(true);
        setError(null);

        try {
            const respuesta = await fetch(firma.url, {
                credentials: 'same-origin',
                headers: { Accept: 'image/png' },
            });

            if (!respuesta.ok) {
                throw new Error('firma');
            }

            const direccion = URL.createObjectURL(await respuesta.blob());

            try {
                const imagen = await cargarImagen(direccion);
                const canvas = canvasRef.current;
                const contexto = canvas?.getContext('2d');

                if (!canvas || !contexto) {
                    throw new Error('lienzo');
                }

                const ancho = canvas.clientWidth;
                const alto = canvas.clientHeight;
                const margen = 8;
                const escala = Math.min(
                    (ancho - margen * 2) / imagen.width,
                    (alto - margen * 2) / imagen.height,
                    2,
                );
                const anchoFirma = imagen.width * escala;
                const altoFirma = imagen.height * escala;

                contexto.clearRect(0, 0, ancho, alto);
                contexto.drawImage(
                    imagen,
                    (ancho - anchoFirma) / 2,
                    (alto - altoFirma) / 2,
                    anchoFirma,
                    altoFirma,
                );
                setOrigen('guardada');
                onChange(canvas.toDataURL('image/png'));
            } finally {
                URL.revokeObjectURL(direccion);
            }
        } catch {
            setError('No se pudo cargar tu firma guardada.');
        } finally {
            setCargando(false);
        }
    };

    return (
        <div>
            <div className="mb-2 flex items-center justify-between gap-3">
                <p className="min-w-0 text-sm font-semibold text-[#285E46]">
                    {label}
                </p>
                <div className="relative -mr-2 flex shrink-0 items-center">
                    {permitirFirmaGuardada && tieneFirmaGuardada && (
                        <div ref={selector} className="relative">
                            <button
                                type="button"
                                onClick={alTocarUsarFirma}
                                disabled={cargando}
                                aria-haspopup={
                                    firmasGuardadas.length > 1
                                        ? 'dialog'
                                        : undefined
                                }
                                aria-expanded={
                                    firmasGuardadas.length > 1
                                        ? eligiendo
                                        : undefined
                                }
                                className="inline-flex min-h-11 items-center gap-1 rounded-md px-2 text-xs font-semibold text-[#2C4A5E] hover:underline disabled:opacity-60 sm:min-h-8"
                            >
                                <PenLine size={13} aria-hidden />
                                {cargando ? 'Cargando…' : 'Usar mi firma'}
                            </button>
                            {eligiendo && (
                                <div
                                    role="dialog"
                                    aria-label="Elegí cuál de tus firmas usar"
                                    className="absolute right-0 z-30 mt-1 w-64 animate-in rounded-lg border border-[#DCE3DF] bg-white p-2 shadow-lg shadow-black/5 fade-in-0 zoom-in-95 motion-reduce:animate-none"
                                >
                                    <p className="px-1 pb-2 text-xs font-semibold text-[#4D5D64]">
                                        Elegí cuál usar
                                    </p>
                                    <div className="grid gap-2">
                                        {firmasGuardadas.map(
                                            (firma, indice) => (
                                                <button
                                                    key={firma.id}
                                                    type="button"
                                                    onClick={() =>
                                                        void usarFirmaGuardada(
                                                            firma,
                                                        )
                                                    }
                                                    className="flex min-h-16 items-center justify-center rounded-md border border-[#E1E7E3] bg-[#FAFBFA] p-2 hover:border-[#2C4A5E]/50 focus-visible:ring-2 focus-visible:ring-[#2C4A5E]/30 focus-visible:outline-none"
                                                    aria-label={`Usar la firma ${indice + 1}`}
                                                >
                                                    <img
                                                        src={firma.url}
                                                        alt=""
                                                        className="max-h-12 w-auto max-w-full object-contain"
                                                    />
                                                </button>
                                            ),
                                        )}
                                    </div>
                                </div>
                            )}
                        </div>
                    )}
                    <button
                        type="button"
                        onClick={limpiar}
                        className="inline-flex min-h-11 items-center gap-1 rounded-md px-2 text-xs font-semibold text-[#616c7c] hover:text-[#2C4A5E] sm:min-h-8"
                    >
                        <Eraser size={13} aria-hidden />
                        Limpiar
                    </button>
                </div>
            </div>
            <div className="overflow-hidden rounded-md border border-dashed border-[#B9C5BD] bg-[#FAFBFA]">
                <canvas
                    ref={canvasRef}
                    width={640}
                    height={160}
                    onPointerDown={comenzar}
                    onPointerMove={dibujar}
                    onPointerUp={() => {
                        dibujando.current = false;
                    }}
                    onPointerCancel={() => {
                        dibujando.current = false;
                    }}
                    className="block h-36 w-full cursor-crosshair touch-none"
                    aria-label={label}
                />
            </div>
            {error && (
                <p role="alert" className="mt-1 text-xs text-[#9B3D3D]">
                    {error}
                </p>
            )}
            {value && !error && (
                <p className="mt-1 text-xs text-[#285E46]">
                    {origen === 'guardada'
                        ? 'Se usará tu firma guardada.'
                        : 'Firma dibujada lista para guardar.'}
                </p>
            )}
            {permitirFirmaGuardada && !tieneFirmaGuardada && !value && (
                <p className="mt-1 text-xs text-[#5d6f78]">
                    Podés guardar tu firma en{' '}
                    <a
                        href={urlPerfil.url()}
                        target="_blank"
                        rel="noopener"
                        className="font-medium text-[#2C4A5E] underline-offset-2 hover:underline"
                    >
                        Mi perfil
                    </a>{' '}
                    para usarla acá.
                </p>
            )}
        </div>
    );
}
