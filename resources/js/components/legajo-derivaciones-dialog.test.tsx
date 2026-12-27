import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { TarjetaDerivacion } from '@/components/legajo-derivaciones-dialog';
import type {
    DerivacionResumen,
    MotivoRechazo,
} from '@/components/legajo-derivaciones-dialog';

const { router } = vi.hoisted(() => ({ router: { patch: vi.fn() } }));

vi.mock('@inertiajs/react', () => ({ router, useForm: vi.fn() }));

const motivos: MotivoRechazo[] = [
    { codigo: 'licencia', etiqueta: 'Licencia o ausencia' },
    { codigo: 'carga_trabajo', etiqueta: 'Carga de trabajo' },
    { codigo: 'otro', etiqueta: 'Otro' },
];

function derivacion(datos: Partial<DerivacionResumen> = {}): DerivacionResumen {
    return {
        id: 7,
        estado: 'pendiente',
        modo: 'adicional',
        motivo: 'Seguimiento',
        detalle: null,
        fecha_limite: null,
        destinatario_id: 2,
        destinatario: 'Persona Ficticia',
        solicitante: 'Coordinación Ficticia',
        motivo_rechazo: null,
        ...datos,
    };
}

describe('TarjetaDerivacion', () => {
    beforeEach(() => {
        router.patch.mockReset();
        Element.prototype.scrollIntoView = vi.fn();
    });

    it('pide elegir un motivo de la lista para rechazar', async () => {
        const usuario = userEvent.setup();
        render(
            <TarjetaDerivacion
                derivacion={derivacion()}
                destacada={false}
                esDestinatario
                motivosRechazo={motivos}
            />,
        );

        await usuario.click(screen.getByRole('button', { name: 'Rechazar' }));
        const confirmar = screen.getByRole('button', {
            name: 'Confirmar rechazo',
        });
        expect(confirmar).toBeDisabled();
        expect(screen.queryByLabelText('Explicación')).not.toBeInTheDocument();

        await usuario.click(screen.getByLabelText('Licencia o ausencia'));
        expect(confirmar).toBeEnabled();
        await usuario.click(confirmar);

        expect(router.patch).toHaveBeenCalledWith(
            expect.stringContaining('/derivaciones/7/rechazar'),
            { motivo_rechazo_codigo: 'licencia', motivo_rechazo: '' },
            expect.any(Object),
        );
    });

    it('con «Otro» exige una explicación', async () => {
        const usuario = userEvent.setup();
        render(
            <TarjetaDerivacion
                derivacion={derivacion()}
                destacada={false}
                esDestinatario
                motivosRechazo={motivos}
            />,
        );

        await usuario.click(screen.getByRole('button', { name: 'Rechazar' }));
        await usuario.click(screen.getByLabelText('Otro'));
        const confirmar = screen.getByRole('button', {
            name: 'Confirmar rechazo',
        });
        expect(confirmar).toBeDisabled();

        await usuario.type(
            screen.getByLabelText('Explicación'),
            'Motivo ficticio',
        );
        await usuario.click(confirmar);

        expect(router.patch).toHaveBeenCalledWith(
            expect.any(String),
            {
                motivo_rechazo_codigo: 'otro',
                motivo_rechazo: 'Motivo ficticio',
            },
            expect.any(Object),
        );
    });

    it('coordinación ve la valoración y puede cambiarla', async () => {
        const usuario = userEvent.setup();
        render(
            <TarjetaDerivacion
                derivacion={derivacion({
                    estado: 'rechazada',
                    motivo_rechazo: 'Otro: Motivo ficticio',
                    rechazo_valoracion: 'pendiente',
                })}
                destacada={false}
                esDestinatario={false}
                puedeValorar
            />,
        );

        expect(screen.getByText('Pendiente de revisión')).toBeInTheDocument();
        await usuario.click(screen.getByRole('button', { name: 'No válido' }));

        expect(router.patch).toHaveBeenCalledWith(
            expect.stringContaining('/derivaciones/7/valoracion'),
            { valoracion: 'invalido' },
            expect.any(Object),
        );
    });

    it('sin permiso no muestra los botones de valoración', () => {
        render(
            <TarjetaDerivacion
                derivacion={derivacion({
                    estado: 'rechazada',
                    motivo_rechazo: 'Carga de trabajo',
                    rechazo_valoracion: 'invalido',
                })}
                destacada={false}
                esDestinatario
            />,
        );

        expect(screen.getByText('Motivo no válido')).toBeInTheDocument();
        expect(
            screen.queryByRole('group', { name: 'Valoración del rechazo' }),
        ).not.toBeInTheDocument();
    });
});
