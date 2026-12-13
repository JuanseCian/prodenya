import { useForm } from '@inertiajs/react';
import { ArrowRight, History, RefreshCw } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import SelectorProblematicas from '@/components/selector-problematicas';
import type { ProblematicaOpcion } from '@/components/selector-problematicas';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import legajosRoutes from '@/routes/legajos';

export interface ProblematicaVigente {
    id: number;
    nombre: string;
    sub_problematica_id: number | null;
    sub_problematica: string | null;
    detalle: string | null;
    etiqueta: string;
}

export interface CambioProblematica {
    id: number;
    fecha: string | null;
    anterior: string | null;
    nueva: string;
    motivo: string;
    registrado_por: string | null;
}

const hoy = (): string => {
    const fecha = new Date();
    const dos = (valor: number) => String(valor).padStart(2, '0');

    return `${fecha.getFullYear()}-${dos(fecha.getMonth() + 1)}-${dos(fecha.getDate())}`;
};

/**
 * Problemática vigente del legajo, con la opción de cambiarla (registrando fecha y
 * motivo) y el historial de las problemáticas que tuvo antes.
 */
export default function ProblematicaLegajo({
    legajoId,
    problematica,
    historial,
    opciones,
    idOtros,
    puedeCambiar,
}: {
    legajoId: number;
    problematica: ProblematicaVigente | null;
    historial: CambioProblematica[];
    opciones: ProblematicaOpcion[];
    idOtros: number | null;
    puedeCambiar: boolean;
}) {
    const [abierto, setAbierto] = useState(false);
    const form = useForm({
        problematica_id: problematica?.id ?? null,
        sub_problematica_id: problematica?.sub_problematica_id ?? null,
        problematica_otros: problematica?.detalle ?? '',
        fecha_cambio: hoy(),
        motivo: '',
    });

    const abrir = () => {
        form.setData({
            problematica_id: problematica?.id ?? null,
            sub_problematica_id: problematica?.sub_problematica_id ?? null,
            problematica_otros: problematica?.detalle ?? '',
            fecha_cambio: hoy(),
            motivo: '',
        });
        form.clearErrors();
        setAbierto(true);
    };

    const guardar = (event: FormEvent) => {
        event.preventDefault();
        form.post(legajosRoutes.problematica.cambiar.url(legajoId), {
            preserveScroll: true,
            onSuccess: () => setAbierto(false),
        });
    };

    return (
        <div id="problematica" className="grid gap-3 sm:col-span-2">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-xs font-semibold tracking-wide text-[#2B2F36]/55 uppercase">
                        Problemática
                    </p>
                    {problematica ? (
                        <div className="mt-1.5">
                            <p className="text-base font-semibold text-[#173247]">
                                {problematica.nombre}
                            </p>
                            {(problematica.sub_problematica ||
                                problematica.detalle) && (
                                <p className="mt-0.5 text-sm text-[#2C4A5E]">
                                    {problematica.sub_problematica ??
                                        problematica.detalle}
                                </p>
                            )}
                        </div>
                    ) : (
                        <p className="mt-1.5 text-sm text-[#2B2F36]/60">
                            Sin problemática registrada.
                        </p>
                    )}
                </div>
                {puedeCambiar && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={abrir}
                    >
                        <RefreshCw className="size-3.5" />
                        Cambiar problemática
                    </Button>
                )}
            </div>

            {historial.length > 0 && (
                <div className="rounded-lg border border-[#E4E8E5] bg-[#F8FAF9] px-4 py-3">
                    <p className="flex items-center gap-1.5 text-xs font-semibold text-[#2B2F36]/70">
                        <History className="size-3.5" aria-hidden="true" />
                        Problemáticas anteriores
                    </p>
                    <ol className="mt-2 space-y-3">
                        {historial.map((cambio) => (
                            <li
                                key={cambio.id}
                                className="border-l-2 border-[#C9D8CF] pl-3 text-sm"
                            >
                                <p className="flex flex-wrap items-center gap-1.5 text-[#2B2F36]">
                                    <span className="text-[#2B2F36]/60 line-through decoration-[#2B2F36]/30">
                                        {cambio.anterior ?? 'Sin problemática'}
                                    </span>
                                    <ArrowRight
                                        className="size-3.5 text-[#2B2F36]/40"
                                        aria-label="pasó a"
                                    />
                                    <span className="font-medium">
                                        {cambio.nueva}
                                    </span>
                                </p>
                                <p className="mt-0.5 text-xs text-[#2B2F36]/60">
                                    {cambio.fecha}
                                    {cambio.registrado_por &&
                                        ` · ${cambio.registrado_por}`}
                                </p>
                                <p className="mt-1 text-xs whitespace-pre-line text-[#2B2F36]/80">
                                    {cambio.motivo}
                                </p>
                            </li>
                        ))}
                    </ol>
                </div>
            )}

            {puedeCambiar && (
                <Dialog open={abierto} onOpenChange={setAbierto}>
                    <DialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-2xl">
                        <form onSubmit={guardar} className="grid gap-5">
                            <DialogHeader>
                                <DialogTitle>Cambiar problemática</DialogTitle>
                                <DialogDescription>
                                    La problemática actual queda registrada en
                                    el historial del legajo junto con la fecha y
                                    el motivo del cambio.
                                </DialogDescription>
                            </DialogHeader>

                            <SelectorProblematicas
                                opciones={opciones}
                                seleccionada={form.data.problematica_id}
                                onChange={(id) =>
                                    form.setData('problematica_id', id)
                                }
                                subSeleccionada={form.data.sub_problematica_id}
                                onSubChange={(id) =>
                                    form.setData('sub_problematica_id', id)
                                }
                                error={form.errors.problematica_id}
                                errorSub={form.errors.sub_problematica_id}
                                errorId="cambio-problematica-error"
                                idOtros={idOtros}
                                detalleOtros={form.data.problematica_otros}
                                onDetalleOtrosChange={(detalle) =>
                                    form.setData('problematica_otros', detalle)
                                }
                                errorOtros={form.errors.problematica_otros}
                            />
                            <div id="cambio-problematica-error">
                                <InputError
                                    message={form.errors.problematica_id}
                                />
                            </div>

                            <div className="grid gap-4 sm:grid-cols-[12rem_1fr]">
                                <label className="grid content-start gap-1.5 text-sm font-semibold text-[#2B2F36]">
                                    Fecha del cambio
                                    <input
                                        type="date"
                                        value={form.data.fecha_cambio}
                                        max={hoy()}
                                        onChange={(event) =>
                                            form.setData(
                                                'fecha_cambio',
                                                event.target.value,
                                            )
                                        }
                                        className="h-10 rounded-md border border-[#D5D1C6] bg-white px-3 text-sm font-normal outline-none focus:border-[#2C4A5E] focus:ring-2 focus:ring-[#2C4A5E]/20"
                                    />
                                    <InputError
                                        message={form.errors.fecha_cambio}
                                    />
                                </label>
                                <label className="grid gap-1.5 text-sm font-semibold text-[#2B2F36]">
                                    Motivo del cambio
                                    <textarea
                                        value={form.data.motivo}
                                        onChange={(event) =>
                                            form.setData(
                                                'motivo',
                                                event.target.value,
                                            )
                                        }
                                        rows={3}
                                        maxLength={2000}
                                        placeholder="Ej.: en la entrevista se constató otra situación de vulneración."
                                        className="resize-y rounded-md border border-[#D5D1C6] bg-white px-3 py-2 text-sm font-normal outline-none focus:border-[#2C4A5E] focus:ring-2 focus:ring-[#2C4A5E]/20"
                                    />
                                    <InputError message={form.errors.motivo} />
                                </label>
                            </div>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() => setAbierto(false)}
                                >
                                    Cancelar
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    {form.processing
                                        ? 'Guardando…'
                                        : 'Guardar cambio'}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            )}
        </div>
    );
}
