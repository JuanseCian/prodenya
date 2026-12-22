import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import GeneroMarcas from '@/components/genero-marcas';
import type { MarcasGenero } from '@/components/genero-marcas';

const persona = (cambios: Partial<MarcasGenero['personas'][number]> = {}) => ({
    rol: 'Madre',
    nombre: 'Pérez, Ana',
    url: 'https://genero.test/personas/1/edit',
    victima: { casos: 0, abiertos: 0 },
    agresor_genero: false,
    masculinidades: { casos: 0, abiertos: 0 },
    ive_menor: false,
    ...cambios,
});

const renderizar = (marcas: MarcasGenero) =>
    render(<GeneroMarcas marcas={marcas} tituloClassName="" fontHeading="" />);

describe('GeneroMarcas', () => {
    it('muestra las marcas de cada persona con sus casos abiertos', () => {
        renderizar({
            estado: 'encontrado',
            personas: [
                persona({
                    victima: { casos: 2, abiertos: 1 },
                    masculinidades: { casos: 3, abiertos: 2 },
                }),
            ],
        });

        expect(screen.getByText('Pérez, Ana')).toBeInTheDocument();
        expect(
            screen.getByText('Víctima en caso de género · abierto'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('En Masculinidades · 2 abiertos'),
        ).toBeInTheDocument();
        expect(screen.queryByText(/Caso IVE/)).not.toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: /Ver en Género/ }),
        ).toHaveAttribute('rel', 'noopener noreferrer');
    });

    it('avisa cuando Género no responde, sin decir que no hay registros', () => {
        renderizar({ estado: 'error', personas: [] });

        expect(screen.getByRole('alert')).toHaveTextContent(
            'No se pudo consultar la Dirección de Género',
        );
        expect(
            screen.queryByText('Sin registros en la Dirección de Género.'),
        ).not.toBeInTheDocument();
    });

    it('indica cuando no hay registros', () => {
        renderizar({ estado: 'sin_registro', personas: [] });

        expect(
            screen.getByText('Sin registros en la Dirección de Género.'),
        ).toBeInTheDocument();
    });

    it('dentro de otra tarjeta muestra el bloque sin tarjeta propia', () => {
        const { container } = render(
            <GeneroMarcas
                marcas={{
                    estado: 'encontrado',
                    personas: [persona({ victima: { casos: 1, abiertos: 1 } })],
                }}
                tituloClassName=""
                fontHeading=""
                embebida
            />,
        );

        expect(
            screen.getByRole('heading', { name: 'Dirección de Género' }),
        ).toBeInTheDocument();
        expect(
            screen.getByText('Víctima en caso de género · abierto'),
        ).toBeInTheDocument();
        expect(container.querySelector('[data-slot="card"]')).toBeNull();
    });
});
