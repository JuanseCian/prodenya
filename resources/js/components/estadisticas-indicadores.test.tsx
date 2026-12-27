import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';

import {
    FilaIndicadores,
    Indicador,
} from '@/components/estadisticas-indicadores';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        className,
    }: {
        href: string;
        children: ReactNode;
        className?: string;
    }) => (
        <a href={href} className={className}>
            {children}
        </a>
    ),
}));

describe('FilaIndicadores', () => {
    it('muestra los indicadores en un solo bloque con su variación', () => {
        render(
            <FilaIndicadores etiqueta="Indicadores principales" columnas={3}>
                <Indicador
                    label="Aperturas"
                    value={1250}
                    delta={12}
                    detail="En el período"
                />
                <Indicador label="Cierres" value={4} delta={-50} />
                <Indicador
                    label="En seguimiento"
                    value={9}
                    href="/estadisticas/legajos"
                />
            </FilaIndicadores>,
        );

        const bloque = screen.getByRole('region', {
            name: 'Indicadores principales',
        });
        expect(bloque.className).toContain('lg:grid-cols-3');
        expect(screen.getByText('1.250')).toBeInTheDocument();
        expect(screen.getByText(/\+12%/)).toHaveClass('text-[#2F6B4F]');
        expect(screen.getByText(/-50%/)).toHaveClass('text-[#B42318]');
        expect(
            screen.getByText('En el período', { exact: false }),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: /En seguimiento/ }),
        ).toHaveAttribute('href', '/estadisticas/legajos');
    });

    it('sin variación ni aclaración solo muestra la etiqueta y el número', () => {
        const { container } = render(<Indicador label="Restados" value="−3" />);

        expect(screen.getByText('−3')).toBeInTheDocument();
        expect(container.querySelectorAll('p')).toHaveLength(2);
    });
});
