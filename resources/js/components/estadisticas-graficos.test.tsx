import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.hoisted(() => {
    window.matchMedia = ((consulta: string) => ({
        matches: true,
        media: consulta,
        onchange: null,
        addEventListener: () => undefined,
        removeEventListener: () => undefined,
        addListener: () => undefined,
        removeListener: () => undefined,
        dispatchEvent: () => false,
    })) as typeof window.matchMedia;
});

import {
    GraficoBarras,
    TablaDesglose,
} from '@/components/estadisticas-graficos';

const NOMBRE_LARGO = 'Ausencia del adulto responsable por abandono prolongado';

describe('estadísticas en el celular', () => {
    it('shows bar names in full and filters on tap', () => {
        const alElegir = vi.fn();

        render(
            <GraficoBarras
                titulo="Problemáticas"
                items={[
                    { id: 1, nombre: NOMBRE_LARGO, total: 4 },
                    { id: 2, nombre: 'Negligencia', total: 2 },
                ]}
                onSelect={alElegir}
            />,
        );

        expect(
            screen.getByRole('button', {
                name: `Filtrar por ${NOMBRE_LARGO} (4)`,
            }),
        ).toHaveTextContent(NOMBRE_LARGO);

        fireEvent.click(
            screen.getByRole('button', { name: 'Filtrar por Negligencia (2)' }),
        );

        expect(alElegir).toHaveBeenCalledWith(
            expect.objectContaining({ id: 2 }),
        );
    });

    it('lists the breakdown as rows instead of a wide table', () => {
        const fila = {
            abiertos: 3,
            cerrados: 1,
            total: 4,
            intervencionesAbiertos: 5,
            intervencionesCerrados: 0,
            intervenciones: 5,
        };

        render(
            <TablaDesglose
                titulo="Resumen por problemática"
                columnaNombre="Problemática"
                filas={[{ id: 1, nombre: 'Abuso sexual', ...fila }]}
                total={fila}
            />,
        );

        expect(screen.queryByRole('table')).toBeNull();
        expect(screen.getByText('Abuso sexual')).toBeVisible();
        expect(screen.getByText('Total')).toBeVisible();
    });
});
