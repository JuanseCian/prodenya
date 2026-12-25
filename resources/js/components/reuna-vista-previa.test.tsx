import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

import { ReunaVistaPrevia } from '@/components/reuna-vista-previa';

const documento = {
    titulo: 'Acta PER inicial',
    detalle: 'Medida de abrigo · FIC-001 · 10/12/2026',
    urlVer: '/legajos/1/reuna/documentos/medida_acta/5?ver=1',
    urlDescarga: '/legajos/1/reuna/documentos/medida_acta/5',
};

describe('vista previa de REUNA', () => {
    it('muestra el documento en la página con su descarga', () => {
        render(<ReunaVistaPrevia documento={documento} onCerrar={vi.fn()} />);

        const marco = screen.getByTitle('Vista previa: Acta PER inicial');
        expect(marco).toHaveAttribute('src', documento.urlVer);
        expect(screen.getByText('Cargando vista previa…')).toBeInTheDocument();

        fireEvent.load(marco);
        expect(screen.queryByText('Cargando vista previa…')).toBeNull();

        expect(screen.getByRole('link', { name: 'Descargar' })).toHaveAttribute(
            'href',
            documento.urlDescarga,
        );
        expect(
            screen.getByRole('link', { name: 'Abrir en otra pestaña' }),
        ).toHaveAttribute('target', '_blank');
    });

    it('no muestra nada sin documento y avisa al cerrar', async () => {
        const onCerrar = vi.fn();
        const { rerender } = render(
            <ReunaVistaPrevia documento={null} onCerrar={onCerrar} />,
        );
        expect(screen.queryByRole('dialog')).toBeNull();

        rerender(
            <ReunaVistaPrevia documento={documento} onCerrar={onCerrar} />,
        );
        await userEvent.click(screen.getByRole('button', { name: 'Cerrar' }));

        expect(onCerrar).toHaveBeenCalledOnce();
    });
});
