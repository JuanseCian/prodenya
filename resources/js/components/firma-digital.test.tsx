import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import FirmaDigital from '@/components/firma-digital';

const pagina = vi.hoisted(() => ({ firmaGuardada: true }));

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        props: {
            auth: {
                user: { name: 'Usuario Ficticio' },
                firmaGuardada: pagina.firmaGuardada,
            },
        },
    }),
}));

const contextoFalso = {
    scale: vi.fn(),
    clearRect: vi.fn(),
    drawImage: vi.fn(),
    beginPath: vi.fn(),
    moveTo: vi.fn(),
    lineTo: vi.fn(),
    stroke: vi.fn(),
};

class ImagenFalsa {
    width = 600;
    height = 200;
    onload: (() => void) | null = null;
    onerror: (() => void) | null = null;

    set src(_valor: string) {
        queueMicrotask(() => this.onload?.());
    }
}

describe('firma en pantalla', () => {
    beforeEach(() => {
        pagina.firmaGuardada = true;
        vi.stubGlobal('Image', ImagenFalsa);
        vi.stubGlobal(
            'fetch',
            vi.fn().mockResolvedValue({
                ok: true,
                blob: () => Promise.resolve(new Blob(['png'])),
            }),
        );
        URL.createObjectURL = vi.fn(() => 'blob:firma');
        URL.revokeObjectURL = vi.fn();
        vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(
            contextoFalso as unknown as CanvasRenderingContext2D,
        );
        vi.spyOn(HTMLCanvasElement.prototype, 'toDataURL').mockReturnValue(
            'data:image/png;base64,FIRMA',
        );
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('estampa la firma guardada del usuario en las firmas del Servicio', async () => {
        const onChange = vi.fn();
        render(
            <FirmaDigital
                label="Firmar aquí"
                value=""
                onChange={onChange}
                permitirFirmaGuardada
            />,
        );

        await userEvent.click(
            screen.getByRole('button', { name: 'Usar mi firma' }),
        );

        await waitFor(() =>
            expect(onChange).toHaveBeenCalledWith(
                'data:image/png;base64,FIRMA',
            ),
        );
        expect(fetch).toHaveBeenCalledWith('/mi-firma', expect.anything());
        expect(contextoFalso.drawImage).toHaveBeenCalled();
    });

    it('no ofrece la firma guardada en las firmas de la familia', () => {
        render(<FirmaDigital label="Firma" value="" onChange={vi.fn()} />);

        expect(
            screen.queryByRole('button', { name: 'Usar mi firma' }),
        ).toBeNull();
        expect(screen.queryByText(/Mi perfil/)).toBeNull();
    });

    it('sin firma guardada invita a cargarla en el perfil', () => {
        pagina.firmaGuardada = false;
        render(
            <FirmaDigital
                label="Firma"
                value=""
                onChange={vi.fn()}
                permitirFirmaGuardada
            />,
        );

        expect(
            screen.queryByRole('button', { name: 'Usar mi firma' }),
        ).toBeNull();
        expect(screen.getByRole('link', { name: 'Mi perfil' })).toHaveAttribute(
            'target',
            '_blank',
        );
    });

    it('avisa si no se pudo traer la firma', async () => {
        vi.mocked(fetch).mockResolvedValueOnce({ ok: false } as Response);
        const onChange = vi.fn();
        render(
            <FirmaDigital
                label="Firma"
                value=""
                onChange={onChange}
                permitirFirmaGuardada
            />,
        );

        await userEvent.click(
            screen.getByRole('button', { name: 'Usar mi firma' }),
        );

        expect(
            await screen.findByText('No se pudo cargar tu firma guardada.'),
        ).toBeInTheDocument();
        expect(onChange).not.toHaveBeenCalled();
    });
});
