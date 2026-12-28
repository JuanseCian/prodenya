import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import EstadisticasMapa, {
    radioBurbuja,
    valorBarrio,
} from '@/components/estadisticas-mapa';
import type { BarrioMapa } from '@/components/estadisticas-types';

// vi.mock se eleva antes de los imports: el componente recibe Leaflet simulado.
const { clicks } = vi.hoisted(() => ({
    clicks: [] as Array<() => void>,
}));

vi.mock('leaflet', () => {
    const capa = {
        addTo: () => capa,
        remove: () => undefined,
        bindTooltip: () => capa,
        on: (_evento: string, accion: () => void) => {
            clicks.push(accion);

            return capa;
        },
    };
    const mapa = {
        remove: () => undefined,
        stop: () => undefined,
        fitBounds: () => undefined,
    };
    const L = {
        map: () => mapa,
        tileLayer: () => capa,
        layerGroup: () => capa,
        circleMarker: () => capa,
    };

    return { default: L };
});
vi.mock('leaflet/dist/leaflet.css', () => ({}));

const barrio = (datos: Partial<BarrioMapa>): BarrioMapa => ({
    id: 1,
    nombre: 'Barrio',
    zonaId: null,
    zona: null,
    latitud: -33.33,
    longitud: -60.22,
    legajos: 0,
    intervenciones: 0,
    problematicas: [],
    ...datos,
});

const BARRIOS: BarrioMapa[] = [
    barrio({
        id: 1,
        nombre: 'Barrio Ficticio Norte',
        zonaId: 1,
        zona: 'Norte',
        legajos: 5,
        intervenciones: 1,
        problematicas: [
            { id: 7, nombre: 'Violencia', legajos: 2, intervenciones: 0 },
        ],
    }),
    barrio({
        id: 2,
        nombre: 'Barrio Ficticio Sur',
        zonaId: 2,
        zona: 'Sur',
        legajos: 1,
        intervenciones: 9,
    }),
];

const filasDeLaTabla = (): string[] =>
    within(screen.getByRole('table'))
        .getAllByRole('rowheader')
        .map((celda) => celda.textContent ?? '');

describe('mapa de barrios', () => {
    it('measures a barrio by the chosen metric and problematica', () => {
        expect(valorBarrio(BARRIOS[0], 'legajos', null)).toBe(5);
        expect(valorBarrio(BARRIOS[0], 'intervenciones', null)).toBe(1);
        expect(valorBarrio(BARRIOS[0], 'legajos', 7)).toBe(2);
        expect(valorBarrio(BARRIOS[1], 'legajos', 7)).toBe(0);
    });

    it('scales the bubble area, not its radius, with the amount', () => {
        expect(radioBurbuja(0, 10)).toBe(0);
        expect(radioBurbuja(10, 10)).toBe(22);
        expect(radioBurbuja(1, 4)).toBe(14);
    });

    it('reorders by interventions and filters by zone and problematica', () => {
        render(
            <EstadisticasMapa
                data={{
                    disponible: true,
                    mensaje: 'Por barrio.',
                    barrios: BARRIOS,
                }}
            />,
        );

        expect(filasDeLaTabla()).toEqual([
            'Barrio Ficticio Norte',
            'Barrio Ficticio Sur',
        ]);

        fireEvent.click(screen.getByRole('radio', { name: 'Intervenciones' }));
        expect(filasDeLaTabla()).toEqual([
            'Barrio Ficticio Sur',
            'Barrio Ficticio Norte',
        ]);

        fireEvent.change(screen.getByLabelText('Zona'), {
            target: { value: '1' },
        });
        expect(filasDeLaTabla()).toEqual(['Barrio Ficticio Norte']);

        fireEvent.change(screen.getByLabelText('Zona'), {
            target: { value: '' },
        });
        fireEvent.click(screen.getByRole('radio', { name: 'Legajos' }));
        fireEvent.change(screen.getByLabelText('Problemática'), {
            target: { value: '7' },
        });
        expect(filasDeLaTabla()).toEqual(['Barrio Ficticio Norte']);
    });

    it('filters statistics by the tapped barrio', () => {
        clicks.length = 0;
        const alElegir = vi.fn();

        render(
            <EstadisticasMapa
                data={{
                    disponible: true,
                    mensaje: 'Por barrio.',
                    barrios: BARRIOS,
                }}
                onSelect={alElegir}
            />,
        );

        clicks[0]();
        expect(alElegir).toHaveBeenCalledWith(1);
    });

    it('explains why the map is unavailable', () => {
        render(
            <EstadisticasMapa
                data={{
                    disponible: false,
                    mensaje: 'Faltan coordenadas.',
                    barrios: [],
                }}
            />,
        );

        expect(screen.getByText('Faltan coordenadas.')).toBeInTheDocument();
        expect(screen.queryByRole('radiogroup')).not.toBeInTheDocument();
    });
});
