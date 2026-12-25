import { render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';

import AuhModule, { PlanillasMedidaAbrigo } from '@/components/auh-module';
import type { AuhResumen } from '@/components/auh-module';
import MedidasAbrigoModule from '@/components/medidas-abrigo-module';

const PER = [
    'PER inicial',
    'PER final (restitución de derechos)',
    'PER final (adoptabilidad)',
];

const auh: AuhResumen = {
    id: null,
    tipos: {
        nota_elevacion: 'Nota de elevación',
        per_inicial: PER[0],
        per_final: PER[1],
        per_adoptabilidad: PER[2],
        certificado_nacimiento: 'Certificado de nacimiento',
        otra: 'Otra documentación',
    },
    planillas: [
        'nota_elevacion',
        'per_inicial',
        'per_final',
        'per_adoptabilidad',
    ],
    planillas_opcionales: ['per_inicial', 'per_final', 'per_adoptabilidad'],
    planillas_medida_abrigo: ['per_inicial', 'per_final', 'per_adoptabilidad'],
    documentacion: ['certificado_nacimiento'],
    tipo_otra: 'otra',
    formulario: {} as AuhResumen['formulario'],
    firmantes: {},
    archivos: [],
};

const seccion = (id: string): HTMLElement =>
    document.getElementById(id) as HTMLElement;

describe('Planillas PER en el legajo', () => {
    beforeEach(() => {
        window.localStorage.setItem('legajo-seccion-abierta:auh', '1');
        window.localStorage.setItem(
            'legajo-seccion-abierta:medidas-abrigo',
            '1',
        );
    });

    it('se muestran en Medidas de abrigo y no en AUH', () => {
        render(
            <>
                <MedidasAbrigoModule legajoId={1} medidas={[]}>
                    <PlanillasMedidaAbrigo
                        legajoId={1}
                        auh={auh}
                        puedeGestionar
                    />
                </MedidasAbrigoModule>
                <AuhModule
                    legajoId={1}
                    auh={auh}
                    puedeGestionar
                    sinPlanillasMedida
                />
            </>,
        );

        const medidas = within(seccion('seccion-medidas-abrigo'));
        const tramite = within(seccion('seccion-auh'));

        PER.forEach((nombre) => {
            expect(medidas.getByText(nombre)).toBeInTheDocument();
            expect(tramite.queryByText(nombre)).not.toBeInTheDocument();
        });
        expect(
            medidas.getAllByRole('button', { name: 'Completar y firmar' }),
        ).toHaveLength(3);
        expect(tramite.getByText('Nota de elevación')).toBeInTheDocument();
        expect(screen.getByText('0 de 2 obligatorios')).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: /Registrar medida/ }),
        ).not.toBeInTheDocument();
    });

    it('siguen en AUH para quien no ve Medidas de abrigo', () => {
        render(<AuhModule legajoId={1} auh={auh} puedeGestionar={false} />);

        PER.forEach((nombre) =>
            expect(screen.getByText(nombre)).toBeInTheDocument(),
        );
    });
});
