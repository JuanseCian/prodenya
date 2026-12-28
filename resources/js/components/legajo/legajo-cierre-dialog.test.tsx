import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

import LegajoCerradoAviso from '@/components/legajo/legajo-cerrado-aviso';
import LegajoCierreDialog, {
    describirPendientes,
} from '@/components/legajo/legajo-cierre-dialog';

const { form } = vi.hoisted(() => ({
    form: {
        data: { motivo_cierre: '' },
        errors: {},
        processing: false,
        setData: vi.fn(),
        patch: vi.fn(),
        reset: vi.fn(),
        clearErrors: vi.fn(),
    },
}));

vi.mock('@inertiajs/react', () => ({ useForm: () => form }));

describe('describirPendientes', () => {
    it('arma la lista de lo que sigue abierto', () => {
        expect(
            describirPendientes({
                derivaciones: 2,
                tareas: 1,
                medida_vigente_hasta: '30/01/2027',
            }),
        ).toEqual([
            '2 derivaciones sin responder',
            '1 tarea abierta',
            'Medida de abrigo vigente hasta 30/01/2027',
        ]);
        expect(
            describirPendientes({
                derivaciones: 0,
                tareas: 0,
                medida_vigente_hasta: null,
            }),
        ).toEqual([]);
    });
});

describe('LegajoCierreDialog', () => {
    it('avisa lo pendiente y ofrece cerrar igual', () => {
        render(
            <LegajoCierreDialog
                open
                onOpenChange={vi.fn()}
                legajoId={5}
                usuarioActualNombre="Usuaria Ficticia"
                pendientes={{
                    derivaciones: 1,
                    tareas: 0,
                    medida_vigente_hasta: null,
                }}
            />,
        );

        expect(screen.getByText('1 derivación sin responder')).toBeVisible();
        expect(screen.getByText(/se cancelan al cerrar/i)).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: /Cerrar igual/ }),
        ).toBeDisabled();
    });

    it('sin pendientes muestra el botón de cierre habitual', () => {
        render(
            <LegajoCierreDialog
                open
                onOpenChange={vi.fn()}
                legajoId={5}
                usuarioActualNombre="Usuaria Ficticia"
                pendientes={{
                    derivaciones: 0,
                    tareas: 0,
                    medida_vigente_hasta: null,
                }}
            />,
        );

        expect(screen.queryByText('Sigue pendiente')).not.toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: /Cerrar legajo/ }),
        ).toBeInTheDocument();
    });
});

describe('LegajoCerradoAviso', () => {
    it('muestra la fecha y permite reabrir a quien puede', async () => {
        const usuario = userEvent.setup();
        const onReabrir = vi.fn();
        render(
            <LegajoCerradoAviso
                fechaCierre="02/01/2027"
                motivo="Cumplió los objetivos."
                puedeReabrir
                onReabrir={onReabrir}
            />,
        );

        expect(screen.getByText('Legajo cerrado el 02/01/2027')).toBeVisible();
        await usuario.click(screen.getByRole('button', { name: 'Reabrir' }));
        expect(onReabrir).toHaveBeenCalledOnce();
    });

    it('no ofrece reabrir a quien no puede', () => {
        render(<LegajoCerradoAviso fechaCierre="02/01/2027" />);

        expect(
            screen.queryByRole('button', { name: 'Reabrir' }),
        ).not.toBeInTheDocument();
    });
});
