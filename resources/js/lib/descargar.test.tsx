import { act, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import BarraCarga from '@/components/barra-carga';
import { cargaGlobal, contieneArchivos } from '@/lib/carga-global';
import { descargarConProgreso } from '@/lib/descargar';

function respuestaConArchivo(
    cabeceras: Record<string, string>,
    partes: string[],
) {
    const codificador = new TextEncoder();
    let indice = 0;

    return {
        ok: true,
        redirected: false,
        headers: new Headers(cabeceras),
        body: {
            getReader: () => ({
                read: () =>
                    Promise.resolve(
                        indice < partes.length
                            ? {
                                  done: false,
                                  value: codificador.encode(partes[indice++]),
                              }
                            : { done: true, value: undefined },
                    ),
            }),
        },
        blob: () => Promise.resolve(new Blob(partes)),
    } as unknown as Response;
}

describe('descarga con línea de carga', () => {
    let clics: string[];

    beforeEach(() => {
        vi.useFakeTimers({ shouldAdvanceTime: true });
        clics = [];
        URL.createObjectURL = vi.fn(() => 'blob:descarga');
        URL.revokeObjectURL = vi.fn();
        vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(
            function (this: HTMLAnchorElement) {
                clics.push(this.download);
            },
        );
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('descarga con el nombre del servidor y muestra el avance real', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn().mockResolvedValue(
                respuestaConArchivo(
                    {
                        'Content-Disposition':
                            "attachment; filename*=UTF-8''acta%20REUNA.pdf",
                        'Content-Length': '8',
                        'Content-Type': 'application/pdf',
                    },
                    ['abcd', 'efgh'],
                ),
            ),
        );
        render(<BarraCarga />);
        const avances: (number | null)[] = [];
        const dejar = cargaGlobal.suscribir(() => {
            const estado = cargaGlobal.estado();
            avances.push(estado.fase === 'activa' ? estado.porcentaje : null);
        });

        await act(() => descargarConProgreso('/reuna/documento/1'));
        dejar();

        expect(clics).toEqual(['acta REUNA.pdf']);
        expect(avances).toContain(50);
        expect(avances).toContain(100);
        expect(screen.getByTestId('barra-carga')).toHaveClass('opacity-0');

        await act(() => vi.advanceTimersByTimeAsync(500));

        expect(screen.queryByTestId('barra-carga')).toBeNull();
    });

    it('si el servidor responde con una página en vez del archivo, navega a la URL', async () => {
        const asignar = vi.fn();
        vi.stubGlobal('location', {
            ...window.location,
            assign: asignar,
            origin: window.location.origin,
        });
        vi.stubGlobal(
            'fetch',
            vi.fn().mockResolvedValue({
                ok: true,
                redirected: true,
                headers: new Headers({ 'Content-Type': 'text/html' }),
            } as Response),
        );

        await descargarConProgreso('/reuna/documento/1');

        expect(asignar).toHaveBeenCalledWith('/reuna/documento/1');
        expect(clics).toEqual([]);
        expect(cargaGlobal.estado().fase).not.toBe('activa');
    });

    it('detecta archivos dentro de los datos de una visita', () => {
        const archivo = new File(['x'], 'a.pdf');

        expect(contieneArchivos({ nombre: 'x', recetas: [archivo] })).toBe(
            true,
        );
        expect(contieneArchivos({ nombre: 'x', firma: null })).toBe(false);
    });
});
