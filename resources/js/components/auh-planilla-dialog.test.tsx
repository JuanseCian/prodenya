import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import AuhPlanillaDialog from '@/components/auh-planilla-dialog';
import type { DatosPlanilla } from '@/components/auh-planilla-dialog';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        props: { auth: { user: { name: 'Usuario Ficticio' } } },
    }),
    router: { post: vi.fn(), reload: vi.fn() },
}));

const datos: DatosPlanilla = {
    fecha: '2026-12-23',
    ciudad: '',
    provincia: '',
    nino_nombre: 'Niña Ficticia',
    nino_dni: '11111111',
    responsable: {
        nombre: '',
        dni: '',
        cuil: '',
        fecha_nacimiento: '',
        nacionalidad: '',
        domicilio: '',
        barrio: '',
        localidad: '',
        provincia: '',
        telefono: '',
    },
    no_conviviente_nombre: '',
    no_conviviente_dni: '',
    no_conviviente_desde: '',
    referencia_detalle: '',
    grupo_familiar: [],
    motivos: '',
    per_origen: '',
    per_origen_denunciante: '',
    per_origen_hecho: '',
    per_conclusiones: '',
    per_potencialidades: '',
    per_conclusion_diagnostica: '',
    per_resultados: '',
    per_instituciones: [''],
    per_sujetos: [''],
    per_lugar_institucion: '',
    per_lugar_calle: '',
    per_lugar_cp: '',
    per_lugar_ciudad: '',
    per_lugar_telefonos: [''],
    per_lugar_sujetos: [''],
    per_documentacion: [''],
    per_final_presentacion: '',
    per_final_ninos: '',
    per_final_causales: '',
    per_final_conclusion: '',
    per_final_cese_nino: '',
    per_final_guarda: '',
    per_adop_evaluacion: '',
    per_adop_estrategias: '',
    per_adop_trabajo: '',
    per_adop_causales: '',
    per_adop_irreversibilidad: '',
    per_adop_peticion: '',
};

describe('Planilla PER en pantalla', () => {
    it('se dibuja sobre la página aunque esté dentro de una pestaña animada', () => {
        const { container, unmount } = render(
            <div style={{ transform: 'translate3d(0, 0, 0)' }}>
                <AuhPlanillaDialog
                    legajoId={1}
                    tipo="per_inicial"
                    titulo="PER inicial"
                    formulario={{ datos, personas: [] }}
                    firmantes={{}}
                    onClose={() => {}}
                />
            </div>,
        );

        const dialogo = screen.getByRole('dialog', { name: 'PER inicial' });

        expect(container.contains(dialogo)).toBe(false);
        expect(dialogo.parentElement).toBe(document.body);
        expect(document.body.style.overflow).toBe('hidden');

        unmount();

        expect(document.body.style.overflow).toBe('');
    });
});
