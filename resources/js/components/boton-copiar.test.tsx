import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import BotonCopiar from '@/components/boton-copiar';

describe('BotonCopiar', () => {
    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
    });

    it('copia el texto al portapapeles y avisa que se copió', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        Object.defineProperty(navigator, 'clipboard', {
            value: { writeText },
            configurable: true,
        });
        vi.useFakeTimers();

        render(
            <BotonCopiar
                texto="Inventada"
                etiqueta="Copiar Apellido"
                conTexto
            />,
        );

        await act(async () => {
            fireEvent.click(
                screen.getByRole('button', { name: 'Copiar Apellido' }),
            );
        });

        expect(writeText).toHaveBeenCalledWith('Inventada');
        expect(screen.getAllByText('Copiado').length).toBeGreaterThan(0);

        act(() => {
            vi.advanceTimersByTime(2000);
        });

        expect(screen.getByText('Copiar')).toBeInTheDocument();
    });
});
