import { Head, router } from '@inertiajs/react';
import { CalendarClock, CheckCircle2, Circle, Plus } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { UserAvatar } from '@/components/user-avatar';
import tareasRoutes from '@/routes/tareas';

interface Tarea {
    id: number;
    titulo: string;
    descripcion: string | null;
    tipo: string;
    prioridad: string;
    estado: string;
    fecha_limite: string | null;
    asignado: { id: number; name: string; avatar: string | null } | null;
    legajo: { id: number; numero_legajo: string } | null;
}

interface Responsable {
    id: number;
    name: string;
    profesion: string | null;
}

interface Props {
    tareas: Tarea[];
    responsables: Responsable[];
    puedeAsignarOtros: boolean;
    usuarioActualId: number;
}

const priorityClass: Record<string, string> = {
    baja: 'bg-[#F1F5F3] text-[#5d6f78]',
    normal: 'bg-[#F2F7FB] text-[#2C4A5E]',
    alta: 'bg-[#FBF5EA] text-[#8A5D10]',
    urgente: 'bg-[#FCF1F3] text-[#A84635]',
};

export default function Tareas({
    tareas,
    responsables,
    puedeAsignarOtros,
    usuarioActualId,
}: Props) {
    const [open, setOpen] = useState(false);
    const [titulo, setTitulo] = useState('');
    const [prioridad, setPrioridad] = useState('normal');
    const [asignadoA, setAsignadoA] = useState(String(usuarioActualId));
    const [fechaLimite, setFechaLimite] = useState('');

    const crearTarea = () => {
        router.post(
            tareasRoutes.store.url(),
            {
                titulo,
                prioridad,
                asignado_a: Number(asignadoA),
                ...(fechaLimite ? { fecha_limite: fechaLimite } : {}),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setOpen(false);
                    setTitulo('');
                    setAsignadoA(String(usuarioActualId));
                    setFechaLimite('');
                },
            },
        );
    };

    const cambiarEstado = (tarea: Tarea) => {
        router.patch(
            tareasRoutes.update.url(tarea.id),
            {
                estado:
                    tarea.estado === 'completada' ? 'pendiente' : 'completada',
            },
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Tareas" />
            <main className="admin-page-shell min-h-screen bg-background px-4 py-7 sm:px-6 sm:py-8 lg:px-8">
                <div className="mx-auto max-w-5xl">
                    <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <h1 className="text-2xl font-semibold tracking-tight text-[#173247] sm:text-3xl">
                            Tareas
                        </h1>
                        <Button
                            onClick={() => setOpen(true)}
                            className="min-h-11 w-full gap-2 bg-[#2C4A5E] text-white hover:bg-[#173247] sm:min-h-9 sm:w-fit"
                        >
                            <Plus className="size-4" /> Nueva tarea
                        </Button>
                    </div>

                    <Card className="overflow-hidden border-[#DCE3DF] !bg-white py-0 shadow-sm">
                        <CardContent className="p-0">
                            {tareas.length === 0 ? (
                                <p className="px-6 py-12 text-center text-sm text-[#616c7c]">
                                    No hay tareas. Las derivaciones del Mailbox
                                    aparecen acá.
                                </p>
                            ) : (
                                <div className="divide-y divide-[#EEF0ED]">
                                    {tareas.map((tarea) => (
                                        <article
                                            key={tarea.id}
                                            className="flex items-start gap-2 px-3 py-4 sm:gap-3 sm:px-4"
                                        >
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    cambiarEstado(tarea)
                                                }
                                                className="-mt-2.5 grid size-11 shrink-0 place-items-center rounded-full text-[#39795B] hover:bg-[#F1F5F3]"
                                                aria-label={
                                                    tarea.estado ===
                                                    'completada'
                                                        ? 'Reabrir tarea'
                                                        : 'Completar tarea'
                                                }
                                            >
                                                {tarea.estado ===
                                                'completada' ? (
                                                    <CheckCircle2 className="size-5" />
                                                ) : (
                                                    <Circle className="size-5" />
                                                )}
                                            </button>
                                            <div className="min-w-0 flex-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <h2
                                                        className={`min-w-0 text-sm font-semibold break-words ${tarea.estado === 'completada' ? 'text-[#5d6f78] line-through' : 'text-[#173247]'}`}
                                                    >
                                                        {tarea.titulo}
                                                    </h2>
                                                    <span
                                                        className={`inline-block rounded-full px-2 py-0.5 text-xs font-semibold first-letter:uppercase ${priorityClass[tarea.prioridad] ?? priorityClass.normal}`}
                                                    >
                                                        {tarea.prioridad}
                                                    </span>
                                                </div>
                                                <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-[#616c7c]">
                                                    {tarea.asignado && (
                                                        <span className="inline-flex items-center gap-1.5">
                                                            <UserAvatar
                                                                name={
                                                                    tarea
                                                                        .asignado
                                                                        .name
                                                                }
                                                                src={
                                                                    tarea
                                                                        .asignado
                                                                        .avatar
                                                                }
                                                                className="size-5"
                                                                fallbackClassName="text-[9px]"
                                                            />
                                                            {
                                                                tarea.asignado
                                                                    .name
                                                            }
                                                        </span>
                                                    )}
                                                    {tarea.fecha_limite && (
                                                        <span className="inline-flex items-center gap-1">
                                                            <CalendarClock className="size-3.5" />
                                                            Vence{' '}
                                                            {new Intl.DateTimeFormat(
                                                                'es-AR',
                                                            ).format(
                                                                new Date(
                                                                    `${tarea.fecha_limite}T12:00:00`,
                                                                ),
                                                            )}
                                                        </span>
                                                    )}
                                                    {tarea.legajo && (
                                                        <span>
                                                            Legajo{' '}
                                                            {
                                                                tarea.legajo
                                                                    .numero_legajo
                                                            }
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                            <span className="inline-block shrink-0 rounded-full bg-[#F4F6F5] px-2.5 py-0.5 text-xs font-semibold text-[#616c7c] first-letter:uppercase">
                                                {tarea.estado.replace('_', ' ')}
                                            </span>
                                        </article>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </main>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="border-[#DCE3DF] bg-[#FBFCFB] sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="text-[#173247]">
                            Nueva tarea
                        </DialogTitle>
                        <DialogDescription className="text-[#616c7c]">
                            {puedeAsignarOtros
                                ? 'Asignala a vos o a otra persona del equipo.'
                                : 'Solo coordinación y administración pueden asignar tareas a otras personas.'}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-4 py-2">
                        <label className="grid gap-2 text-sm font-semibold text-[#2B2F36]">
                            Título
                            <Input
                                value={titulo}
                                onChange={(event) =>
                                    setTitulo(event.target.value)
                                }
                                placeholder="Ej. Revisar informe del caso"
                                className="h-11 border-[#D5D1C6] bg-white font-normal sm:h-10"
                            />
                        </label>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <label className="grid gap-2 text-sm font-semibold text-[#2B2F36]">
                                Prioridad
                                <select
                                    value={prioridad}
                                    onChange={(event) =>
                                        setPrioridad(event.target.value)
                                    }
                                    className="h-11 rounded-md border border-[#D5D1C6] bg-white px-3 text-sm font-normal sm:h-10"
                                >
                                    <option value="baja">Baja</option>
                                    <option value="normal">Normal</option>
                                    <option value="alta">Alta</option>
                                    <option value="urgente">Urgente</option>
                                </select>
                            </label>
                            <label className="grid gap-2 text-sm font-semibold text-[#2B2F36]">
                                Vencimiento
                                <Input
                                    type="date"
                                    value={fechaLimite}
                                    onChange={(event) =>
                                        setFechaLimite(event.target.value)
                                    }
                                    className="h-11 border-[#D5D1C6] bg-white font-normal sm:h-10"
                                />
                            </label>
                        </div>
                        {puedeAsignarOtros && (
                            <label className="grid gap-2 text-sm font-semibold text-[#2B2F36]">
                                Responsable
                                <select
                                    value={asignadoA}
                                    onChange={(event) =>
                                        setAsignadoA(event.target.value)
                                    }
                                    className="h-11 rounded-md border border-[#D5D1C6] bg-white px-3 text-sm font-normal sm:h-10"
                                >
                                    {responsables.map((responsable) => (
                                        <option
                                            key={responsable.id}
                                            value={responsable.id}
                                        >
                                            {responsable.name}
                                            {responsable.profesion
                                                ? ` · ${responsable.profesion}`
                                                : ''}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="button"
                            disabled={!titulo.trim()}
                            onClick={crearTarea}
                            className="bg-[#2C4A5E] text-white hover:bg-[#173247]"
                        >
                            Crear tarea
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
