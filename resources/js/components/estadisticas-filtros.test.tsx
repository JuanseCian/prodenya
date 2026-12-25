import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { BarraFiltros, CAMPOS_CASOS } from '@/components/estadisticas-filtros';
import type { DatosFiltros } from '@/components/estadisticas-filtros';

const { router } = vi.hoisted(() => ({ router: { get: vi.fn() } }));

vi.mock('@inertiajs/react', () => ({ router }));

function datos(filtros: Partial<DatosFiltros['filtros']> = {}): DatosFiltros {
    return {
        filtros: {
            preset: 'anio_actual',
            comparar: 'ninguno',
            desde: null,
            hasta: null,
            periodo: 'mes',
            anio: 2026,
            mes: 12,
            estado: null,
            problematica: null,
            sub_problematica: null,
            profesional: null,
            responsable: null,
            edad: null,
            genero: null,
            tipo_intervencion: null,
            barrio: null,
            poblacion: null,
            tarea_estado: null,
            agenda_estado: null,
            ...filtros,
        },
        rango: {
            desde: '2026-01-01',
            hasta: '2026-12-24',
            descripcion: '01/01/2026 al 24/12/2026',
        },
        problematicas: [],
        catalogos: {
            profesionales: [],
            responsables: [],
            tiposIntervencion: [],
            barrios: [{ id: 3, nombre: 'Barrio Ficticio' }],
            subProblematicas: [],
            generos: [{ value: 'F', label: 'Femenino' }],
            edades: [],
        },
    } as unknown as DatosFiltros;
}

describe('barra de filtros', () => {
    beforeEach(() => {
        router.get.mockClear();
        window.history.replaceState(
            null,
            '',
            '/estadisticas?preset=anio_actual&estado=Abierto',
        );
    });

    it('muestra el valor elegido y lo quita sin perder el resto de la consulta', async () => {
        render(
            <BarraFiltros
                datos={datos({ estado: 'Abierto' })}
                campos={CAMPOS_CASOS}
            />,
        );

        expect(
            screen.getByText('Abierto', { selector: 'strong' }),
        ).toBeInTheDocument();

        await userEvent.click(
            screen.getByRole('button', {
                name: 'Quitar filtro Estado de legajo',
            }),
        );

        expect(router.get).toHaveBeenCalledWith(
            '/estadisticas',
            { preset: 'anio_actual' },
            expect.objectContaining({ preserveState: true }),
        );
    });

    it('esconde los filtros hasta que se piden y permite buscar el barrio escribiendo', async () => {
        render(<BarraFiltros datos={datos()} campos={CAMPOS_CASOS} />);

        expect(
            screen.queryByRole('combobox', { name: 'Barrio' }),
        ).not.toBeInTheDocument();

        await userEvent.click(screen.getByRole('button', { name: /Filtros/ }));
        await userEvent.type(
            screen.getByRole('combobox', { name: 'Barrio' }),
            'ficti',
        );
        await userEvent.click(
            screen.getByRole('option', { name: 'Barrio Ficticio' }),
        );

        expect(router.get).toHaveBeenCalledWith(
            '/estadisticas',
            expect.objectContaining({ barrio: '3' }),
            expect.objectContaining({ preserveState: true }),
        );
    });
});
