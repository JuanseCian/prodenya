import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

import CampoArchivo, { coincideConAccept } from '@/components/campo-archivo';

const pdf = () =>
    new File(['contenido'], 'constancia.pdf', { type: 'application/pdf' });

describe('campo de archivo', () => {
    it('elige un archivo con el selector y lo muestra listo para guardar', async () => {
        const onCambiar = vi.fn();
        const { rerender } = render(
            <CampoArchivo
                label="Constancia"
                accept="application/pdf"
                formatos="PDF · hasta 10 MB"
                archivos={[]}
                onCambiar={onCambiar}
            />,
        );

        await userEvent.upload(
            screen.getByLabelText(/Elegí un archivo/),
            pdf(),
        );

        expect(onCambiar).toHaveBeenCalledWith([expect.any(File)]);

        rerender(
            <CampoArchivo
                label="Constancia"
                accept="application/pdf"
                formatos="PDF · hasta 10 MB"
                archivos={[pdf()]}
                onCambiar={onCambiar}
            />,
        );

        expect(screen.getByText('constancia.pdf')).toBeInTheDocument();
        expect(screen.getByText('Listo para guardar')).toBeInTheDocument();
        expect(screen.queryByText(/Elegí un archivo/)).toBeNull();
    });

    it('acepta archivos arrastrados y rechaza los de otro formato', () => {
        const onCambiar = vi.fn();
        render(
            <CampoArchivo
                label="Constancia"
                accept="application/pdf"
                formatos="PDF · hasta 10 MB"
                archivos={[]}
                onCambiar={onCambiar}
            />,
        );
        const zona = screen.getByText(/Elegí un archivo/).closest('label')!;
        const texto = new File(['x'], 'nota.txt', { type: 'text/plain' });

        fireEvent.drop(zona, { dataTransfer: { files: [texto] } });

        expect(onCambiar).not.toHaveBeenCalled();
        expect(screen.getByRole('alert')).toHaveTextContent(
            'Ese formato no se acepta.',
        );

        fireEvent.drop(zona, { dataTransfer: { files: [pdf()] } });

        expect(onCambiar).toHaveBeenCalledWith([expect.any(File)]);
    });

    it('muestra el progreso de subida con una línea fina', () => {
        render(
            <CampoArchivo
                label="Constancia"
                accept="application/pdf"
                formatos="PDF"
                archivos={[pdf()]}
                onCambiar={vi.fn()}
                subiendo
                progreso={42.4}
            />,
        );

        expect(screen.getByText('Subiendo 42%')).toBeInTheDocument();
        expect(
            screen.getByRole('progressbar', {
                name: 'Subiendo constancia.pdf',
            }),
        ).toHaveAttribute('aria-valuenow', '42');
        expect(
            screen.getByRole('button', { name: 'Quitar constancia.pdf' }),
        ).toBeDisabled();
    });

    it('quita un archivo de la lista', async () => {
        const onCambiar = vi.fn();
        const otro = new File(['y'], 'receta.pdf', { type: 'application/pdf' });
        render(
            <CampoArchivo
                label="Recetas"
                accept="application/pdf"
                formatos="PDF"
                multiple
                archivos={[pdf(), otro]}
                onCambiar={onCambiar}
            />,
        );

        await userEvent.click(
            screen.getByRole('button', { name: 'Quitar constancia.pdf' }),
        );

        expect(onCambiar).toHaveBeenCalledWith([otro]);
    });

    it('compara extensiones, tipos y comodines del accept', () => {
        const foto = new File(['x'], 'FIRMA.JPG', { type: 'image/jpeg' });

        expect(coincideConAccept(foto, '.png,.jpg')).toBe(true);
        expect(coincideConAccept(foto, 'image/*')).toBe(true);
        expect(coincideConAccept(foto, 'application/pdf')).toBe(false);
    });
});
