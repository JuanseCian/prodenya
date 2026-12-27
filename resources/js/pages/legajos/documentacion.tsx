import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Download, Trash2, Upload } from 'lucide-react';
import type { FormEvent } from 'react';

import CampoArchivo from '@/components/campo-archivo';
import ResumenErrores from '@/components/resumen-errores';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import legajosRoutes from '@/routes/legajos';
import cudRoutes from '@/routes/legajos/cud';

interface Archivo {
    id: number;
    tipo: 'frente' | 'dorso' | 'receta';
    nombre: string;
    mime: string;
    tamanio: number;
    descarga_url: string;
}

interface Cud {
    id: number;
    numero_cud: string;
    fecha_vigencia: string;
    fecha_vencimiento: string;
    observaciones: string | null;
    estado: string;
    activo: boolean;
    creado_en: string | null;
    archivos: Archivo[];
}

interface Props {
    legajo: {
        id: number;
        numero_legajo: string;
        persona: string | null;
    };
    cud: Cud | null;
    historial: Cud[];
    puedeGestionar: boolean;
    status?: string | null;
}

interface FormData {
    numero_cud: string;
    fecha_vigencia: string;
    fecha_vencimiento: string;
    observaciones: string;
    frente: File | null;
    dorso: File | null;
    recetas: File[];
}

const inputClass =
    'mt-2 block h-10 w-full rounded-lg border border-[#D5D1C6] bg-white px-3 text-sm text-[#2B2F36] outline-none transition placeholder:text-[#616c7c] focus:border-[#2C4A5E] focus:ring-2 focus:ring-[#2C4A5E]/20';

const formatDate = (value: string | null): string => {
    if (!value) {
        return 'Sin fecha';
    }

    return new Intl.DateTimeFormat('es-AR').format(
        new Date(`${value}T12:00:00`),
    );
};

const formatSize = (bytes: number): string => {
    if (bytes < 1024 * 1024) {
        return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
};

const estadoClass: Record<string, string> = {
    Vigente: 'bg-[#EAF6EE] text-[#397461]',
    'Próximo a vencer': 'bg-[#FBF5EA] text-[#8A5D10]',
    Vencido: 'bg-[#FCF1F3] text-[#9B5964]',
};

export default function Documentacion({
    legajo,
    cud,
    historial,
    puedeGestionar,
    status,
}: Props) {
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const form = useForm<FormData>({
        numero_cud: cud?.numero_cud ?? '',
        fecha_vigencia: cud?.fecha_vigencia ?? '',
        fecha_vencimiento: cud?.fecha_vencimiento ?? '',
        observaciones: cud?.observaciones ?? '',
        frente: null,
        dorso: null,
        recetas: [],
    });

    const guardar = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(cudRoutes.store.url(legajo.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.reset('frente', 'dorso', 'recetas'),
        });
    };

    const quitarArchivo = (archivo: Archivo) => {
        if (!window.confirm(`¿Quitar ${archivo.nombre} del CUD actual?`)) {
            return;
        }

        router.delete(
            cudRoutes.archivos.eliminar.url([legajo.id, archivo.id]),
            { preserveScroll: true },
        );
    };

    const archivos = (tipo: Archivo['tipo']): Archivo[] =>
        cud?.archivos.filter((archivo) => archivo.tipo === tipo) ?? [];

    return (
        <>
            <Head title={`Documentación · ${legajo.numero_legajo}`} />
            <main className="admin-page-shell min-h-screen bg-background px-3 py-5 sm:px-6 sm:py-8 lg:px-8">
                <div className="mx-auto max-w-6xl">
                    <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <Link
                                href={legajosRoutes.show.url(legajo.id)}
                                className="-my-2 inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-[#2C4A5E] hover:underline"
                            >
                                <ArrowLeft className="size-4" />
                                Volver al legajo
                            </Link>
                            <h1 className="mt-3 text-2xl font-semibold tracking-tight text-[#173247] sm:text-3xl">
                                Documentación CUD
                            </h1>
                            <p className="mt-1 text-sm text-[#616c7c]">
                                {legajo.persona ?? 'Persona sin asociar'} ·
                                Legajo {legajo.numero_legajo}
                            </p>
                        </div>
                        {cud && (
                            <span
                                className={`rounded-full px-3 py-1.5 text-xs font-bold ${estadoClass[cud.estado] ?? 'bg-[#F1F5F3] text-[#60756B]'}`}
                            >
                                {cud.estado}
                            </span>
                        )}
                    </div>

                    <ResumenErrores errors={errors} />
                    {status && (
                        <p className="mb-5 rounded-lg bg-[#EAF6EE] px-4 py-3 text-sm font-semibold text-[#397461]">
                            {status}
                        </p>
                    )}

                    <div className="grid gap-5 lg:grid-cols-[1.15fr_0.85fr]">
                        <Card className="rounded-2xl border-[#DCE3DF] !bg-white py-0">
                            <CardHeader className="border-b border-[#E4E8E5] bg-[#F8FAF9] px-5 py-4">
                                <CardTitle className="text-base font-semibold text-[#2C4A5E]">
                                    CUD vigente
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="px-5 py-5">
                                {cud ? (
                                    <dl className="grid gap-4 sm:grid-cols-2">
                                        <div>
                                            <dt className="text-xs font-bold tracking-wide text-[#616c7c] uppercase">
                                                Número CUD
                                            </dt>
                                            <dd className="mt-1 font-mono text-sm font-semibold text-[#173247]">
                                                {cud.numero_cud}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs font-bold tracking-wide text-[#616c7c] uppercase">
                                                Vigencia
                                            </dt>
                                            <dd className="mt-1 text-sm text-[#2B2F36]">
                                                {formatDate(cud.fecha_vigencia)}{' '}
                                                al{' '}
                                                {formatDate(
                                                    cud.fecha_vencimiento,
                                                )}
                                            </dd>
                                        </div>
                                    </dl>
                                ) : (
                                    <p className="rounded-lg border border-dashed border-[#DCE3DF] bg-[#FAFBFA] px-4 py-5 text-sm text-[#616c7c]">
                                        Sin CUD cargado.
                                    </p>
                                )}
                                {cud?.observaciones && (
                                    <p className="mt-4 text-sm leading-6 whitespace-pre-line text-[#2B2F36]/75">
                                        {cud.observaciones}
                                    </p>
                                )}
                            </CardContent>
                        </Card>

                        <Card className="rounded-2xl border-[#DCE3DF] !bg-white py-0">
                            <CardHeader className="border-b border-[#E4E8E5] bg-[#F8FAF9] px-5 py-4">
                                <CardTitle className="text-base font-semibold text-[#2C4A5E]">
                                    Archivos actuales
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3 px-5 py-5">
                                {(['frente', 'dorso', 'receta'] as const).map(
                                    (tipo) => (
                                        <div key={tipo}>
                                            <p className="mb-1 text-xs font-bold tracking-wide text-[#616c7c] uppercase">
                                                {tipo === 'receta'
                                                    ? 'Recetas'
                                                    : `CUD ${tipo}`}
                                            </p>
                                            {archivos(tipo).length === 0 ? (
                                                <p className="text-sm text-[#616c7c]">
                                                    No adjuntado
                                                </p>
                                            ) : (
                                                archivos(tipo).map(
                                                    (archivo) => (
                                                        <div
                                                            key={archivo.id}
                                                            className="flex items-center justify-between gap-2 rounded-lg border border-[#E4E8E5] px-3 py-2 text-sm"
                                                        >
                                                            <span className="min-w-0 truncate text-[#2B2F36]">
                                                                {archivo.nombre}
                                                                <small className="ml-2 text-xs text-[#5d6f78]">
                                                                    {formatSize(
                                                                        archivo.tamanio,
                                                                    )}
                                                                </small>
                                                            </span>
                                                            <span className="flex shrink-0 gap-1">
                                                                <a
                                                                    href={
                                                                        archivo.descarga_url
                                                                    }
                                                                    className="grid size-11 place-items-center rounded-md text-[#2C4A5E] hover:bg-[#F4F6F5] sm:size-8"
                                                                    title="Descargar"
                                                                    aria-label={`Descargar ${archivo.nombre}`}
                                                                >
                                                                    <Download className="size-4" />
                                                                </a>
                                                                {puedeGestionar && (
                                                                    <button
                                                                        type="button"
                                                                        onClick={() =>
                                                                            quitarArchivo(
                                                                                archivo,
                                                                            )
                                                                        }
                                                                        className="grid size-11 place-items-center rounded-md text-[#9B5964] hover:bg-[#FCF1F3] sm:size-8"
                                                                        title="Quitar"
                                                                        aria-label={`Quitar ${archivo.nombre}`}
                                                                    >
                                                                        <Trash2 className="size-4" />
                                                                    </button>
                                                                )}
                                                            </span>
                                                        </div>
                                                    ),
                                                )
                                            )}
                                        </div>
                                    ),
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    {puedeGestionar && (
                        <Card className="mt-5 rounded-2xl border-[#DCE3DF] !bg-white py-0">
                            <CardHeader className="border-b border-[#E4E8E5] bg-[#F8FAF9] px-5 py-4">
                                <CardTitle className="text-base font-semibold text-[#2C4A5E]">
                                    {cud
                                        ? 'Reemplazar o actualizar CUD'
                                        : 'Cargar CUD'}
                                </CardTitle>
                                {cud && (
                                    <p className="mt-1 text-sm text-[#5d6f78]">
                                        Los archivos reemplazados quedan en el
                                        historial.
                                    </p>
                                )}
                            </CardHeader>
                            <CardContent className="px-5 py-5">
                                <form onSubmit={guardar} className="grid gap-4">
                                    <div className="grid gap-4 sm:grid-cols-3">
                                        <label className="grid gap-2 text-sm font-semibold text-[#2B2F36]">
                                            Número CUD
                                            <Input
                                                required
                                                value={form.data.numero_cud}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'numero_cud',
                                                        event.target.value,
                                                    )
                                                }
                                                className={inputClass}
                                                placeholder="Número tal como figura"
                                            />
                                        </label>
                                        <label className="grid gap-2 text-sm font-semibold text-[#2B2F36]">
                                            Fecha de vigencia
                                            <Input
                                                required
                                                type="date"
                                                value={form.data.fecha_vigencia}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'fecha_vigencia',
                                                        event.target.value,
                                                    )
                                                }
                                                className={inputClass}
                                            />
                                        </label>
                                        <label className="grid gap-2 text-sm font-semibold text-[#2B2F36]">
                                            Fecha de vencimiento
                                            <Input
                                                required
                                                type="date"
                                                value={
                                                    form.data.fecha_vencimiento
                                                }
                                                onChange={(event) =>
                                                    form.setData(
                                                        'fecha_vencimiento',
                                                        event.target.value,
                                                    )
                                                }
                                                className={inputClass}
                                            />
                                        </label>
                                    </div>
                                    <label className="grid gap-2 text-sm font-semibold text-[#2B2F36]">
                                        Observación
                                        <textarea
                                            value={form.data.observaciones}
                                            onChange={(event) =>
                                                form.setData(
                                                    'observaciones',
                                                    event.target.value,
                                                )
                                            }
                                            rows={3}
                                            className={`${inputClass} h-auto py-2`}
                                        />
                                    </label>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <CampoArchivo
                                            label="Frente del CUD"
                                            accept="application/pdf,image/jpeg,image/png"
                                            formatos="PDF, JPG o PNG · hasta 20 MB"
                                            archivos={
                                                form.data.frente
                                                    ? [form.data.frente]
                                                    : []
                                            }
                                            onCambiar={(archivos) =>
                                                form.setData(
                                                    'frente',
                                                    archivos[0] ?? null,
                                                )
                                            }
                                            subiendo={form.processing}
                                            progreso={
                                                form.progress?.percentage ??
                                                null
                                            }
                                            error={form.errors.frente}
                                            compacto
                                        />
                                        <CampoArchivo
                                            label="Dorso del CUD"
                                            accept="application/pdf,image/jpeg,image/png"
                                            formatos="PDF, JPG o PNG · hasta 20 MB"
                                            archivos={
                                                form.data.dorso
                                                    ? [form.data.dorso]
                                                    : []
                                            }
                                            onCambiar={(archivos) =>
                                                form.setData(
                                                    'dorso',
                                                    archivos[0] ?? null,
                                                )
                                            }
                                            subiendo={form.processing}
                                            progreso={
                                                form.progress?.percentage ??
                                                null
                                            }
                                            error={form.errors.dorso}
                                            compacto
                                        />
                                    </div>
                                    <CampoArchivo
                                        label="Recetas (opcional, hasta 10)"
                                        accept="application/pdf,image/jpeg,image/png"
                                        formatos="PDF, JPG o PNG · hasta 20 MB cada una"
                                        multiple
                                        archivos={form.data.recetas}
                                        onCambiar={(archivos) =>
                                            form.setData(
                                                'recetas',
                                                archivos.slice(0, 10),
                                            )
                                        }
                                        subiendo={form.processing}
                                        progreso={
                                            form.progress?.percentage ?? null
                                        }
                                        error={form.errors.recetas}
                                        compacto
                                    />
                                    <div className="flex justify-end">
                                        <Button
                                            type="submit"
                                            disabled={form.processing}
                                            className="min-h-11 w-full bg-[#2C4A5E] text-white hover:bg-[#173247] sm:min-h-0 sm:w-auto"
                                        >
                                            <Upload className="size-4" />
                                            {form.processing
                                                ? 'Guardando…'
                                                : 'Guardar documentación'}
                                        </Button>
                                    </div>
                                </form>
                            </CardContent>
                        </Card>
                    )}

                    <Card className="mt-5 rounded-2xl border-[#DCE3DF] !bg-white py-0">
                        <CardHeader className="border-b border-[#E4E8E5] bg-[#F8FAF9] px-5 py-4">
                            <CardTitle className="text-base font-semibold text-[#2C4A5E]">
                                Historial de certificados
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="px-5 py-5">
                            {historial.length === 0 ? (
                                <p className="text-sm text-[#616c7c]">
                                    Sin versiones anteriores.
                                </p>
                            ) : (
                                <div className="space-y-3">
                                    {historial.map((version) => (
                                        <div
                                            key={version.id}
                                            className="rounded-lg border border-[#E4E8E5] p-4"
                                        >
                                            <div className="flex flex-wrap justify-between gap-2">
                                                <p className="font-mono text-sm font-semibold text-[#173247]">
                                                    {version.numero_cud}
                                                </p>
                                                <span className="text-xs text-[#616c7c]">
                                                    Cargado{' '}
                                                    {formatDate(
                                                        version.creado_en?.slice(
                                                            0,
                                                            10,
                                                        ) ?? null,
                                                    )}
                                                </span>
                                            </div>
                                            <p className="mt-1 text-xs text-[#616c7c]">
                                                Vigencia:{' '}
                                                {formatDate(
                                                    version.fecha_vigencia,
                                                )}{' '}
                                                al{' '}
                                                {formatDate(
                                                    version.fecha_vencimiento,
                                                )}{' '}
                                                · {version.archivos.length}{' '}
                                                archivo(s) conservado(s)
                                            </p>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </main>
        </>
    );
}
