import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { EstadoCarga } from '@/components/reuna-carga';

describe('estado de carga en REUNA', () => {
    it('distingue lo pendiente de lo anterior a la fecha de corte', () => {
        const { rerender } = render(<EstadoCarga carga={null} pendiente />);
        expect(screen.getByText('Pendiente')).toBeInTheDocument();

        rerender(<EstadoCarga carga={null} />);
        expect(screen.getByText('Sin cargar')).toBeInTheDocument();
    });

    it('lo cargado se muestra como cargado aunque haya sido pendiente', () => {
        render(
            <EstadoCarga
                carga={{ cargado_en: '2026-12-20', cargado_por: 'Ana Prueba' }}
                pendiente
            />,
        );

        expect(screen.queryByText('Pendiente')).toBeNull();
        expect(screen.getByText(/Cargado 20\/12\/2026/)).toBeInTheDocument();
    });
});
