import { useEffect, useState } from 'react';

/** Espera máxima para abrir un correo antes de ofrecer reintentar. */
export const ESPERA_MAXIMA_DETALLE_MS = 15_000;

type EstadoDetalle<T> = {
    /** Detalle completo del correo, o null mientras carga o si falló. */
    detalle: T | null;
    /** Mensaje para mostrar si la carga falló o tardó demasiado. */
    error: string | null;
    cargando: boolean;
    /** Vuelve a pedir el correo abierto (tras un error o un cambio en el servidor). */
    recargar: () => void;
};

/**
 * Carga el detalle del correo abierto desde `url` (null: ningún correo abierto).
 * Nunca queda cargando para siempre: si el servidor falla, responde algo que no es JSON
 * o tarda más de {@link ESPERA_MAXIMA_DETALLE_MS}, devuelve un error para ofrecer "Reintentar".
 */
export function useDetalleCorreo<T>(url: string | null): EstadoDetalle<T> {
    const [detalle, setDetalle] = useState<T | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [intento, setIntento] = useState(0);
    const [urlActual, setUrlActual] = useState(url);

    // Al abrir otro correo se descarta el anterior (ajuste durante el render, sin efecto).
    if (urlActual !== url) {
        setUrlActual(url);
        setDetalle(null);
        setError(null);
    }

    useEffect(() => {
        if (url === null) {
            return;
        }

        const controller = new AbortController();
        let vencido = false;
        const limite = window.setTimeout(() => {
            vencido = true;
            controller.abort();
        }, ESPERA_MAXIMA_DETALLE_MS);

        fetch(url, {
            signal: controller.signal,
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error('No se pudo cargar el correo.');
                }

                return response.json();
            })
            .then((resultado: { message: T }) => setDetalle(resultado.message))
            .catch((falla: Error) => {
                // Un cambio de correo cancela la carga anterior: eso no es un error.
                if (falla.name === 'AbortError' && !vencido) {
                    return;
                }

                setError(
                    vencido
                        ? 'El correo tardó demasiado en cargar.'
                        : 'No se pudo cargar el correo.',
                );
            })
            .finally(() => window.clearTimeout(limite));

        return () => {
            window.clearTimeout(limite);
            controller.abort();
        };
    }, [url, intento]);

    const recargar = () => {
        setDetalle(null);
        setError(null);
        setIntento((actual) => actual + 1);
    };

    return {
        detalle,
        error,
        cargando: url !== null && detalle === null && error === null,
        recargar,
    };
}
