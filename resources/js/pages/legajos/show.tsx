import {
    Deferred,
    Head,
    Link,
    router,
    useForm,
    usePage,
} from '@inertiajs/react';
import {
    ArrowLeft,
    BarChart3,
    Check,
    CheckCircle2,
    Copy,
    FileArchive,
    FileDown,
    Lock,
    LockOpen,
    MoreHorizontal,
    Pencil,
    Plus,
    Send,
    XCircle,
} from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';

import ActaPreviewDialog from '@/components/acta-preview-dialog';
import AuhModule, { PlanillasMedidaAbrigo } from '@/components/auh-module';
import type { AuhResumen } from '@/components/auh-module';
import CoberturaSaludModule from '@/components/cobertura-salud-module';
import type { CoberturaResumen } from '@/components/cobertura-salud-module';
import CudModule from '@/components/cud-module';
import type { CudResumen } from '@/components/cud-module';
import {
    Dato,
    FONT_BODY,
    FONT_HEADING,
    NivelBadge,
} from '@/components/detalle';
import EntramadosPenal from '@/components/entramados-penal';
import type { ResumenEntramados } from '@/components/entramados-penal';
import GeneroMarcas, { MarcasGeneroCargando } from '@/components/genero-marcas';
import type { MarcasGenero } from '@/components/genero-marcas';
import InputError from '@/components/input-error';
import IntervencionDesplegable from '@/components/intervencion-desplegable';
import LegajoDerivacionesDialog from '@/components/legajo-derivaciones-dialog';
import type { MotivoRechazo } from '@/components/legajo-derivaciones-dialog';
import MedidasAbrigoModule from '@/components/medidas-abrigo-module';
import type { MedidaAbrigoResumen } from '@/components/medidas-abrigo-module';
import ProblematicaLegajo from '@/components/problematica-legajo';
import type {
    CambioProblematica,
    ProblematicaVigente,
} from '@/components/problematica-legajo';
import RedFamiliarModule from '@/components/red-familiar-module';
import type { VinculoFamiliar } from '@/components/red-familiar-module';
import ResumenErrores from '@/components/resumen-errores';
import type { ProblematicaOpcion } from '@/components/selector-problematicas';
import UbicacionPersona, {
    valoresUbicacion,
} from '@/components/ubicacion-persona';
import type { UbicacionDetalle } from '@/components/ubicacion-persona';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { UserAvatar } from '@/components/user-avatar';
import legajosRoutes from '@/routes/legajos';

interface LegajoDetalle {
    id: number;
    numero_legajo: string;
    nivel_riesgo: string | null;
    estado: string | null;
    origen_derivacion: string | null;
    observaciones: string | null;
    fecha_apertura: string | null;
    fecha_cierre: string | null;
    motivo_cierre: string | null;
    cerrado_por: string | null;
    profesional: string | null;
    profesional_avatar?: string | null;
    problematicas: string[];
    problematica: ProblematicaVigente | null;
    historial_problematica: CambioProblematica[];
    tiene_penal_juvenil: boolean;
    persona: {
        id: number;
        nombre_completo: string;
        dni: string | null;
        motivo_sin_dni?: string | null;
        edad: number | null;
        ubicacion: UbicacionDetalle;
    } | null;
}

interface Intervencion {
    id: number;
    fecha: string | null;
    hora: string | null;
    tipo: string | null;
    detalle: string;
    profesional: string | null;
    profesional_avatar?: string | null;
    creado_por: string | null;
    firma_nombre: string | null;
    firma_aclaracion: string | null;
    tiene_firma_responsable: boolean;
    firma_entrevistado_nombre: string | null;
    firma_entrevistado_aclaracion: string | null;
    tiene_firma_entrevistado: boolean;
    acta: {
        etiqueta: string;
        firmado: boolean;
        requiere_firma: boolean;
        descarga_url: string;
        vista_url: string;
        hoja_url: string;
    } | null;
}

interface ResponsableDisponible {
    id: number;
    name: string;
    profesion: string | null;
    rol: string | null;
}

interface Responsable {
    id: number;
    usuario_id: number;
    nombre: string | null;
    avatar?: string | null;
    profesion: string | null;
    rol: string | null;
    es_principal: boolean;
}

interface Derivacion {
    id: number;
    estado: string;
    modo: string;
    motivo: string;
    detalle: string | null;
    fecha_limite: string | null;
    destinatario_id: number;
    destinatario: string | null;
    solicitante: string | null;
    motivo_rechazo: string | null;
}

interface Secciones {
    persona: boolean;
    seguimiento: boolean;
    situacion: boolean;
    vinculos: boolean;
    intervenciones: boolean;
    derivaciones: boolean;
    medidas_abrigo: boolean;
    auh: boolean;
    estadisticas: boolean;
}

interface Props {
    legajo: LegajoDetalle;
    secciones: Secciones;
    provincias?: Array<{ id: number; nombre: string }>;
    cud?: CudResumen | null;
    coberturaSalud?: CoberturaResumen | null;
    coberturaSaludHistorial?: CoberturaResumen[];
    medidasAbrigo?: MedidaAbrigoResumen[];
    auh?: AuhResumen | null;
    puedeGestionarAuh?: boolean;
    status?: string | null;
    intervenciones?: Intervencion[];
    puedeGestionarIntervenciones?: boolean;
    puedeIniciarDerivaciones?: boolean;
    puedeValorarRechazos?: boolean;
    motivosRechazo?: MotivoRechazo[];
    puedeEditarLegajo?: boolean;
    puedeCambiarEstado?: boolean;
    puedeExportarWord?: boolean;
    puedePrepararReuna?: boolean;
    reunaPendientes?: number;
    puedeGestionarCud: boolean;
    puedeGestionarCoberturaSalud?: boolean;
    usuarioActualId: number;
    usuarioActualNombre: string;
    responsablesDisponibles?: ResponsableDisponible[];
    responsables?: Responsable[];
    derivaciones?: Derivacion[];
    puedeVerVinculos?: boolean;
    vinculos?: VinculoFamiliar[];
    tiposVinculo?: string[];
    barrios?: string[];
    problematicasDisponibles?: ProblematicaOpcion[];
    problematicaOtrosId?: number | null;
    entramados?: ResumenEntramados | null;
    puedeVincularEntramados?: boolean;
    /** Diferida: llega después de la carga del legajo. `null` si no corresponde consultar. */
    genero?: MarcasGenero | null;
}

const tituloCard = 'text-base font-semibold text-[#2C4A5E]';
const subtituloGrupo = 'text-sm font-semibold text-[#2C4A5E]';
const tarjetaClass = 'rounded-2xl border-[#DCE3DF] !bg-white py-0';

/** Título de cada sección: la pestaña activa ya lo muestra, así que solo lo leen los lectores de pantalla. */
function GrupoTitulo({ id, children }: { id: string; children: ReactNode }) {
    return (
        <h2 id={id} className="sr-only">
            {children}
        </h2>
    );
}
const MAX_RESPONSABLES_ACTIVOS = 3;
const actionPrimaryClass =
    'inline-flex h-10 items-center justify-center sm:h-9 gap-1.5 rounded-lg bg-[#2C4A5E] px-3.5 text-[13px] font-semibold text-white transition hover:bg-[#173247] focus-visible:ring-2 focus-visible:ring-[#9BD2B3] focus-visible:ring-offset-2 focus-visible:ring-offset-white';
const actionSecondaryClass =
    'inline-flex h-10 items-center justify-center sm:h-9 gap-1.5 rounded-lg border border-[#DCE3DF] bg-white px-3.5 text-[13px] font-medium text-[#2C4A5E] transition hover:border-[#B9CFC0] hover:bg-[#F4F8F5] focus-visible:ring-2 focus-visible:ring-[#9BD2B3] focus-visible:ring-offset-2 focus-visible:ring-offset-white';

/** Marcas de Género, que llegan diferidas: dentro de "Situación del caso" o, si no se ve esa sección, en su propia tarjeta. */
function BloqueGenero({
    marcas,
    embebida,
}: {
    marcas: MarcasGenero | undefined;
    embebida: boolean;
}) {
    return (
        <Deferred
            data="genero"
            fallback={
                <MarcasGeneroCargando
                    tituloClassName={tituloCard}
                    fontHeading={FONT_HEADING}
                    embebida={embebida}
                />
            }
        >
            {marcas ? (
                <GeneroMarcas
                    marcas={marcas}
                    tituloClassName={tituloCard}
                    fontHeading={FONT_HEADING}
                    embebida={embebida}
                />
            ) : null}
        </Deferred>
    );
}

export default function LegajoShow({
    legajo,
    secciones,
    provincias = [],
    cud = null,
    coberturaSalud = null,
    coberturaSaludHistorial = [],
    medidasAbrigo = [],
    auh = null,
    puedeGestionarAuh = false,
    intervenciones = [],
    puedeGestionarIntervenciones = false,
    puedeIniciarDerivaciones = false,
    puedeValorarRechazos = false,
    motivosRechazo = [],
    puedeEditarLegajo = false,
    puedeCambiarEstado = false,
    puedeExportarWord = false,
    puedePrepararReuna = false,
    reunaPendientes = 0,
    puedeGestionarCud,
    puedeGestionarCoberturaSalud = false,
    usuarioActualId,
    usuarioActualNombre,
    responsablesDisponibles = [],
    responsables = [],
    derivaciones = [],
    puedeVerVinculos = false,
    vinculos = [],
    tiposVinculo = [],
    barrios = [],
    problematicasDisponibles = [],
    problematicaOtrosId = null,
    entramados = null,
    puedeVincularEntramados = false,
    genero,
}: Props) {
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const cerrado = legajo.estado === 'Cerrado';
    /** Derivación indicada en la URL (?derivacion=ID), como la que trae una notificación. */
    const [derivacionDestacada, setDerivacionDestacada] = useState<
        number | null
    >(() => {
        const id = Number(
            new URLSearchParams(window.location.search).get('derivacion'),
        );

        return secciones.derivaciones && Number.isInteger(id) && id > 0
            ? id
            : null;
    });
    const [derivacionesOpen, setDerivacionesOpen] = useState(
        derivacionDestacada !== null,
    );

    /** Al cerrar, saca la derivación de la URL para que recargar no vuelva a abrir el modal. */
    const cambiarDerivacionesOpen = (abierto: boolean) => {
        setDerivacionesOpen(abierto);

        if (!abierto) {
            setDerivacionDestacada(null);
            const url = new URL(window.location.href);

            if (url.searchParams.has('derivacion')) {
                url.searchParams.delete('derivacion');
                window.history.replaceState(window.history.state, '', url);
            }
        }
    };
    const [cierreOpen, setCierreOpen] = useState(false);
    const [vistaActa, setVistaActa] = useState<string | null>(null);
    const [filtroTipoIntervencion, setFiltroTipoIntervencion] =
        useState('todas');
    const [seccionActiva, setSeccionActiva] = useState('resumen');
    const [direccionTransicion, setDireccionTransicion] = useState<
        'next' | 'previous'
    >('next');
    const tiposIntervencionDisponibles = useMemo(
        () =>
            Array.from(
                new Set(
                    intervenciones
                        .map((intervencion) => intervencion.tipo)
                        .filter((tipo): tipo is string => Boolean(tipo)),
                ),
            ).sort((a, b) => a.localeCompare(b)),
        [intervenciones],
    );
    const intervencionesFiltradas = useMemo(
        () =>
            filtroTipoIntervencion === 'todas'
                ? intervenciones
                : intervenciones.filter(
                      (intervencion) =>
                          intervencion.tipo === filtroTipoIntervencion,
                  ),
        [intervenciones, filtroTipoIntervencion],
    );
    const legajoEditForm = useForm({
        nivel_riesgo: legajo.nivel_riesgo ?? '',
        origen_derivacion: legajo.origen_derivacion ?? '',
        observaciones: legajo.observaciones ?? '',
        dni: '',
        ...valoresUbicacion(legajo.persona?.ubicacion),
    });
    const cierreForm = useForm({ motivo_cierre: '' });
    const [editandoLegajo, setEditandoLegajo] = useState(false);
    const resumenErrors = {
        ...errors,
        ...legajoEditForm.errors,
    } as Record<string, string>;

    const cambiarEstado = () => {
        const accion = cerrado ? 'reabrir' : 'cerrar';

        if (!cerrado) {
            cierreForm.clearErrors();
            cierreForm.reset();
            setCierreOpen(true);

            return;
        }

        if (
            window.confirm(
                `¿Querés ${accion} el legajo ${legajo.numero_legajo}?`,
            )
        ) {
            router.patch(
                legajosRoutes.reabrir.url(legajo.id),
                {},
                { preserveScroll: true },
            );
        }
    };

    const cerrarLegajo = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        cierreForm.patch(legajosRoutes.cerrar.url(legajo.id), {
            preserveScroll: true,
            onSuccess: () => {
                setCierreOpen(false);
                cierreForm.reset();
            },
        });
    };

    const iniciarEdicionLegajo = () => {
        legajoEditForm.setData('nivel_riesgo', legajo.nivel_riesgo ?? '');
        legajoEditForm.setData(
            'origen_derivacion',
            legajo.origen_derivacion ?? '',
        );
        legajoEditForm.setData('observaciones', legajo.observaciones ?? '');
        legajoEditForm.setData((actual) => ({
            ...actual,
            dni: '',
            ...valoresUbicacion(legajo.persona?.ubicacion),
        }));
        legajoEditForm.clearErrors();
        setEditandoLegajo(true);
    };

    const cancelarEdicionLegajo = () => {
        legajoEditForm.clearErrors();
        setEditandoLegajo(false);
    };

    const guardarLegajo = () => {
        // Sin acceso a la persona no se envía su ubicación.
        // El DNI solo se envía si la persona no lo tenía y se completó.
        legajoEditForm.transform(({ dni, ...data }) =>
            legajo.persona
                ? { ...data, ...(dni.trim() ? { dni } : {}) }
                : {
                      nivel_riesgo: data.nivel_riesgo,
                      origen_derivacion: data.origen_derivacion,
                      observaciones: data.observaciones,
                  },
        );
        legajoEditForm.put(legajosRoutes.update.url(legajo.id), {
            preserveScroll: true,
            onSuccess: () => setEditandoLegajo(false),
        });
    };

    const [numeroCopiado, setNumeroCopiado] = useState(false);
    const copiarNumero = () => {
        void navigator.clipboard
            ?.writeText(legajo.numero_legajo)
            .then(() => {
                setNumeroCopiado(true);
                window.setTimeout(() => setNumeroCopiado(false), 1800);
            })
            .catch(() => setNumeroCopiado(false));
    };

    const hayAccionesSecundarias =
        puedeExportarWord ||
        puedePrepararReuna ||
        secciones.estadisticas ||
        puedeCambiarEstado ||
        secciones.derivaciones;

    const datosClave: Array<{ etiqueta: string; valor: ReactNode }> = [
        ...(secciones.persona
            ? [
                  {
                      etiqueta: 'Documento',
                      valor: (
                          <span className="font-mono">
                              {legajo.persona?.dni
                                  ? `DNI ${legajo.persona.dni}`
                                  : 'Sin DNI'}
                          </span>
                      ),
                  },
                  {
                      etiqueta: 'Edad',
                      valor:
                          legajo.persona?.edad !== null &&
                          legajo.persona?.edad !== undefined
                              ? `${legajo.persona.edad} años`
                              : 'Sin informar',
                  },
              ]
            : []),
        ...(secciones.seguimiento
            ? [
                  {
                      etiqueta: 'Apertura',
                      valor: legajo.fecha_apertura ?? 'Sin fecha',
                  },
                  {
                      etiqueta: 'Profesional',
                      valor: legajo.profesional ? (
                          <span className="inline-flex items-center gap-1.5">
                              <UserAvatar
                                  name={legajo.profesional}
                                  src={legajo.profesional_avatar}
                                  className="size-5"
                                  fallbackClassName="text-[9px]"
                              />
                              {legajo.profesional}
                          </span>
                      ) : (
                          'Sin asignar'
                      ),
                  },
              ]
            : []),
    ];

    const seccionesNavegables = [
        {
            id: 'resumen',
            label: 'Resumen',
            visible:
                secciones.persona ||
                secciones.seguimiento ||
                secciones.situacion,
        },
        {
            id: 'salud',
            label: 'Salud y documentación',
            visible: secciones.persona,
        },
        {
            id: 'tramites',
            label: 'Medidas y AUH',
            visible:
                secciones.medidas_abrigo || (secciones.auh && auh !== null),
        },
        { id: 'vinculos', label: 'Red familiar', visible: puedeVerVinculos },
        {
            id: 'intervenciones',
            label: 'Intervenciones',
            visible: secciones.intervenciones,
        },
    ].filter((seccion) => seccion.visible);

    const seccionActivaVisible = seccionesNavegables.some(
        (seccion) => seccion.id === seccionActiva,
    )
        ? seccionActiva
        : (seccionesNavegables[0]?.id ?? '');
    const indiceSeccionActiva = Math.max(
        0,
        seccionesNavegables.findIndex(
            (seccion) => seccion.id === seccionActivaVisible,
        ),
    );

    const navSeccionesRef = useRef<HTMLElement>(null);
    const contenedorSeccionesRef = useRef<HTMLDivElement>(null);

    const desplazarASeccion = (id: string) => {
        const indiceDestino = seccionesNavegables.findIndex(
            (seccion) => seccion.id === id,
        );

        if (indiceDestino < 0 || id === seccionActivaVisible) {
            return;
        }

        setDireccionTransicion(
            indiceDestino > indiceSeccionActiva ? 'next' : 'previous',
        );
        setSeccionActiva(id);

        // Si la pestaña se tocó con la página desplazada, vuelve al inicio de la sección.
        const finNav =
            navSeccionesRef.current?.getBoundingClientRect().bottom ?? 0;
        const inicioSecciones =
            contenedorSeccionesRef.current?.getBoundingClientRect().top ?? 0;

        if (inicioSecciones < finNav) {
            window.scrollBy({ top: inicioSecciones - finNav - 8 });
        }
    };

    const clasePanel = (id: string): string =>
        seccionActivaVisible === id
            ? `legajo-panel-enter legajo-panel-enter-${direccionTransicion}`
            : 'hidden';

    return (
        <>
            <Head title={`Legajo ${legajo.numero_legajo}`} />

            <ActaPreviewDialog
                hojaUrl={vistaActa}
                onClose={() => setVistaActa(null)}
            />

            <Dialog open={cierreOpen} onOpenChange={setCierreOpen}>
                <DialogContent className="overflow-hidden border-[#E8D7DA] bg-[#FFFDFC] p-0 sm:max-w-lg">
                    <div className="bg-[#FCF1F3] px-6 py-5">
                        <DialogHeader>
                            <DialogTitle
                                className="text-left text-lg text-[#7E3845]"
                                style={{ fontFamily: FONT_HEADING }}
                            >
                                ¿Cerrar este legajo?
                            </DialogTitle>
                            <DialogDescription className="mt-1 text-left leading-5 text-[#7E3845]">
                                Saldrá del seguimiento activo. Indicá el motivo
                                de cierre.
                            </DialogDescription>
                        </DialogHeader>
                    </div>
                    <form
                        onSubmit={cerrarLegajo}
                        className="grid gap-5 px-6 py-5"
                    >
                        <div className="rounded-xl border border-[#DCE3DF] bg-[#F8FAF9] px-4 py-3 text-sm text-[#2C4A5E]">
                            <span className="font-semibold">
                                Se registrará como responsable:
                            </span>{' '}
                            {usuarioActualNombre}
                        </div>
                        <label
                            className="grid gap-2 text-sm font-semibold text-[#2C4A5E]"
                            htmlFor="motivo-cierre"
                        >
                            Motivo de cierre
                            <textarea
                                id="motivo-cierre"
                                value={cierreForm.data.motivo_cierre}
                                onChange={(event) =>
                                    cierreForm.setData(
                                        'motivo_cierre',
                                        event.target.value,
                                    )
                                }
                                rows={5}
                                maxLength={2000}
                                autoFocus
                                placeholder="Ej. Finalizó el acompañamiento por cumplimiento de objetivos..."
                                className="w-full resize-y rounded-xl border border-[#D5D1C6] bg-white px-3 py-2.5 text-sm font-normal text-[#2B2F36] transition outline-none focus:border-[#A84635] focus:ring-2 focus:ring-[#A84635]/20"
                                aria-invalid={Boolean(
                                    cierreForm.errors.motivo_cierre,
                                )}
                                aria-describedby="motivo-cierre-ayuda motivo-cierre-error"
                            />
                            <span
                                id="motivo-cierre-ayuda"
                                className="text-xs font-normal text-[#616c7c]"
                            >
                                Queda registrado en el legajo.
                            </span>
                            <InputError
                                id="motivo-cierre-error"
                                message={cierreForm.errors.motivo_cierre}
                                className="text-xs"
                            />
                        </label>
                        <DialogFooter>
                            <button
                                type="button"
                                onClick={() => setCierreOpen(false)}
                                className={actionSecondaryClass}
                            >
                                Cancelar
                            </button>
                            <button
                                type="submit"
                                disabled={
                                    cierreForm.processing ||
                                    !cierreForm.data.motivo_cierre.trim()
                                }
                                className="inline-flex h-11 items-center justify-center gap-1.5 rounded-lg bg-[#A84635] px-4 text-xs font-bold text-white transition hover:bg-[#8E392D] focus-visible:ring-2 focus-visible:ring-[#E8A49B] focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 sm:h-9"
                            >
                                <Lock size={15} />
                                {cierreForm.processing
                                    ? 'Cerrando...'
                                    : 'Confirmar cierre'}
                            </button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <main
                className="admin-page-shell legajo-detail-page min-h-screen px-3 py-4 sm:px-5 sm:py-6 lg:px-6"
                style={{ fontFamily: FONT_BODY }}
            >
                <section className="mb-4 rounded-xl border border-[#E3E9E5] bg-white text-[#173247]">
                    <div className="p-4 sm:p-6">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <Link
                                href="/legajos"
                                className="-my-2 inline-flex min-h-10 items-center gap-1.5 text-[13px] font-medium text-[#5d6f78] transition hover:text-[#2C4A5E] sm:min-h-9"
                            >
                                <ArrowLeft size={15} />
                                Volver al listado
                            </Link>
                            {editandoLegajo && (
                                <span className="inline-flex h-6 items-center gap-1.5 rounded-md bg-[#F6F1E6] px-2 text-[11px] font-medium text-[#6E5A2E]">
                                    <span className="size-1.5 rounded-full bg-[#B8913F]" />
                                    Editando legajo
                                </span>
                            )}
                        </div>

                        <div className="mt-4 flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                            <div className="flex min-w-0 items-start gap-3">
                                <div className="min-w-0">
                                    <h1
                                        className="text-2xl leading-[1.25] font-semibold tracking-tight break-words text-[#173247] sm:text-[26px]"
                                        style={{ fontFamily: FONT_HEADING }}
                                    >
                                        {secciones.persona
                                            ? (legajo.persona
                                                  ?.nombre_completo ??
                                              'Persona sin asociar')
                                            : `Legajo ${legajo.numero_legajo}`}
                                    </h1>
                                    <div className="mt-2 flex flex-wrap items-center gap-2">
                                        <button
                                            type="button"
                                            onClick={copiarNumero}
                                            className="-mx-1 inline-flex h-8 items-center gap-1.5 rounded-md px-1 font-mono text-[13px] font-medium text-[#5d6f78] transition hover:text-[#173247]"
                                            title="Copiar número de legajo"
                                        >
                                            N° {legajo.numero_legajo}
                                            {numeroCopiado ? (
                                                <Check
                                                    size={13}
                                                    className="text-[#397461]"
                                                />
                                            ) : (
                                                <Copy
                                                    size={13}
                                                    className="text-[#5d6f78]"
                                                />
                                            )}
                                            <span
                                                className="sr-only"
                                                aria-live="polite"
                                            >
                                                {numeroCopiado
                                                    ? 'Número copiado'
                                                    : ''}
                                            </span>
                                        </button>
                                        {editandoLegajo ? (
                                            <label className="grid gap-1 text-xs font-medium text-[#5d6f78]">
                                                Nivel de riesgo
                                                <select
                                                    value={
                                                        legajoEditForm.data
                                                            .nivel_riesgo
                                                    }
                                                    onChange={(event) =>
                                                        legajoEditForm.setData(
                                                            'nivel_riesgo',
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="h-9 rounded-lg border border-[#DCE3DF] bg-[#F8FAF9] px-2 text-sm font-semibold tracking-normal text-[#2C4A5E] normal-case outline-none focus:border-[#6B8F71] focus:ring-2 focus:ring-[#6B8F71]/20"
                                                >
                                                    <option
                                                        value=""
                                                        className="text-[#2B2F36]"
                                                    >
                                                        Seleccionar
                                                    </option>
                                                    <option
                                                        value="Bajo"
                                                        className="text-[#2B2F36]"
                                                    >
                                                        Bajo
                                                    </option>
                                                    <option
                                                        value="Medio"
                                                        className="text-[#2B2F36]"
                                                    >
                                                        Medio
                                                    </option>
                                                    <option
                                                        value="Alto"
                                                        className="text-[#2B2F36]"
                                                    >
                                                        Alto
                                                    </option>
                                                    <option
                                                        value="Critico"
                                                        className="text-[#2B2F36]"
                                                    >
                                                        Crítico
                                                    </option>
                                                </select>
                                            </label>
                                        ) : (
                                            legajo.nivel_riesgo && (
                                                <NivelBadge
                                                    nivel={legajo.nivel_riesgo}
                                                    className="h-6 px-2 py-0 text-[11px]"
                                                />
                                            )
                                        )}
                                        {legajo.estado && (
                                            <Badge className="h-6 gap-1.5 border-0 bg-[#F1F4F2] px-2 py-0 text-[11px] text-[#4D5D64]">
                                                <span
                                                    className={`size-1.5 rounded-full ${cerrado ? 'bg-[#AAB8B2]' : 'bg-[#7FA088]'}`}
                                                />
                                                {legajo.estado}
                                            </Badge>
                                        )}
                                    </div>
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center gap-2 lg:justify-end">
                                {editandoLegajo ? (
                                    <>
                                        <button
                                            type="button"
                                            onClick={cancelarEdicionLegajo}
                                            className={actionSecondaryClass}
                                        >
                                            <XCircle size={15} />
                                            Cancelar
                                        </button>
                                        <button
                                            type="button"
                                            onClick={guardarLegajo}
                                            disabled={legajoEditForm.processing}
                                            className={`${actionPrimaryClass} disabled:cursor-not-allowed disabled:opacity-60`}
                                        >
                                            <CheckCircle2 size={15} />
                                            {legajoEditForm.processing
                                                ? 'Guardando...'
                                                : 'Guardar cambios'}
                                        </button>
                                    </>
                                ) : (
                                    <>
                                        {puedeEditarLegajo && (
                                            <button
                                                type="button"
                                                onClick={iniciarEdicionLegajo}
                                                className={actionPrimaryClass}
                                            >
                                                <Pencil size={15} />
                                                Editar legajo
                                            </button>
                                        )}
                                        {secciones.derivaciones && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setDerivacionesOpen(true)
                                                }
                                                className={actionSecondaryClass}
                                            >
                                                <Send size={15} />
                                                {puedeIniciarDerivaciones
                                                    ? 'Derivar'
                                                    : 'Ver derivaciones'}
                                                {puedeIniciarDerivaciones &&
                                                    responsables.length > 0 && (
                                                        <span className="rounded-full bg-[#EAF3ED] px-1.5 text-xs text-[#397461]">
                                                            {
                                                                responsables.length
                                                            }
                                                        </span>
                                                    )}
                                            </button>
                                        )}
                                        {hayAccionesSecundarias && (
                                            <DropdownMenu>
                                                <DropdownMenuTrigger asChild>
                                                    <button
                                                        type="button"
                                                        className={
                                                            actionSecondaryClass
                                                        }
                                                    >
                                                        <MoreHorizontal
                                                            size={15}
                                                        />
                                                        Más
                                                    </button>
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent
                                                    align="end"
                                                    className="w-60"
                                                >
                                                    {secciones.derivaciones && (
                                                        <DropdownMenuItem
                                                            onSelect={() =>
                                                                setDerivacionesOpen(
                                                                    true,
                                                                )
                                                            }
                                                            className="cursor-pointer"
                                                        >
                                                            <Send />
                                                            {puedeIniciarDerivaciones
                                                                ? 'Derivar legajo'
                                                                : 'Ver derivaciones'}
                                                        </DropdownMenuItem>
                                                    )}
                                                    {puedeExportarWord && (
                                                        <DropdownMenuItem
                                                            asChild
                                                        >
                                                            <Link
                                                                href={legajosRoutes.previsualizarWord.url(
                                                                    legajo.id,
                                                                )}
                                                                className="cursor-pointer"
                                                            >
                                                                <FileDown />
                                                                Previsualizar
                                                                documento
                                                            </Link>
                                                        </DropdownMenuItem>
                                                    )}
                                                    {puedePrepararReuna && (
                                                        <DropdownMenuItem
                                                            asChild
                                                        >
                                                            <Link
                                                                href={legajosRoutes.reuna.url(
                                                                    legajo.id,
                                                                )}
                                                                className="cursor-pointer"
                                                            >
                                                                <FileArchive />
                                                                Preparar para
                                                                REUNA
                                                                {reunaPendientes >
                                                                    0 && (
                                                                    <span className="ml-auto rounded bg-[#FBEFD9] px-1.5 text-[11px] font-semibold text-[#7A4E0F]">
                                                                        {
                                                                            reunaPendientes
                                                                        }
                                                                    </span>
                                                                )}
                                                            </Link>
                                                        </DropdownMenuItem>
                                                    )}
                                                    {secciones.estadisticas && (
                                                        <DropdownMenuItem
                                                            asChild
                                                        >
                                                            <Link
                                                                href={legajosRoutes.estadisticas.url(
                                                                    legajo.id,
                                                                )}
                                                                className="cursor-pointer"
                                                            >
                                                                <BarChart3 />
                                                                Ver estadísticas
                                                            </Link>
                                                        </DropdownMenuItem>
                                                    )}
                                                    {puedeCambiarEstado && (
                                                        <>
                                                            {(puedeExportarWord ||
                                                                puedePrepararReuna ||
                                                                secciones.estadisticas) && (
                                                                <DropdownMenuSeparator />
                                                            )}
                                                            <DropdownMenuItem
                                                                variant={
                                                                    cerrado
                                                                        ? 'default'
                                                                        : 'destructive'
                                                                }
                                                                onSelect={
                                                                    cambiarEstado
                                                                }
                                                                className="cursor-pointer"
                                                            >
                                                                {cerrado ? (
                                                                    <LockOpen />
                                                                ) : (
                                                                    <Lock />
                                                                )}
                                                                {cerrado
                                                                    ? 'Reabrir legajo'
                                                                    : 'Cerrar legajo'}
                                                            </DropdownMenuItem>
                                                        </>
                                                    )}
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        )}
                                    </>
                                )}
                            </div>
                        </div>

                        {datosClave.length > 0 && (
                            <dl className="mt-4 grid grid-cols-2 gap-4 border-t border-[#E3E9E5] pt-4 sm:mt-6 sm:grid-cols-4 sm:gap-6 sm:pt-6">
                                {datosClave.map((dato) => (
                                    <div
                                        key={dato.etiqueta}
                                        className="min-w-0"
                                    >
                                        <dt className="text-xs font-medium text-[#5d6f78]">
                                            {dato.etiqueta}
                                        </dt>
                                        <dd className="mt-1 flex items-center gap-1.5 truncate text-sm text-[#173247] sm:text-[15px]">
                                            {dato.valor}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        )}
                    </div>
                </section>

                {puedePrepararReuna && reunaPendientes > 0 && (
                    <div
                        role="status"
                        className="mb-4 flex flex-col gap-2 rounded-lg border border-[#EAD3A8] bg-[#FDF6E9] px-3 py-2.5 text-[13px] text-[#6B4A12] sm:flex-row sm:items-center sm:justify-between"
                    >
                        <p>
                            <span className="font-semibold">
                                {reunaPendientes}{' '}
                                {reunaPendientes === 1
                                    ? 'elemento pendiente'
                                    : 'elementos pendientes'}
                            </span>{' '}
                            de cargar en REUNA
                        </p>
                        <Link
                            href={legajosRoutes.reuna.url(legajo.id)}
                            className="inline-flex h-10 items-center justify-center rounded-md border border-[#EAD3A8] bg-white px-3 text-[13px] font-medium text-[#6B4A12] hover:bg-[#FBF1DE] sm:h-8"
                        >
                            Preparar para REUNA
                        </Link>
                    </div>
                )}

                <div className="mb-6">
                    <ResumenErrores errors={resumenErrors} />
                </div>

                {seccionesNavegables.length > 1 && (
                    <nav
                        ref={navSeccionesRef}
                        aria-label="Secciones del legajo"
                        className="sticky top-[var(--site-header-height,0px)] z-20 -mx-3 mb-4 border-b border-[#DCE3DF] bg-[#F4F6F5] sm:mx-0 sm:rounded-lg sm:border"
                    >
                        <ul className="flex [scrollbar-width:none] overflow-x-auto px-1 sm:gap-1 sm:p-1">
                            {seccionesNavegables.map((seccion) => {
                                const activa =
                                    seccionActivaVisible === seccion.id;

                                return (
                                    <li key={seccion.id} className="shrink-0">
                                        <button
                                            type="button"
                                            onClick={(event) => {
                                                event.currentTarget.scrollIntoView(
                                                    {
                                                        block: 'nearest',
                                                        inline: 'nearest',
                                                    },
                                                );
                                                desplazarASeccion(seccion.id);
                                            }}
                                            aria-current={
                                                activa ? 'page' : undefined
                                            }
                                            className={`inline-flex min-h-11 items-center border-b-2 px-3 text-sm font-semibold whitespace-nowrap transition sm:min-h-9 sm:rounded-md sm:border-b-0 sm:text-[13px] ${activa ? 'border-[#2C4A5E] text-[#173247] sm:bg-white sm:shadow-sm' : 'border-transparent text-[#5d6f78] hover:text-[#173247] sm:hover:bg-white'}`}
                                        >
                                            {seccion.label}
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    </nav>
                )}

                <div className="relative">
                    <div
                        ref={contenedorSeccionesRef}
                        className="relative overflow-hidden rounded-2xl"
                    >
                        {(secciones.persona ||
                            secciones.seguimiento ||
                            secciones.situacion) && (
                            <div
                                data-legajo-section="resumen"
                                aria-hidden={seccionActivaVisible !== 'resumen'}
                                className={clasePanel('resumen')}
                            >
                                <section
                                    id="resumen"
                                    aria-labelledby="titulo-resumen"
                                    className="scroll-mt-20"
                                >
                                    <GrupoTitulo id="titulo-resumen">
                                        Resumen del caso
                                    </GrupoTitulo>
                                    <div
                                        className={`grid gap-5 ${
                                            (secciones.persona ||
                                                secciones.seguimiento) &&
                                            secciones.situacion
                                                ? 'md:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]'
                                                : ''
                                        }`}
                                    >
                                        {(secciones.persona ||
                                            secciones.seguimiento) && (
                                            <Card className={tarjetaClass}>
                                                <CardHeader className="border-b border-[#E4E8E5] bg-[#F8FAF9] px-5 py-4">
                                                    <CardTitle
                                                        className={tituloCard}
                                                        style={{
                                                            fontFamily:
                                                                FONT_HEADING,
                                                        }}
                                                    >
                                                        Datos del caso
                                                    </CardTitle>
                                                </CardHeader>
                                                <CardContent className="space-y-5 px-5 py-5">
                                                    {secciones.persona && (
                                                        <div>
                                                            <p
                                                                className={
                                                                    subtituloGrupo
                                                                }
                                                            >
                                                                Persona titular
                                                            </p>
                                                            {legajo.persona ? (
                                                                <dl className="mt-3 grid gap-4 sm:grid-cols-2">
                                                                    <div className="sm:col-span-2">
                                                                        <Dato etiqueta="Nombre">
                                                                            <Link
                                                                                href={`/personas/${legajo.persona.id}`}
                                                                                className="font-semibold text-[#2C4A5E] underline"
                                                                            >
                                                                                {
                                                                                    legajo
                                                                                        .persona
                                                                                        .nombre_completo
                                                                                }
                                                                            </Link>
                                                                        </Dato>
                                                                    </div>
                                                                    <Dato etiqueta="DNI">
                                                                        {legajo
                                                                            .persona
                                                                            .dni ? (
                                                                            legajo
                                                                                .persona
                                                                                .dni
                                                                        ) : editandoLegajo ? (
                                                                            <span className="block">
                                                                                <Input
                                                                                    aria-label="DNI"
                                                                                    value={
                                                                                        legajoEditForm
                                                                                            .data
                                                                                            .dni
                                                                                    }
                                                                                    onChange={(
                                                                                        event,
                                                                                    ) =>
                                                                                        legajoEditForm.setData(
                                                                                            'dni',
                                                                                            event
                                                                                                .target
                                                                                                .value,
                                                                                        )
                                                                                    }
                                                                                    inputMode="numeric"
                                                                                    placeholder="Completar DNI"
                                                                                    className="h-9 max-w-[180px] border-[#D5D1C6] bg-white text-sm"
                                                                                />
                                                                                <InputError
                                                                                    message={
                                                                                        legajoEditForm
                                                                                            .errors
                                                                                            .dni
                                                                                    }
                                                                                />
                                                                            </span>
                                                                        ) : (
                                                                            <span className="text-[#8A5D10]">
                                                                                Sin
                                                                                DNI
                                                                                {legajo
                                                                                    .persona
                                                                                    .motivo_sin_dni
                                                                                    ? ` · ${legajo.persona.motivo_sin_dni}`
                                                                                    : ''}
                                                                            </span>
                                                                        )}
                                                                    </Dato>
                                                                    <Dato etiqueta="Edad">
                                                                        {legajo
                                                                            .persona
                                                                            .edad !==
                                                                        null
                                                                            ? `${legajo.persona.edad} años`
                                                                            : null}
                                                                    </Dato>
                                                                    <UbicacionPersona
                                                                        ubicacion={
                                                                            legajo
                                                                                .persona
                                                                                .ubicacion
                                                                        }
                                                                        editando={
                                                                            editandoLegajo
                                                                        }
                                                                        valores={
                                                                            legajoEditForm.data
                                                                        }
                                                                        onChange={(
                                                                            valores,
                                                                        ) =>
                                                                            legajoEditForm.setData(
                                                                                (
                                                                                    actual,
                                                                                ) => ({
                                                                                    ...actual,
                                                                                    ...valores,
                                                                                }),
                                                                            )
                                                                        }
                                                                        errores={
                                                                            legajoEditForm.errors
                                                                        }
                                                                        provincias={
                                                                            provincias
                                                                        }
                                                                    />
                                                                </dl>
                                                            ) : (
                                                                <p className="mt-3 text-sm text-[#5d6f78]">
                                                                    Sin persona
                                                                    asociada.
                                                                </p>
                                                            )}
                                                        </div>
                                                    )}
                                                    {secciones.seguimiento && (
                                                        <div
                                                            className={
                                                                secciones.persona
                                                                    ? 'border-t border-[#E4E8E5] pt-5'
                                                                    : ''
                                                            }
                                                        >
                                                            <p
                                                                className={
                                                                    subtituloGrupo
                                                                }
                                                            >
                                                                Seguimiento
                                                            </p>
                                                            <dl className="mt-3 grid gap-4 sm:grid-cols-2">
                                                                <Dato etiqueta="Fecha de apertura">
                                                                    {
                                                                        legajo.fecha_apertura
                                                                    }
                                                                </Dato>
                                                                {cerrado && (
                                                                    <Dato etiqueta="Fecha de cierre">
                                                                        {
                                                                            legajo.fecha_cierre
                                                                        }
                                                                    </Dato>
                                                                )}
                                                                <Dato etiqueta="Profesional asignado">
                                                                    <span className="inline-flex items-center gap-2">
                                                                        {legajo.profesional && (
                                                                            <UserAvatar
                                                                                name={
                                                                                    legajo.profesional
                                                                                }
                                                                                src={
                                                                                    legajo.profesional_avatar
                                                                                }
                                                                                className="size-6"
                                                                                fallbackClassName="text-[10px]"
                                                                            />
                                                                        )}
                                                                        {
                                                                            legajo.profesional
                                                                        }
                                                                    </span>
                                                                </Dato>
                                                                <div className="sm:col-span-2">
                                                                    <Dato etiqueta="Origen de la derivación">
                                                                        {editandoLegajo ? (
                                                                            <div className="grid gap-1.5">
                                                                                <Input
                                                                                    value={
                                                                                        legajoEditForm
                                                                                            .data
                                                                                            .origen_derivacion
                                                                                    }
                                                                                    onChange={(
                                                                                        event,
                                                                                    ) =>
                                                                                        legajoEditForm.setData(
                                                                                            'origen_derivacion',
                                                                                            event
                                                                                                .target
                                                                                                .value,
                                                                                        )
                                                                                    }
                                                                                    className="h-10 border-[#D5D1C6] bg-white text-sm font-normal text-[#2B2F36] shadow-none"
                                                                                />
                                                                                {legajoEditForm
                                                                                    .errors
                                                                                    .origen_derivacion && (
                                                                                    <span className="text-xs font-medium text-[#A84635]">
                                                                                        {
                                                                                            legajoEditForm
                                                                                                .errors
                                                                                                .origen_derivacion
                                                                                        }
                                                                                    </span>
                                                                                )}
                                                                            </div>
                                                                        ) : (
                                                                            legajo.origen_derivacion
                                                                        )}
                                                                    </Dato>
                                                                </div>
                                                            </dl>
                                                            {cerrado && (
                                                                <div className="mt-5 grid gap-3 rounded-xl border border-[#E8D7DA] bg-[#FFF8F8] p-4 sm:grid-cols-2">
                                                                    <div className="sm:col-span-2">
                                                                        <p className="text-[length:calc(0.62rem_+_2px)] font-bold tracking-[0.1em] text-[#A84635] uppercase">
                                                                            Motivo
                                                                            registrado
                                                                        </p>
                                                                        <p className="mt-1 text-sm leading-6 whitespace-pre-line text-[#2B2F36]">
                                                                            {legajo.motivo_cierre ??
                                                                                'Sin motivo informado'}
                                                                        </p>
                                                                    </div>
                                                                    <Dato etiqueta="Cerró el legajo">
                                                                        {legajo.cerrado_por ??
                                                                            'Usuario no disponible'}
                                                                    </Dato>
                                                                </div>
                                                            )}
                                                        </div>
                                                    )}
                                                </CardContent>
                                            </Card>
                                        )}

                                        {secciones.situacion && (
                                            <Card className={tarjetaClass}>
                                                <CardHeader className="border-b border-[#E4E8E5] bg-[#F8FAF9] px-5 py-4">
                                                    <CardTitle
                                                        className={tituloCard}
                                                        style={{
                                                            fontFamily:
                                                                FONT_HEADING,
                                                        }}
                                                    >
                                                        Situación del caso
                                                    </CardTitle>
                                                </CardHeader>
                                                <CardContent className="px-5 py-5">
                                                    <dl className="grid gap-4 sm:grid-cols-2">
                                                        <ProblematicaLegajo
                                                            legajoId={legajo.id}
                                                            problematica={
                                                                legajo.problematica
                                                            }
                                                            historial={
                                                                legajo.historial_problematica
                                                            }
                                                            opciones={
                                                                problematicasDisponibles
                                                            }
                                                            idOtros={
                                                                problematicaOtrosId
                                                            }
                                                            puedeCambiar={
                                                                puedeEditarLegajo &&
                                                                !editandoLegajo
                                                            }
                                                        />
                                                        <Dato etiqueta="Observaciones">
                                                            {editandoLegajo ? (
                                                                <div className="grid gap-1.5">
                                                                    <textarea
                                                                        value={
                                                                            legajoEditForm
                                                                                .data
                                                                                .observaciones
                                                                        }
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            legajoEditForm.setData(
                                                                                'observaciones',
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                            )
                                                                        }
                                                                        rows={4}
                                                                        className="w-full resize-y rounded-lg border border-[#D5D1C6] bg-white px-3 py-2 text-sm font-normal text-[#2B2F36] outline-none focus:border-[#2C4A5E] focus:ring-2 focus:ring-[#2C4A5E]/20"
                                                                    />
                                                                    {legajoEditForm
                                                                        .errors
                                                                        .observaciones && (
                                                                        <span className="text-xs font-medium text-[#A84635]">
                                                                            {
                                                                                legajoEditForm
                                                                                    .errors
                                                                                    .observaciones
                                                                            }
                                                                        </span>
                                                                    )}
                                                                </div>
                                                            ) : (
                                                                legajo.observaciones
                                                            )}
                                                        </Dato>
                                                    </dl>
                                                    {genero !== null && (
                                                        <BloqueGenero
                                                            marcas={genero}
                                                            embebida
                                                        />
                                                    )}
                                                    {editandoLegajo && (
                                                        <div className="mt-5 flex flex-col gap-2 border-t border-[#E4E8E5] pt-5 sm:flex-row sm:justify-end">
                                                            <button
                                                                type="button"
                                                                onClick={
                                                                    cancelarEdicionLegajo
                                                                }
                                                                className="inline-flex h-11 items-center justify-center gap-2 rounded-lg border border-[#D5D1C6] px-4 text-sm font-semibold text-[#2B2F36] transition hover:bg-[#F4F6F5] sm:h-10"
                                                            >
                                                                Cancelar
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={
                                                                    guardarLegajo
                                                                }
                                                                disabled={
                                                                    legajoEditForm.processing
                                                                }
                                                                className="inline-flex h-11 items-center justify-center gap-2 rounded-lg bg-[#2C4A5E] px-4 text-sm font-semibold text-white transition hover:bg-[#1F394B] disabled:cursor-not-allowed disabled:opacity-60 sm:h-10"
                                                            >
                                                                <CheckCircle2
                                                                    size={15}
                                                                />
                                                                {legajoEditForm.processing
                                                                    ? 'Guardando...'
                                                                    : 'Guardar cambios'}
                                                            </button>
                                                        </div>
                                                    )}
                                                </CardContent>
                                            </Card>
                                        )}

                                        {legajo.tiene_penal_juvenil &&
                                            entramados && (
                                                <EntramadosPenal
                                                    legajoId={legajo.id}
                                                    resumen={entramados}
                                                    puedeVincular={
                                                        puedeVincularEntramados
                                                    }
                                                    tituloClassName={tituloCard}
                                                    fontHeading={FONT_HEADING}
                                                />
                                            )}

                                        {genero !== null &&
                                            !secciones.situacion && (
                                                <BloqueGenero
                                                    marcas={genero}
                                                    embebida={false}
                                                />
                                            )}
                                    </div>
                                </section>
                            </div>
                        )}

                        {secciones.persona && (
                            <div
                                data-legajo-section="salud"
                                aria-hidden={seccionActivaVisible !== 'salud'}
                                className={clasePanel('salud')}
                            >
                                <section
                                    id="salud"
                                    aria-labelledby="titulo-salud"
                                    className="scroll-mt-20"
                                >
                                    <GrupoTitulo id="titulo-salud">
                                        Salud y documentación
                                    </GrupoTitulo>
                                    <div className="grid gap-5 md:grid-cols-2">
                                        <CudModule
                                            legajoId={legajo.id}
                                            reuna={puedePrepararReuna}
                                            cud={cud}
                                            puedeGestionar={puedeGestionarCud}
                                        />
                                        <CoberturaSaludModule
                                            legajoId={legajo.id}
                                            reuna={puedePrepararReuna}
                                            cobertura={coberturaSalud}
                                            historial={coberturaSaludHistorial}
                                            puedeGestionar={
                                                puedeGestionarCoberturaSalud
                                            }
                                        />
                                    </div>
                                </section>
                            </div>
                        )}

                        {(secciones.medidas_abrigo ||
                            (secciones.auh && auh)) && (
                            <div
                                data-legajo-section="tramites"
                                aria-hidden={
                                    seccionActivaVisible !== 'tramites'
                                }
                                className={clasePanel('tramites')}
                            >
                                <section
                                    id="tramites"
                                    aria-labelledby="titulo-tramites"
                                    className="scroll-mt-20"
                                >
                                    <GrupoTitulo id="titulo-tramites">
                                        Medidas y AUH
                                    </GrupoTitulo>
                                    <div className="space-y-4">
                                        {secciones.medidas_abrigo && (
                                            <MedidasAbrigoModule
                                                legajoId={legajo.id}
                                                reuna={puedePrepararReuna}
                                                medidas={medidasAbrigo}
                                            >
                                                {secciones.auh && auh && (
                                                    <PlanillasMedidaAbrigo
                                                        auh={auh}
                                                        legajoId={legajo.id}
                                                        reuna={
                                                            puedePrepararReuna
                                                        }
                                                        puedeGestionar={
                                                            puedeGestionarAuh
                                                        }
                                                    />
                                                )}
                                            </MedidasAbrigoModule>
                                        )}

                                        {secciones.auh && auh && (
                                            <AuhModule
                                                auh={auh}
                                                sinPlanillasMedida={
                                                    secciones.medidas_abrigo
                                                }
                                                legajoId={legajo.id}
                                                reuna={puedePrepararReuna}
                                                puedeGestionar={
                                                    puedeGestionarAuh
                                                }
                                            />
                                        )}
                                    </div>
                                </section>
                            </div>
                        )}

                        {puedeVerVinculos && (
                            <div
                                data-legajo-section="vinculos"
                                aria-hidden={
                                    seccionActivaVisible !== 'vinculos'
                                }
                                className={clasePanel('vinculos')}
                            >
                                <section
                                    id="vinculos"
                                    aria-labelledby="titulo-vinculos"
                                    className="scroll-mt-20"
                                >
                                    <GrupoTitulo id="titulo-vinculos">
                                        Red familiar
                                    </GrupoTitulo>
                                    <RedFamiliarModule
                                        legajoId={legajo.id}
                                        personaId={legajo.persona?.id ?? null}
                                        vinculos={vinculos}
                                        tiposVinculo={tiposVinculo}
                                        barrios={barrios}
                                        fontHeading={FONT_HEADING}
                                    />
                                </section>
                            </div>
                        )}

                        {secciones.derivaciones && (
                            <LegajoDerivacionesDialog
                                open={derivacionesOpen}
                                onOpenChange={cambiarDerivacionesOpen}
                                legajoId={legajo.id}
                                responsables={responsables}
                                derivaciones={derivaciones}
                                responsablesDisponibles={
                                    responsablesDisponibles
                                }
                                usuarioActualId={usuarioActualId}
                                puedeIniciar={puedeIniciarDerivaciones}
                                maxResponsables={MAX_RESPONSABLES_ACTIVOS}
                                destacadaId={derivacionDestacada}
                                motivosRechazo={motivosRechazo}
                                puedeValorar={puedeValorarRechazos}
                                fontHeading={FONT_HEADING}
                            />
                        )}
                        {secciones.intervenciones && (
                            <div
                                data-legajo-section="intervenciones"
                                aria-hidden={
                                    seccionActivaVisible !== 'intervenciones'
                                }
                                className={clasePanel('intervenciones')}
                            >
                                <section
                                    id="intervenciones"
                                    aria-labelledby="titulo-intervenciones"
                                    className="scroll-mt-20"
                                >
                                    <GrupoTitulo id="titulo-intervenciones">
                                        Intervenciones
                                    </GrupoTitulo>
                                    <Card className={tarjetaClass}>
                                        <CardHeader className="flex flex-col gap-3 border-b border-[#E4E8E5] bg-[#F8FAF9] px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                                            <CardTitle
                                                className={tituloCard}
                                                style={{
                                                    fontFamily: FONT_HEADING,
                                                }}
                                            >
                                                Historial de intervenciones
                                            </CardTitle>
                                            <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                                                {tiposIntervencionDisponibles.length >
                                                    0 && (
                                                    <label className="order-2 sm:order-none">
                                                        <span className="sr-only">
                                                            Filtrar por tipo
                                                        </span>
                                                        <select
                                                            value={
                                                                filtroTipoIntervencion
                                                            }
                                                            onChange={(event) =>
                                                                setFiltroTipoIntervencion(
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="h-11 w-full rounded-md border border-[#DCE3DF] bg-white px-3 text-sm font-medium text-[#2C4A5E] transition outline-none focus:border-[#2C4A5E] focus:ring-2 focus:ring-[#2C4A5E]/20 sm:h-10 sm:w-auto"
                                                        >
                                                            <option value="todas">
                                                                Todos los tipos
                                                            </option>
                                                            {tiposIntervencionDisponibles.map(
                                                                (tipo) => (
                                                                    <option
                                                                        key={
                                                                            tipo
                                                                        }
                                                                        value={
                                                                            tipo
                                                                        }
                                                                    >
                                                                        {tipo}
                                                                    </option>
                                                                ),
                                                            )}
                                                        </select>
                                                    </label>
                                                )}
                                                {puedeGestionarIntervenciones && (
                                                    <Link
                                                        href={`/legajos/${legajo.id}/intervenciones/create`}
                                                        className="order-1 inline-flex h-11 items-center justify-center gap-2 rounded-md bg-[#2C4A5E] px-4 text-sm font-semibold text-white transition hover:bg-[#1F394B] sm:order-none sm:h-10"
                                                    >
                                                        <Plus size={16} />
                                                        Registrar intervención
                                                    </Link>
                                                )}
                                            </div>
                                        </CardHeader>
                                        <CardContent className="px-5 py-5 sm:px-6">
                                            {intervenciones.length === 0 ? (
                                                <div className="rounded-md border border-dashed border-[#DCE3DF] bg-[#FAFBFA] px-5 py-8 text-center">
                                                    <p className="text-sm font-semibold text-[#2C4A5E]">
                                                        Sin intervenciones
                                                        registradas.
                                                    </p>
                                                </div>
                                            ) : intervencionesFiltradas.length ===
                                              0 ? (
                                                <div className="rounded-md border border-dashed border-[#DCE3DF] bg-[#FAFBFA] px-5 py-8 text-center">
                                                    <p className="text-sm font-semibold text-[#2C4A5E]">
                                                        No hay intervenciones
                                                        del tipo seleccionado.
                                                    </p>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setFiltroTipoIntervencion(
                                                                'todas',
                                                            )
                                                        }
                                                        className="mt-1 min-h-11 text-sm font-semibold text-[#2C4A5E] underline sm:min-h-0"
                                                    >
                                                        Quitar filtro
                                                    </button>
                                                </div>
                                            ) : (
                                                <ul className="divide-y divide-[#E4E8E5] overflow-hidden rounded-xl border border-[#DCE3DF]">
                                                    {intervencionesFiltradas.map(
                                                        (intervencion) => (
                                                            <IntervencionDesplegable
                                                                key={
                                                                    intervencion.id
                                                                }
                                                                intervencion={
                                                                    intervencion
                                                                }
                                                                legajoId={
                                                                    legajo.id
                                                                }
                                                                reuna={
                                                                    puedePrepararReuna
                                                                }
                                                                puedeEditar={
                                                                    puedeGestionarIntervenciones
                                                                }
                                                                onVerActa={(
                                                                    url,
                                                                ) =>
                                                                    setVistaActa(
                                                                        url,
                                                                    )
                                                                }
                                                            />
                                                        ),
                                                    )}
                                                </ul>
                                            )}
                                        </CardContent>
                                    </Card>
                                </section>
                            </div>
                        )}
                    </div>
                </div>
            </main>
        </>
    );
}
