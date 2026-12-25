import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ComponentProps } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { EstadisticasDetalle } from '@/components/estadisticas-detalle';

const { router } = vi.hoisted(() => ({ router: { get: vi.fn() } }));

vi.mock('@inertiajs/react', () => ({ router }));

vi.mock('@/components/estadisticas-graficos', () => ({
    BI_COLORES: { azul: '#2563eb', verde: '#10b981' },
    GraficoBarras: ({ titulo }: { titulo: string }) => <div>{titulo}</div>,
    GraficoBarrasApiladas: ({ titulo }: { titulo: string }) => (
        <div>{titulo}</div>
    ),
    GraficoTendencia: ({ titulo }: { titulo: string }) => <div>{titulo}</div>,
}));

type Datos = ComponentProps<typeof EstadisticasDetalle>['datos'];

const TEMAS = [
    { value: 'medidas_abrigo', label: 'Medidas de abrigo' },
    { value: 'abuso_sexual', label: 'Abuso sexual infantil' },
];

function datos(cambios: Partial<Datos> = {}): Datos {
    return {
        temasDetalle: TEMAS,
        detalle: null,
        intervalos: [],
        catalogos: {
            tiposIntervencion: [{ id: 7, nombre: 'Entrevista' }],
        },
        ...cambios,
    } as unknown as Datos;
}

const detalleAbuso = {
    tema: 'abuso_sexual',
    titulo: 'Abuso sexual infantil',
    tipo: null,
    disponible: true as const,
    kpis: { total: 2, abiertos: 1, cerrados: 1, aperturas: 2 },
    evolucion: { aperturas: [2], cierres: [0] },
    desglose: [],
    edades: [],
    generos: [],
    barrios: [],
    profesionales: null,
};

describe('ver en detalle', () => {
    beforeEach(() => {
        router.get.mockClear();
        window.history.replaceState(
            null,
            '',
            '/estadisticas/legajos?preset=anio_actual&estado=Abierto',
        );
    });

    it('elige un tema sin perder el período ni los filtros', async () => {
        render(<EstadisticasDetalle pagina="legajos" datos={datos()} />);

        await userEvent.click(
            screen.getByRole('button', { name: 'Abuso sexual infantil' }),
        );

        expect(router.get).toHaveBeenCalledWith(
            '/estadisticas/legajos',
            {
                preset: 'anio_actual',
                estado: 'Abierto',
                detalle: 'abuso_sexual',
            },
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('marca el tema activo y lo quita al volver a tocarlo o al cerrar', async () => {
        window.history.replaceState(
            null,
            '',
            '/estadisticas/legajos?preset=anio_actual&detalle=abuso_sexual',
        );
        render(
            <EstadisticasDetalle
                pagina="legajos"
                datos={datos({ detalle: detalleAbuso })}
            />,
        );

        const tema = screen.getByRole('button', {
            name: 'Abuso sexual infantil',
        });
        expect(tema).toHaveAttribute('aria-pressed', 'true');
        expect(
            screen.getByRole('heading', { name: 'Abuso sexual infantil' }),
        ).toBeInTheDocument();
        expect(screen.queryByText(/profesional a cargo/)).toBeNull();

        await userEvent.click(tema);
        expect(router.get).toHaveBeenLastCalledWith(
            '/estadisticas/legajos',
            { preset: 'anio_actual' },
            expect.anything(),
        );
    });

    it('ofrece el tipo de intervención solo cuando se elige ese tema', () => {
        const { rerender } = render(
            <EstadisticasDetalle pagina="intervenciones" datos={datos()} />,
        );
        expect(screen.queryByLabelText('Tipo')).toBeNull();

        rerender(
            <EstadisticasDetalle
                pagina="intervenciones"
                datos={datos({
                    temasDetalle: [
                        ...TEMAS,
                        {
                            value: 'tipo_intervencion',
                            label: 'Tipo de intervención',
                        },
                    ],
                    detalle: {
                        tema: 'tipo_intervencion',
                        titulo: 'Tipo de intervención',
                        tipo: null,
                        disponible: false,
                        mensaje: 'Elegí un tipo de intervención.',
                    },
                })}
            />,
        );

        expect(screen.getByLabelText('Tipo')).toBeInTheDocument();
        expect(
            screen.getByText('Elegí un tipo de intervención.'),
        ).toBeInTheDocument();
    });

    it('no se muestra en páginas sin temas', () => {
        const { container } = render(
            <EstadisticasDetalle
                pagina="legajos"
                datos={datos({ temasDetalle: [] })}
            />,
        );

        expect(container).toBeEmptyDOMElement();
    });
});
