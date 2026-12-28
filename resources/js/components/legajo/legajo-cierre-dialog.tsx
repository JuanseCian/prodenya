import { useForm } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import type { FormEvent } from 'react';

import { FONT_HEADING } from '@/components/detalle';
import InputError from '@/components/input-error';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import legajosRoutes from '@/routes/legajos';
import type { PendientesAlCerrar } from '@/types/legajo';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    legajoId: number;
    usuarioActualNombre: string;
    pendientes?: PendientesAlCerrar | null;
};

const claseSecundaria =
    'inline-flex h-10 items-center justify-center sm:h-9 gap-1.5 rounded-lg border border-[#DCE3DF] bg-white px-3.5 text-[13px] font-medium text-[#2C4A5E] transition hover:border-[#B9CFC0] hover:bg-[#F4F8F5] focus-visible:ring-2 focus-visible:ring-[#9BD2B3] focus-visible:ring-offset-2 focus-visible:ring-offset-white';

function plural(cantidad: number, singular: string, varios: string): string {
    return `${cantidad} ${cantidad === 1 ? singular : varios}`;
}

/** Lista legible de lo que sigue abierto en el legajo. */
export function describirPendientes(pendientes: PendientesAlCerrar): string[] {
    const items: string[] = [];

    if (pendientes.derivaciones > 0) {
        items.push(
            plural(
                pendientes.derivaciones,
                'derivación sin responder',
                'derivaciones sin responder',
            ),
        );
    }

    if (pendientes.tareas > 0) {
        items.push(
            plural(pendientes.tareas, 'tarea abierta', 'tareas abiertas'),
        );
    }

    if (pendientes.medida_vigente_hasta) {
        items.push(
            `Medida de abrigo vigente hasta ${pendientes.medida_vigente_hasta}`,
        );
    }

    return items;
}

export default function LegajoCierreDialog({
    open,
    onOpenChange,
    legajoId,
    usuarioActualNombre,
    pendientes = null,
}: Props) {
    const form = useForm({ motivo_cierre: '' });
    const items = pendientes ? describirPendientes(pendientes) : [];
    const tienePendientes = items.length > 0;

    const cambiarApertura = (abierto: boolean) => {
        if (abierto) {
            form.clearErrors();
            form.reset();
        }

        onOpenChange(abierto);
    };

    const cerrar = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.patch(legajosRoutes.cerrar.url(legajoId), {
            preserveScroll: true,
            onSuccess: () => {
                onOpenChange(false);
                form.reset();
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={cambiarApertura}>
            <DialogContent className="max-h-[92dvh] overflow-y-auto border-[#E3E9E5] bg-white p-0 sm:max-w-lg">
                <DialogHeader className="border-b border-[#EEF1EF] px-5 py-4 sm:px-6">
                    <DialogTitle
                        className="text-left text-lg text-[#173247]"
                        style={{ fontFamily: FONT_HEADING }}
                    >
                        Cerrar legajo
                    </DialogTitle>
                    <DialogDescription className="text-left text-sm text-[#5d6f78]">
                        Queda en solo lectura hasta que se reabra.
                    </DialogDescription>
                </DialogHeader>
                <form
                    onSubmit={cerrar}
                    className="grid gap-4 px-5 py-4 sm:px-6"
                >
                    {tienePendientes && (
                        <div
                            role="status"
                            className="rounded-lg border border-[#EAD9B5] bg-[#FDF8EE] px-4 py-3 text-sm text-[#5E4A1F]"
                        >
                            <p className="font-semibold">Sigue pendiente</p>
                            <ul className="mt-1.5 list-disc space-y-0.5 pl-5">
                                {items.map((item) => (
                                    <li key={item}>{item}</li>
                                ))}
                            </ul>
                            {pendientes && pendientes.derivaciones > 0 && (
                                <p className="mt-2 text-xs">
                                    Las derivaciones sin responder se cancelan
                                    al cerrar y se avisa a quien las recibió.
                                </p>
                            )}
                        </div>
                    )}
                    <p className="text-sm text-[#2C4A5E]">
                        <span className="text-[#5d6f78]">Lo cierra:</span>{' '}
                        {usuarioActualNombre}
                    </p>
                    <label
                        className="grid gap-1.5 text-sm font-medium text-[#2C4A5E]"
                        htmlFor="motivo-cierre"
                    >
                        Motivo de cierre
                        <textarea
                            id="motivo-cierre"
                            value={form.data.motivo_cierre}
                            onChange={(event) =>
                                form.setData(
                                    'motivo_cierre',
                                    event.target.value,
                                )
                            }
                            rows={4}
                            maxLength={2000}
                            autoFocus
                            placeholder="Ej. Finalizó el acompañamiento por cumplimiento de objetivos"
                            className="w-full resize-y rounded-lg border border-[#D5D1C6] bg-white px-3 py-2.5 text-base font-normal text-[#2B2F36] transition outline-none focus:border-[#A84635] focus:ring-2 focus:ring-[#A84635]/20 sm:text-sm"
                            aria-invalid={Boolean(form.errors.motivo_cierre)}
                            aria-describedby="motivo-cierre-error"
                        />
                        <InputError
                            id="motivo-cierre-error"
                            message={form.errors.motivo_cierre}
                            className="text-xs"
                        />
                    </label>
                    <DialogFooter className="flex-col-reverse gap-2 sm:flex-row">
                        <button
                            type="button"
                            onClick={() => onOpenChange(false)}
                            className={claseSecundaria}
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            disabled={
                                form.processing ||
                                !form.data.motivo_cierre.trim()
                            }
                            className="inline-flex h-11 items-center justify-center gap-1.5 rounded-lg bg-[#A84635] px-4 text-[13px] font-semibold text-white transition hover:bg-[#8E392D] focus-visible:ring-2 focus-visible:ring-[#E8A49B] focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 sm:h-9"
                        >
                            <Lock size={15} />
                            {form.processing
                                ? 'Cerrando…'
                                : tienePendientes
                                  ? 'Cerrar igual'
                                  : 'Cerrar legajo'}
                        </button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
