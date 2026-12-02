import { router } from '@inertiajs/react';
import { RotateCcw, SlidersHorizontal, X } from 'lucide-react';
import { useState } from 'react';

import type { ReactNode } from 'react';

import type { EstadisticasData, Preset } from '@/components/estadisticas-types';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';

export type FiltroCampo =
    | 'estado'
    | 'problematica'
    | 'profesional'
    | 'responsable'
    | 'edad'
    | 'genero'
    | 'tipo_intervencion'
    | 'tarea_estado'
    | 'agenda_estado';

/** Filtros que aplican a cada página del módulo. */
export const CAMPOS_CASOS: FiltroCampo[] = [
    'estado',
    'problematica',
    'profesional',
    'edad',
    'genero',
];

type Filtros = EstadisticasData['filtros'];
type Valores = Record<FiltroCampo, string>;

const inputClass =
    'h-9 w-full rounded-lg border border-input bg-card/80 px-2.5 text-sm text-foreground outline-none transition focus:border-ring focus:ring-2 focus:ring-ring/30';

const presetLabels: Record<Preset, string> = {
    hoy: 'Hoy',
    mes_actual: 'Mes actual',
    anio_actual: 'Año actual',
    personalizado: 'Personalizado',
};

const estadosTarea = [
    ['pendiente', 'Pendiente'],
    ['en_progreso', 'En progreso'],
    ['completada', 'Completada'],
    ['cancelada', 'Cancelada'],
];

const estadosAgenda = [
    ['programado', 'Programado'],
    ['realizado', 'Realizado'],
    ['cancelado', 'Cancelado'],
];

const estadosLegajo = [
    ['Abierto', 'Abierto'],
    ['Cerrado', 'Cerrado'],
    ['Archivado', 'Archivado'],
];

function Field({ label, children }: { label: string; children: ReactNode }) {
    return (
        <label className="grid gap-1.5 text-xs font-medium text-muted-foreground">
            {label}
            {children}
        </label>
    );
}

function valoresIniciales(filtros: Filtros): Valores {
    const texto = (value: string | number | null): string =>
        value === null ? '' : String(value);

    return {
        estado: texto(filtros.estado),
        problematica: texto(filtros.problematica),
        profesional: texto(filtros.profesional),
        responsable: texto(filtros.responsable),
        edad: texto(filtros.edad),
        genero: texto(filtros.genero),
        tipo_intervencion: texto(filtros.tipo_intervencion),
        tarea_estado: texto(filtros.tarea_estado),
        agenda_estado: texto(filtros.agenda_estado),
    };
}

export default function EstadisticasFiltros({
    filtros,
    rango,
    problematicas,
    catalogos,
    campos = [],
}: Pick<
    EstadisticasData,
    'filtros' | 'rango' | 'problematicas' | 'catalogos'
> & { campos?: FiltroCampo[] }) {
    const [preset, setPreset] = useState<Preset>(filtros.preset);
    const [desde, setDesde] = useState(filtros.desde ?? rango.desde);
    const [hasta, setHasta] = useState(filtros.hasta ?? rango.hasta);
    const [comparar, setComparar] = useState(filtros.comparar);
    const [valores, setValores] = useState<Valores>(() =>
        valoresIniciales(filtros),
    );
    const [sheetOpen, setSheetOpen] = useState(false);
    const [submitting, setSubmitting] = useState(false);

    const opciones: Record<FiltroCampo, { label: string; items: string[][] }> =
        {
            estado: { label: 'Estado de legajo', items: estadosLegajo },
            problematica: {
                label: 'Problemática',
                items: problematicas.map((item) => [
                    String(item.id),
                    item.nombre,
                ]),
            },
            profesional: {
                label: 'Profesional',
                items: catalogos.profesionales.map((item) => [
                    String(item.id),
                    item.name,
                ]),
            },
            responsable: {
                label: 'Responsable',
                items: catalogos.responsables.map((item) => [
                    String(item.id),
                    item.name,
                ]),
            },
            edad: {
                label: 'Edad',
                items: catalogos.edades.map((item) => [item.value, item.label]),
            },
            genero: {
                label: 'Género',
                items: catalogos.generos.map((item) => [
                    item.value,
                    item.label,
                ]),
            },
            tipo_intervencion: {
                label: 'Tipo de intervención',
                items: catalogos.tiposIntervencion.map((item) => [
                    String(item.id),
                    item.nombre,
                ]),
            },
            tarea_estado: { label: 'Estado de tarea', items: estadosTarea },
            agenda_estado: { label: 'Estado de agenda', items: estadosAgenda },
        };

    const aplicados = valoresIniciales(filtros);
    const activos = campos.filter((campo) => aplicados[campo] !== '');

    const visitar = (overrides: Partial<Valores> = {}): void => {
        const query: Record<string, string> = { preset, comparar };

        if (preset === 'personalizado') {
            query.desde = desde;
            query.hasta = hasta;
        }

        const siguientes = { ...valores, ...overrides };

        campos.forEach((campo) => {
            if (siguientes[campo] !== '') {
                query[campo] = siguientes[campo];
            }
        });

        if (comparar === 'ninguno') {
            delete query.comparar;
        }

        router.get(window.location.pathname, query, {
            preserveScroll: true,
            preserveState: true,
            replace: true,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
            onSuccess: () => setSheetOpen(false),
        });
    };

    const quitar = (campo: FiltroCampo): void => {
        setValores((actual) => ({ ...actual, [campo]: '' }));
        visitar({ [campo]: '' });
    };

    const etiquetaValor = (campo: FiltroCampo): string =>
        opciones[campo].items.find(
            ([value]) => value === aplicados[campo],
        )?.[1] ?? aplicados[campo];

    return (
        <div className="stats-glass px-3 py-3 sm:px-4">
            <form
                className="flex flex-wrap items-end gap-2.5"
                onSubmit={(event) => {
                    event.preventDefault();
                    visitar();
                }}
            >
                <Field label="Período">
                    <select
                        value={preset}
                        onChange={(event) =>
                            setPreset(event.target.value as Preset)
                        }
                        className={`${inputClass} sm:w-40`}
                    >
                        {Object.entries(presetLabels).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                </Field>
                {preset === 'personalizado' && (
                    <>
                        <Field label="Desde">
                            <input
                                type="date"
                                value={desde}
                                max={hasta}
                                onChange={(event) =>
                                    setDesde(event.target.value)
                                }
                                className={`${inputClass} sm:w-40`}
                            />
                        </Field>
                        <Field label="Hasta">
                            <input
                                type="date"
                                value={hasta}
                                min={desde}
                                onChange={(event) =>
                                    setHasta(event.target.value)
                                }
                                className={`${inputClass} sm:w-40`}
                            />
                        </Field>
                    </>
                )}
                <Field label="Comparar con">
                    <select
                        value={comparar}
                        onChange={(event) =>
                            setComparar(
                                event.target.value as Filtros['comparar'],
                            )
                        }
                        className={`${inputClass} sm:w-44`}
                    >
                        <option value="ninguno">Sin comparación</option>
                        <option value="anterior">Período anterior</option>
                        <option value="anio_anterior">Año anterior</option>
                    </select>
                </Field>
                <div className="ml-auto flex items-center gap-2">
                    {campos.length > 0 && (
                        <button
                            type="button"
                            onClick={() => setSheetOpen(true)}
                            className="inline-flex h-9 items-center gap-2 rounded-lg border border-input bg-card/80 px-3 text-sm font-medium text-foreground transition hover:bg-secondary"
                        >
                            <SlidersHorizontal size={15} aria-hidden="true" />
                            Filtros
                            {activos.length > 0 && (
                                <span className="grid min-w-5 place-items-center rounded-full bg-primary px-1.5 text-[0.7rem] font-semibold text-primary-foreground">
                                    {activos.length}
                                </span>
                            )}
                        </button>
                    )}
                    <button
                        type="submit"
                        disabled={submitting}
                        className="inline-flex h-9 items-center rounded-lg bg-brand px-4 text-sm font-semibold text-white transition hover:bg-brand-strong disabled:cursor-wait disabled:opacity-70 dark:bg-primary dark:text-primary-foreground"
                    >
                        {submitting ? 'Actualizando…' : 'Aplicar'}
                    </button>
                </div>
            </form>

            {activos.length > 0 && (
                <div className="mt-3 flex flex-wrap items-center gap-1.5 border-t border-border/70 pt-3">
                    {activos.map((campo) => (
                        <span
                            key={campo}
                            className="inline-flex items-center gap-1 rounded-full bg-secondary py-0.5 pr-1 pl-2.5 text-xs text-secondary-foreground"
                        >
                            <span className="text-muted-foreground">
                                {opciones[campo].label}:
                            </span>
                            <strong className="font-medium">
                                {etiquetaValor(campo)}
                            </strong>
                            <button
                                type="button"
                                onClick={() => quitar(campo)}
                                className="grid size-5 place-items-center rounded-full hover:bg-card"
                                aria-label={`Quitar filtro ${opciones[campo].label}`}
                            >
                                <X size={12} />
                            </button>
                        </span>
                    ))}
                    <button
                        type="button"
                        onClick={() => {
                            const vacios = Object.fromEntries(
                                campos.map((campo) => [campo, '']),
                            ) as Partial<Valores>;
                            setValores((actual) => ({ ...actual, ...vacios }));
                            visitar(vacios);
                        }}
                        className="inline-flex items-center gap-1 px-1.5 text-xs font-medium text-muted-foreground hover:text-foreground"
                    >
                        <RotateCcw size={12} aria-hidden="true" /> Limpiar
                    </button>
                </div>
            )}

            {campos.length > 0 && (
                <Sheet open={sheetOpen} onOpenChange={setSheetOpen}>
                    <SheetContent className="flex flex-col gap-0 sm:max-w-sm">
                        <SheetHeader className="border-b border-border">
                            <SheetTitle>Filtros</SheetTitle>
                            <SheetDescription>
                                Refiná los datos de esta sección.
                            </SheetDescription>
                        </SheetHeader>
                        <div className="grid flex-1 content-start gap-4 overflow-y-auto p-4">
                            {campos.map((campo) => (
                                <Field
                                    key={campo}
                                    label={opciones[campo].label}
                                >
                                    <select
                                        value={valores[campo]}
                                        onChange={(event) =>
                                            setValores((actual) => ({
                                                ...actual,
                                                [campo]: event.target.value,
                                            }))
                                        }
                                        className={inputClass}
                                    >
                                        <option value="">Todos</option>
                                        {opciones[campo].items.map(
                                            ([value, label]) => (
                                                <option
                                                    key={value}
                                                    value={value}
                                                >
                                                    {label}
                                                </option>
                                            ),
                                        )}
                                    </select>
                                </Field>
                            ))}
                        </div>
                        <SheetFooter className="flex-row gap-2 border-t border-border">
                            <button
                                type="button"
                                onClick={() =>
                                    setValores((actual) => ({
                                        ...actual,
                                        ...Object.fromEntries(
                                            campos.map((campo) => [campo, '']),
                                        ),
                                    }))
                                }
                                className="h-9 flex-1 rounded-lg border border-input text-sm font-medium text-foreground hover:bg-secondary"
                            >
                                Restablecer
                            </button>
                            <button
                                type="button"
                                disabled={submitting}
                                onClick={() => visitar()}
                                className="h-9 flex-1 rounded-lg bg-brand text-sm font-semibold text-white hover:bg-brand-strong disabled:opacity-70 dark:bg-primary dark:text-primary-foreground"
                            >
                                {submitting
                                    ? 'Actualizando…'
                                    : 'Aplicar filtros'}
                            </button>
                        </SheetFooter>
                    </SheetContent>
                </Sheet>
            )}
        </div>
    );
}
