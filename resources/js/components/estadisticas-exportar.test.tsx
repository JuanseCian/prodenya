import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import EstadisticasExportar, {
    urlExportacion,
} from '@/components/estadisticas-exportar';

vi.mock('@/routes/estadisticas', () => ({
    default: { exportar: { url: () => '/estadisticas/exportar' } },
}));

const secciones = [
    {
        id: 'resumen',
        titulo: 'Resumen',
        tablas: [
            { id: 'resumen.periodo', titulo: 'Período y filtros' },
            { id: 'resumen.indicadores', titulo: 'Indicadores' },
        ],
    },
    {
        id: 'barrios',
        titulo: 'Barrios',
        tablas: [{ id: 'barrios.legajos', titulo: 'Legajos por barrio' }],
    },
];

const parametros = (url: string): URLSearchParams =>
    new URLSearchParams(url.slice(url.indexOf('?')));

const renderizar = (pdfDisponible = true) =>
    render(
        <EstadisticasExportar
            abierto
            onCambiar={() => undefined}
            secciones={secciones}
            pdfDisponible={pdfDisponible}
            queryString="?preset=anio_actual&barrio=3&formato=csv"
        />,
    );

const enlaceDescarga = (): HTMLAnchorElement =>
    screen.getByRole('link', { name: /descargar/i }) as HTMLAnchorElement;

describe('urlExportacion', () => {
    it('keeps the applied filters and replaces previous export options', () => {
        const url = urlExportacion('?preset=hoy&tabla=x&formato=csv', {
            alcance: 'secciones',
            formato: 'docx',
            secciones: ['resumen', 'barrios'],
            tabla: 'barrios.legajos',
        });
        const query = parametros(url);

        expect(url.startsWith('/estadisticas/exportar?')).toBe(true);
        expect(query.get('preset')).toBe('hoy');
        expect(query.get('formato')).toBe('docx');
        expect(query.getAll('secciones[]')).toEqual(['resumen', 'barrios']);
        expect(query.has('tabla')).toBe(false);
    });
});

describe('EstadisticasExportar', () => {
    it('downloads everything in Excel by default, with the filters', () => {
        renderizar(false);

        expect(screen.queryByText(/se descarga en Word/i)).toBeNull();

        const query = parametros(enlaceDescarga().getAttribute('href') ?? '');

        expect(query.get('formato')).toBe('xlsx');
        expect(query.get('barrio')).toBe('3');
        expect(query.has('alcance')).toBe(false);
    });

    it('requires at least one section before downloading', () => {
        renderizar();

        fireEvent.click(screen.getByRole('radio', { name: 'Secciones' }));

        expect(
            screen.getByRole('button', { name: /descargar/i }),
        ).toBeDisabled();
        expect(screen.queryByRole('link', { name: /descargar/i })).toBeNull();

        fireEvent.click(screen.getByRole('checkbox', { name: 'Barrios' }));

        const query = parametros(enlaceDescarga().getAttribute('href') ?? '');

        expect(query.get('alcance')).toBe('secciones');
        expect(query.getAll('secciones[]')).toEqual(['barrios']);
    });

    it('exports a single table and warns when PDF falls back to Word', () => {
        renderizar(false);

        fireEvent.click(screen.getByRole('radio', { name: 'Otro' }));
        fireEvent.change(screen.getByLabelText('Tabla'), {
            target: { value: 'barrios.legajos' },
        });
        fireEvent.click(screen.getByRole('radio', { name: 'PDF' }));

        const query = parametros(enlaceDescarga().getAttribute('href') ?? '');

        expect(query.get('alcance')).toBe('puntual');
        expect(query.get('tabla')).toBe('barrios.legajos');
        expect(query.get('formato')).toBe('pdf');
        expect(screen.getByText(/se descarga en Word/i)).toBeInTheDocument();
    });
});
