import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import type { IntervencionDesplegableData } from '@/components/intervencion-desplegable';
import LegajoIntervenciones from '@/components/legajo/legajo-intervenciones';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
}));

vi.mock('@/components/intervencion-desplegable', () => ({
    default: ({
        intervencion,
    }: {
        intervencion: IntervencionDesplegableData;
    }) => <li>{intervencion.detalle}</li>,
}));

function intervencion(
    id: number,
    tipo = 'Entrevista',
): IntervencionDesplegableData {
    return {
        id,
        fecha: '01/01/2027',
        hora: null,
        tipo,
        detalle: `Intervención ${id}`,
        profesional: null,
        creado_por: null,
        firma_nombre: null,
        firma_aclaracion: null,
        tiene_firma_responsable: false,
        firma_entrevistado_nombre: null,
        firma_entrevistado_aclaracion: null,
        tiene_firma_entrevistado: false,
        acta: null,
    };
}

function respuesta(items: IntervencionDesplegableData[], hayMas: boolean) {
    return Promise.resolve(
        new Response(JSON.stringify({ items, hay_mas: hayMas }), {
            status: 200,
            headers: { 'Content-Type': 'application/json' },
        }),
    );
}

describe('LegajoIntervenciones', () => {
    afterEach(() => vi.unstubAllGlobals());

    it('pide la página siguiente con "Ver más" y la agrega', async () => {
        const fetchMock = vi.fn((url: string) => {
            void url;

            return respuesta([intervencion(3)], false);
        });
        vi.stubGlobal('fetch', fetchMock);
        const usuario = userEvent.setup();

        render(
            <LegajoIntervenciones
                legajoId={9}
                intervenciones={[intervencion(1), intervencion(2)]}
                total={3}
                tipos={['Entrevista']}
                puedeGestionar={false}
                reuna={false}
                onVerActa={vi.fn()}
            />,
        );

        await usuario.click(screen.getByRole('button', { name: 'Ver más' }));

        expect(await screen.findByText('Intervención 3')).toBeInTheDocument();
        expect(String(fetchMock.mock.calls[0][0])).toContain('desde=2');
        expect(
            screen.queryByRole('button', { name: 'Ver más' }),
        ).not.toBeInTheDocument();
    });

    it('filtra por tipo consultando al servidor', async () => {
        const fetchMock = vi.fn((url: string) => {
            void url;

            return respuesta([intervencion(8, 'Visita')], false);
        });
        vi.stubGlobal('fetch', fetchMock);
        const usuario = userEvent.setup();

        render(
            <LegajoIntervenciones
                legajoId={9}
                intervenciones={[intervencion(1)]}
                total={2}
                tipos={['Entrevista', 'Visita']}
                puedeGestionar={false}
                reuna={false}
                onVerActa={vi.fn()}
            />,
        );

        await usuario.selectOptions(
            screen.getByLabelText('Filtrar por tipo'),
            'Visita',
        );

        expect(await screen.findByText('Intervención 8')).toBeInTheDocument();
        expect(screen.queryByText('Intervención 1')).not.toBeInTheDocument();
        expect(String(fetchMock.mock.calls[0][0])).toContain('tipo=Visita');
    });
});
