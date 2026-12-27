import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';

import { conSigno, SelectorPeriodoPuntaje } from '@/components/puntaje-periodo';
import type { PeriodoPuntaje } from '@/components/puntaje-periodo';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        ...resto
    }: {
        href: string;
        children: ReactNode;
    }) => (
        <a href={href} {...resto}>
            {children}
        </a>
    ),
}));

const urlPara = (periodo: string, fecha?: string) =>
    `/estadisticas/ranking?periodo=${periodo}${fecha ? `&fecha=${fecha}` : ''}`;

function periodo(datos: Partial<PeriodoPuntaje> = {}): PeriodoPuntaje {
    return {
        periodo: 'mes',
        fecha: '2027-02-01',
        etiqueta: 'Febrero 2027',
        anterior: '2027-01-01',
        siguiente: '2027-03-01',
        ...datos,
    };
}

describe('SelectorPeriodoPuntaje', () => {
    it('marca el período elegido y navega al anterior y al siguiente', () => {
        render(
            <SelectorPeriodoPuntaje periodo={periodo()} urlPara={urlPara} />,
        );

        expect(screen.getByRole('link', { name: 'Mes' })).toHaveAttribute(
            'aria-current',
            'true',
        );
        expect(screen.getByRole('link', { name: 'Trimestre' })).toHaveAttribute(
            'href',
            '/estadisticas/ranking?periodo=trimestre&fecha=2027-02-01',
        );
        expect(
            screen.getByRole('link', { name: 'Período anterior' }),
        ).toHaveAttribute(
            'href',
            '/estadisticas/ranking?periodo=mes&fecha=2027-01-01',
        );
        expect(
            screen.getByRole('link', { name: 'Período siguiente' }),
        ).toHaveAttribute(
            'href',
            '/estadisticas/ranking?periodo=mes&fecha=2027-03-01',
        );
        expect(screen.getByText('Febrero 2027')).toBeInTheDocument();
    });

    it('en el período actual no ofrece ir al siguiente', () => {
        render(
            <SelectorPeriodoPuntaje
                periodo={periodo({ siguiente: null })}
                urlPara={urlPara}
            />,
        );

        expect(
            screen.queryByRole('link', { name: 'Período siguiente' }),
        ).not.toBeInTheDocument();
    });

    it('escribe los puntos con signo', () => {
        expect([conSigno(3), conSigno(-2), conSigno(0)]).toEqual([
            '+3',
            '−2',
            '0',
        ]);
    });
});
