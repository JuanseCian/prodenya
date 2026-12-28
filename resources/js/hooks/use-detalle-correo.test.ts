import { act, renderHook, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import {
    ESPERA_MAXIMA_DETALLE_MS,
    useDetalleCorreo,
} from './use-detalle-correo';

type Correo = { id: number; subject: string };

const respuesta = (cuerpo: unknown, ok = true): Response =>
    ({ ok, json: () => Promise.resolve(cuerpo) }) as Response;

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

describe('useDetalleCorreo', () => {
    it('carga el correo abierto', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(() =>
                Promise.resolve(
                    respuesta({ message: { id: 1, subject: 'Hola' } }),
                ),
            ),
        );

        const { result } = renderHook(() =>
            useDetalleCorreo<Correo>('/mailbox/1'),
        );

        expect(result.current.cargando).toBe(true);
        await waitFor(() =>
            expect(result.current.detalle?.subject).toBe('Hola'),
        );
        expect(result.current.cargando).toBe(false);
    });

    it('deja de cargar y muestra un error si el servidor falla', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(() => Promise.resolve(respuesta({}, false))),
        );

        const { result } = renderHook(() =>
            useDetalleCorreo<Correo>('/mailbox/1'),
        );

        await waitFor(() =>
            expect(result.current.error).toBe('No se pudo cargar el correo.'),
        );
        expect(result.current.cargando).toBe(false);
    });

    it('corta la espera si el servidor no responde', async () => {
        vi.useFakeTimers();
        vi.stubGlobal(
            'fetch',
            vi.fn(
                (_url: string, opciones: RequestInit) =>
                    new Promise<Response>((_resolver, rechazar) => {
                        opciones.signal?.addEventListener('abort', () =>
                            rechazar(
                                new DOMException('Cancelado', 'AbortError'),
                            ),
                        );
                    }),
            ),
        );

        const { result } = renderHook(() =>
            useDetalleCorreo<Correo>('/mailbox/1'),
        );

        await act(async () => {
            await vi.advanceTimersByTimeAsync(ESPERA_MAXIMA_DETALLE_MS);
        });

        expect(result.current.error).toBe(
            'El correo tardó demasiado en cargar.',
        );
        expect(result.current.cargando).toBe(false);
    });

    it('recargar vuelve a pedir el mismo correo en lugar de quedar cargando', async () => {
        const fetchMock = vi.fn((url: string) =>
            Promise.resolve(
                respuesta({ message: { id: 1, subject: `Pedido a ${url}` } }),
            ),
        );
        vi.stubGlobal('fetch', fetchMock);

        const { result } = renderHook(() =>
            useDetalleCorreo<Correo>('/mailbox/1'),
        );
        await waitFor(() => expect(result.current.detalle).not.toBeNull());

        act(() => result.current.recargar());

        expect(result.current.cargando).toBe(true);
        await waitFor(() => expect(result.current.cargando).toBe(false));
        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(result.current.detalle).not.toBeNull();
    });

    it('no pide nada si no hay correo abierto', () => {
        const fetchMock = vi.fn();
        vi.stubGlobal('fetch', fetchMock);

        const { result } = renderHook(() => useDetalleCorreo<Correo>(null));

        expect(result.current.cargando).toBe(false);
        expect(fetchMock).not.toHaveBeenCalled();
    });
});
