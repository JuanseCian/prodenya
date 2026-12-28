import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    Archive,
    Check,
    ChevronLeft,
    ChevronRight,
    Inbox,
    LoaderCircle,
    Mail,
    Paperclip,
    PenLine,
    RefreshCw,
    Reply,
    Search,
    Send,
    SlidersHorizontal,
    Star,
    Tag,
    Trash2,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';

import { MessageSendingIndicator } from '@/components/message-sending-indicator';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useDetalleCorreo } from '@/hooks/use-detalle-correo';
import legajosRoutes from '@/routes/legajos';
import mailbox from '@/routes/mailbox';

type Folder = 'inbox' | 'sent' | 'archive' | 'spam' | 'trash';
type CuentaClave = 'institucional' | 'gmail';

interface Cuenta {
    clave: CuentaClave;
    etiqueta: string;
    direccion: string;
    principal: boolean;
    no_leidos: number;
}

/** Cuenta que recibió o envió cada mensaje, según su proveedor. */
/** Espera máxima de "Actualizar" antes de soltar el botón (el servidor sigue en segundo plano). */
const ESPERA_MAXIMA_SINCRONIZACION_MS = 45_000;

const cuentaDeProveedor: Record<string, CuentaClave> = {
    hostinger: 'institucional',
    google: 'gmail',
};

interface Mensaje {
    id: number;
    message_id: string | null;
    provider: string | null;
    provider_message_id: string | null;
    folder: Folder | null;
    direction: 'incoming' | 'outgoing';
    subject: string;
    from_name: string | null;
    from_email: string;
    to_email: string | null;
    cc_email: string | null;
    bcc_email: string | null;
    received_at: string | null;
    sent_at: string | null;
    is_read: boolean;
    is_starred: boolean;
    has_attachments: boolean;
    estado: string;
    clasificacion_categoria: string | null;
    clasificacion_categoria_label: string | null;
    clasificacion_estado: string | null;
    clasificacion_confianza: number | null;
    clasificacion_metodo: string | null;
    clasificacion_revisado_en: string | null;
    clasificacion_revisado_por: number | null;
    clasificacion_motivos: string[];
    prioridad: string | null;
    body_text: string | null;
    attachments: { index: number; name: string; mime: string; size: number }[];
    legajos: { id: number; numero_legajo: string }[];
    derivacion: {
        asignado_a: number | null;
        fecha_limite: string | null;
    } | null;
    preview: string;
}

interface Paginator<T> {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
}

interface Props {
    mensajes: Paginator<Mensaje>;
    filtros: {
        buscar: string | null;
        no_leidos: boolean;
        estado: string | null;
        clasificacion: string | null;
        clasificacion_estado: string | null;
        prioridad: string | null;
        remitente: string | null;
        asunto: string | null;
        con_adjuntos: boolean | null;
        legajo_id: number | null;
        folder: Folder;
        cuenta: CuentaClave | null;
    };
    carpetas: Record<Folder, number>;
    cuentas: Cuenta[];
    cuentaActual: CuentaClave | null;
    noLeidos: number;
    estados: string[];
    clasificaciones: { value: string; label: string }[];
    clasificacionEstados: string[];
    prioridades: string[];
    responsables: Responsable[];
    syncError: string | null;
    googleConfigured: boolean;
    googleConnected: boolean;
    googleEmail: string | null;
    googleSendAccess: boolean;
}

interface Responsable {
    id: number;
    name: string;
    profesion: string | null;
    rol: string | null;
}

interface LegajoResultado {
    id: number;
    numero_legajo: string;
    nombre: string;
    dni: string | null;
}

const folderItems: { key: Folder; label: string; icon: typeof Inbox }[] = [
    { key: 'inbox', label: 'Bandeja de entrada', icon: Inbox },
    { key: 'sent', label: 'Enviados', icon: Send },
    { key: 'archive', label: 'Archivados', icon: Archive },
    { key: 'spam', label: 'Spam', icon: AlertTriangle },
    { key: 'trash', label: 'Papelera', icon: Trash2 },
];

const estadoClasses: Record<string, string> = {
    Nuevo: 'border-primary/20 bg-secondary text-secondary-foreground',
    Clasificado: 'border-success/25 bg-success/10 text-success',
    Derivado: 'border-warning/30 bg-warning/10 text-warning',
    Respondido: 'border-success/25 bg-success/10 text-success',
    Desestimado: 'border-destructive/25 bg-destructive/10 text-destructive',
};

const formatDate = (value: string | null): string => {
    if (!value) {
        return 'Sin fecha';
    }

    return new Intl.DateTimeFormat('es-AR', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
};

const formatBytes = (bytes: number): string => {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    return `${Math.round(bytes / 1024)} KB`;
};

export default function Mailbox({
    mensajes,
    filtros,
    carpetas,
    noLeidos,
    estados,
    clasificaciones,
    clasificacionEstados,
    prioridades,
    responsables,
    syncError,
    googleConfigured,
    googleConnected,
    googleEmail,
    googleSendAccess,
    cuentas,
    cuentaActual,
}: Props) {
    const [cuenta, setCuenta] = useState<CuentaClave | null>(cuentaActual);
    const [buscar, setBuscar] = useState(filtros.buscar ?? '');
    const [noLeidosFiltro, setNoLeidosFiltro] = useState(filtros.no_leidos);
    const [soloAdjuntosFiltro, setSoloAdjuntosFiltro] = useState(
        filtros.con_adjuntos ?? false,
    );
    const [estadoFiltro, setEstadoFiltro] = useState(filtros.estado ?? '');
    const [clasificacionFiltro, setClasificacionFiltro] = useState(
        filtros.clasificacion ?? '',
    );
    const [clasificacionEstadoFiltro, setClasificacionEstadoFiltro] = useState(
        filtros.clasificacion_estado ?? '',
    );
    const [prioridadFiltro, setPrioridadFiltro] = useState(
        filtros.prioridad ?? '',
    );
    const [folder, setFolder] = useState<Folder>(filtros.folder);
    const [mensajeId, setMensajeId] = useState<number | null>(null);
    const {
        detalle: mensajeDetalle,
        error: errorDetalle,
        cargando: cargandoDetalle,
        recargar: recargarDetalle,
    } = useDetalleCorreo<Mensaje>(
        mensajeId !== null ? mailbox.show.url(mensajeId) : null,
    );
    const [mensajeSeleccionado, setMensajeSeleccionado] =
        useState<Mensaje | null>(null);
    const [estado, setEstado] = useState('Clasificado');
    const [clasificacionCategoria, setClasificacionCategoria] = useState('');
    const [clasificacionPrioridad, setClasificacionPrioridad] =
        useState('normal');
    const [asignadoA, setAsignadoA] = useState('');
    const [fechaLimite, setFechaLimite] = useState('');
    const [legajoQuery, setLegajoQuery] = useState('');
    const [legajosEncontrados, setLegajosEncontrados] = useState<
        LegajoResultado[]
    >([]);
    const [legajosSeleccionados, setLegajosSeleccionados] = useState<
        LegajoResultado[]
    >([]);
    const [composeOpen, setComposeOpen] = useState(false);
    const [composeTo, setComposeTo] = useState('');
    const [composeCc, setComposeCc] = useState('');
    const [composeBcc, setComposeBcc] = useState('');
    const [composeSubject, setComposeSubject] = useState('');
    const [composeBody, setComposeBody] = useState('');
    const [composeReplyId, setComposeReplyId] = useState<number | null>(null);
    const [composeDesde, setComposeDesde] = useState('');
    const [composeFiles, setComposeFiles] = useState<File[]>([]);
    const [sending, setSending] = useState(false);
    const [guardandoDerivacion, setGuardandoDerivacion] = useState(false);
    const [syncing, setSyncing] = useState(false);
    const [filtrosAbiertos, setFiltrosAbiertos] = useState(
        Boolean(
            filtros.estado ||
            filtros.clasificacion ||
            filtros.clasificacion_estado ||
            filtros.prioridad,
        ),
    );

    useEffect(() => {
        if (
            buscar === (filtros.buscar ?? '') &&
            noLeidosFiltro === filtros.no_leidos &&
            soloAdjuntosFiltro === (filtros.con_adjuntos ?? false) &&
            estadoFiltro === (filtros.estado ?? '') &&
            clasificacionFiltro === (filtros.clasificacion ?? '') &&
            clasificacionEstadoFiltro ===
                (filtros.clasificacion_estado ?? '') &&
            prioridadFiltro === (filtros.prioridad ?? '') &&
            folder === filtros.folder &&
            cuenta === filtros.cuenta
        ) {
            return;
        }

        const timeout = setTimeout(() => {
            router.get(
                mailbox.index.url({
                    query: {
                        ...(buscar ? { buscar } : {}),
                        ...(noLeidosFiltro ? { no_leidos: 1 } : {}),
                        ...(soloAdjuntosFiltro ? { con_adjuntos: 1 } : {}),
                        ...(estadoFiltro ? { estado: estadoFiltro } : {}),
                        ...(clasificacionFiltro
                            ? { clasificacion: clasificacionFiltro }
                            : {}),
                        ...(clasificacionEstadoFiltro
                            ? {
                                  clasificacion_estado:
                                      clasificacionEstadoFiltro,
                              }
                            : {}),
                        ...(prioridadFiltro
                            ? { prioridad: prioridadFiltro }
                            : {}),
                        ...(folder !== 'inbox' ? { folder } : {}),
                        ...(cuenta && cuenta !== cuentas[0]?.clave
                            ? { cuenta }
                            : {}),
                    },
                }),
                {},
                { preserveState: true, replace: true, preserveScroll: true },
            );
        }, 300);

        return () => clearTimeout(timeout);
    }, [
        buscar,
        noLeidosFiltro,
        soloAdjuntosFiltro,
        estadoFiltro,
        clasificacionFiltro,
        clasificacionEstadoFiltro,
        prioridadFiltro,
        folder,
        cuenta,
        cuentas,
        filtros,
    ]);

    useEffect(() => {
        if (!mensajeSeleccionado || legajoQuery.trim().length < 2) {
            return;
        }

        const timeout = setTimeout(() => {
            fetch(
                mailbox.legajos.buscar.url({ query: { buscar: legajoQuery } }),
            )
                .then((response) => response.json())
                .then((result: LegajoResultado[]) =>
                    setLegajosEncontrados(result),
                )
                .catch(() => setLegajosEncontrados([]));
        }, 250);

        return () => clearTimeout(timeout);
    }, [legajoQuery, mensajeSeleccionado]);

    const mensajeLista = useMemo(
        () => mensajes.data.find((mensaje) => mensaje.id === mensajeId) ?? null,
        [mensajes.data, mensajeId],
    );

    const abrirMensaje = (mensaje: Mensaje) => {
        setMensajeId(mensaje.id);

        if (!mensaje.is_read) {
            router.patch(
                mailbox.read.url(mensaje.id),
                {},
                { preserveState: true, preserveScroll: true },
            );
        }
    };

    const abrirClasificacion = (mensaje: Mensaje) => {
        setMensajeSeleccionado(mensaje);
        setEstado(mensaje.estado === 'Nuevo' ? 'Clasificado' : mensaje.estado);
        setClasificacionCategoria(mensaje.clasificacion_categoria ?? '');
        setClasificacionPrioridad(mensaje.prioridad ?? 'normal');
        setAsignadoA(mensaje.derivacion?.asignado_a?.toString() ?? '');
        setFechaLimite(mensaje.derivacion?.fecha_limite ?? '');
        setLegajoQuery('');
        setLegajosSeleccionados(
            mensaje.legajos.map((legajo) => ({
                ...legajo,
                nombre: '',
                dni: null,
            })),
        );
    };

    const alternarLegajo = (legajo: LegajoResultado) => {
        setLegajosSeleccionados((actuales) =>
            actuales.some((actual) => actual.id === legajo.id)
                ? actuales.filter((actual) => actual.id !== legajo.id)
                : [...actuales, legajo],
        );
        setLegajoQuery('');
        setLegajosEncontrados([]);
    };

    const guardarClasificacion = () => {
        if (!mensajeSeleccionado) {
            return;
        }

        setGuardandoDerivacion(estado === 'Derivado');
        router.patch(
            mailbox.classify.url(mensajeSeleccionado.id),
            {
                estado,
                legajo_ids: legajosSeleccionados.map((legajo) => legajo.id),
                ...(asignadoA ? { asignado_a: Number(asignadoA) } : {}),
                ...(fechaLimite ? { fecha_limite: fechaLimite } : {}),
                ...(clasificacionCategoria
                    ? { clasificacion_categoria: clasificacionCategoria }
                    : {}),
                ...(clasificacionPrioridad
                    ? { prioridad: clasificacionPrioridad }
                    : {}),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setMensajeSeleccionado(null);
                    recargarDetalle();
                },
                onFinish: () => setGuardandoDerivacion(false),
            },
        );
    };

    const confirmarClasificacion = (mensaje: Mensaje) => {
        router.patch(
            mailbox.classification.confirm.url(mensaje.id),
            {},
            {
                preserveScroll: true,
                onSuccess: () => recargarDetalle(),
            },
        );
    };

    const etiquetaEnvioCorreo =
        composeBody.trim() !== '' && composeFiles.length > 0
            ? 'Enviando mensaje y documentación'
            : composeFiles.length > 0
              ? 'Enviando documentación'
              : 'Enviando mensaje';

    const direccionDeCuenta = (clave: CuentaClave | null): string =>
        cuentas.find((item) => item.clave === clave)?.direccion ?? '';

    const cambiarCuenta = (clave: CuentaClave) => {
        if (clave === cuenta) {
            return;
        }

        setMensajeId(null);
        setFolder('inbox');
        setCuenta(clave);
    };

    /** Los controles de Gmail solo tienen sentido con su cuenta a la vista. */
    const mostrarGmail = cuentaActual === 'gmail' || cuentas.length === 0;

    const abrirNuevoCorreo = () => {
        setComposeTo('');
        setComposeCc('');
        setComposeBcc('');
        setComposeSubject('');
        setComposeBody('');
        setComposeReplyId(null);
        setComposeDesde(direccionDeCuenta(cuentaActual));
        setComposeFiles([]);
        setComposeOpen(true);
    };

    const abrirRespuesta = (mensaje: Mensaje) => {
        setComposeTo(mensaje.from_email);
        setComposeCc('');
        setComposeBcc('');
        setComposeSubject(
            mensaje.subject.startsWith('Re:')
                ? mensaje.subject
                : `Re: ${mensaje.subject}`,
        );
        setComposeBody('');
        setComposeReplyId(mensaje.id);
        setComposeDesde(
            direccionDeCuenta(
                cuentaDeProveedor[mensaje.provider ?? ''] ?? cuentaActual,
            ),
        );
        setComposeFiles([]);
        setComposeOpen(true);
    };

    const enviarCorreo = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData();
        data.append('subject', composeSubject);
        data.append('body', composeBody);

        if (!composeReplyId) {
            data.append('to_email', composeTo);

            if (cuentaActual) {
                data.append('cuenta', cuentaActual);
            }
        }

        if (composeCc) {
            data.append('cc_email', composeCc);
        }

        if (composeBcc) {
            data.append('bcc_email', composeBcc);
        }

        composeFiles.forEach((file) => data.append('attachments[]', file));

        setSending(true);
        router.post(
            composeReplyId
                ? mailbox.reply.url(composeReplyId)
                : mailbox.send.url(),
            data,
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => setComposeOpen(false),
                onFinish: () => setSending(false),
            },
        );
    };

    const sincronizar = () => {
        let limite = 0;
        setSyncing(true);
        router.post(
            mailbox.sync.url(),
            cuentaActual ? { cuenta: cuentaActual } : {},
            {
                preserveScroll: true,
                // Si el servidor de correo no responde, el botón no queda girando: se corta la espera.
                onCancelToken: ({ cancel }) => {
                    limite = window.setTimeout(
                        cancel,
                        ESPERA_MAXIMA_SINCRONIZACION_MS,
                    );
                },
                onCancel: () =>
                    toast.warning(
                        'El servidor de correo tarda en responder. Los correos nuevos van a aparecer solos en unos minutos.',
                    ),
                onFinish: () => {
                    window.clearTimeout(limite);
                    setSyncing(false);
                },
            },
        );
    };

    const desvincularGmail = () => {
        router.post(
            mailbox.google.disconnect.url(),
            {},
            { preserveScroll: true },
        );
    };

    const detalle = mensajeId ? (mensajeDetalle ?? mensajeLista) : null;
    const previousPage = mensajes.links[0];
    const nextPage = mensajes.links[mensajes.links.length - 1];

    const filtrosActivos = [
        estadoFiltro,
        clasificacionFiltro,
        clasificacionEstadoFiltro,
        prioridadFiltro,
    ].filter(Boolean).length;

    const limpiarFiltros = () => {
        setEstadoFiltro('');
        setClasificacionFiltro('');
        setClasificacionEstadoFiltro('');
        setPrioridadFiltro('');
        setNoLeidosFiltro(false);
        setSoloAdjuntosFiltro(false);
    };

    const carpetaActual = folderItems.find((item) => item.key === folder);
    const selectClass =
        'h-11 min-w-0 rounded-xl border-input bg-background px-3 text-sm sm:h-9 sm:text-xs text-foreground outline-none focus:border-ring focus:ring-2 focus:ring-ring/30';
    const chipClass = (activo: boolean) =>
        `inline-flex h-11 shrink-0 items-center gap-1.5 rounded-full border px-3 text-xs sm:h-8 font-semibold transition-colors ${
            activo
                ? 'border-primary bg-primary text-primary-foreground'
                : 'border-border bg-background text-muted-foreground hover:bg-accent hover:text-foreground'
        }`;

    return (
        <>
            <Head title="Mailbox institucional" />
            <main className="admin-page-shell min-h-screen bg-background px-4 py-5 text-foreground sm:px-6 sm:py-6 lg:px-8">
                <div className="mx-auto max-w-[1440px]">
                    <header className="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <h1 className="min-w-0 text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
                            Mailbox institucional
                        </h1>
                        <div className="flex max-w-full min-w-0 flex-wrap items-center gap-2">
                            {!mostrarGmail ? null : googleConnected ? (
                                <div className="flex h-11 max-w-full min-w-0 items-center gap-2 rounded-xl border border-border bg-card pr-1 pl-3 text-xs sm:h-9">
                                    <span className="size-2 rounded-full bg-success" />
                                    <span className="max-w-[220px] min-w-0 truncate font-medium text-foreground">
                                        {googleEmail}
                                    </span>
                                    {googleConfigured && !googleSendAccess && (
                                        <a
                                            href={mailbox.google.redirect.url()}
                                            className="inline-flex h-9 shrink-0 items-center rounded-lg bg-warning/10 px-2 font-semibold text-warning hover:bg-warning/15 sm:h-7"
                                        >
                                            Autorizar envíos
                                        </a>
                                    )}
                                    <button
                                        type="button"
                                        onClick={desvincularGmail}
                                        className="inline-flex h-9 shrink-0 items-center rounded-lg px-2 text-muted-foreground hover:bg-accent hover:text-foreground sm:h-7"
                                    >
                                        Desvincular
                                    </button>
                                </div>
                            ) : googleConfigured ? (
                                <a
                                    href={mailbox.google.redirect.url()}
                                    className="inline-flex h-11 items-center gap-2 rounded-xl border border-input bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-accent hover:text-accent-foreground sm:h-9"
                                >
                                    <span className="size-2 rounded-full bg-muted-foreground/50" />
                                    Vincular Gmail
                                </a>
                            ) : (
                                <Badge className="h-9 border-0 bg-warning/10 px-3 text-warning">
                                    Gmail OAuth sin configurar
                                </Badge>
                            )}
                            <Button
                                type="button"
                                variant="outline"
                                onClick={sincronizar}
                                disabled={syncing}
                                className="h-11 rounded-xl bg-card text-xs sm:h-9"
                                title="Traer correos nuevos"
                                aria-label={
                                    syncing ? 'Actualizando…' : 'Actualizar'
                                }
                            >
                                <RefreshCw
                                    className={`size-3.5 ${syncing ? 'motion-safe:animate-spin motion-reduce:animate-none' : ''}`}
                                />
                                <span className="hidden sm:inline">
                                    {syncing ? 'Actualizando…' : 'Actualizar'}
                                </span>
                            </Button>
                            <Button
                                type="button"
                                onClick={abrirNuevoCorreo}
                                className="h-11 rounded-xl px-4 text-xs sm:h-9"
                            >
                                <PenLine className="size-3.5" />
                                Redactar
                            </Button>
                        </div>
                    </header>

                    {cuentas.length > 1 && (
                        <div
                            role="tablist"
                            aria-label="Cuentas de correo"
                            className="mb-4 grid grid-cols-2 gap-2 sm:flex"
                        >
                            {cuentas.map((item) => {
                                const activa = item.clave === cuenta;

                                return (
                                    <button
                                        key={item.clave}
                                        type="button"
                                        role="tab"
                                        aria-selected={activa}
                                        onClick={() =>
                                            cambiarCuenta(item.clave)
                                        }
                                        className={`flex min-h-12 max-w-full min-w-0 items-center gap-2 rounded-xl border px-3 py-2 text-left transition-colors sm:shrink-0 sm:gap-3 ${
                                            activa
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : 'border-border bg-card text-foreground hover:bg-accent'
                                        }`}
                                    >
                                        {item.clave === 'gmail' ? (
                                            <Mail className="size-4 shrink-0" />
                                        ) : (
                                            <Inbox className="size-4 shrink-0" />
                                        )}
                                        <span className="grid min-w-0">
                                            <span className="truncate text-sm font-semibold">
                                                {item.etiqueta}
                                                {item.principal && (
                                                    <span
                                                        className={`ml-2 hidden text-xs font-medium sm:inline ${activa ? 'text-primary-foreground/80' : 'text-muted-foreground'}`}
                                                    >
                                                        Principal
                                                    </span>
                                                )}
                                            </span>
                                            <span
                                                className={`max-w-[15rem] truncate text-xs sm:max-w-none ${activa ? 'text-primary-foreground/85' : 'text-muted-foreground'}`}
                                            >
                                                {item.direccion}
                                            </span>
                                        </span>
                                        {item.no_leidos > 0 && (
                                            <span
                                                className={`shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums ${activa ? 'bg-primary-foreground/20' : 'bg-primary/10 text-primary'}`}
                                                aria-label={`${item.no_leidos} sin leer`}
                                            >
                                                {item.no_leidos}
                                            </span>
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                    )}

                    {syncError && (
                        <div className="mb-4 rounded-xl border border-destructive/25 bg-destructive/10 px-4 py-3 text-sm text-destructive">
                            No se pudo sincronizar el buzón: {syncError}
                        </div>
                    )}

                    <section className="grid overflow-hidden rounded-2xl border border-border bg-card shadow-sm lg:h-[calc(100svh-11rem)] lg:min-h-[560px] lg:grid-cols-[220px_minmax(320px,380px)_minmax(0,1fr)]">
                        <aside className="min-w-0 border-b border-border bg-surface-soft p-3 lg:overflow-y-auto lg:border-r lg:border-b-0">
                            <nav
                                aria-label="Carpetas"
                                className="flex gap-1 overflow-x-auto lg:grid"
                            >
                                {folderItems.map(
                                    ({ key, label, icon: Icon }) => (
                                        <button
                                            key={key}
                                            type="button"
                                            onClick={() => {
                                                setFolder(key);
                                                setMensajeId(null);
                                            }}
                                            aria-current={
                                                folder === key
                                                    ? 'page'
                                                    : undefined
                                            }
                                            className={`flex h-11 shrink-0 items-center gap-3 rounded-xl px-3 text-left text-sm transition-colors lg:h-10 ${folder === key ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-card hover:text-foreground'}`}
                                        >
                                            <Icon className="size-4" />
                                            <span className="flex-1 truncate">
                                                {label}
                                            </span>
                                            {carpetas[key] > 0 && (
                                                <span
                                                    className={`text-xs tabular-nums ${folder === key ? 'text-primary-foreground/75' : 'text-muted-foreground'}`}
                                                >
                                                    {carpetas[key]}
                                                </span>
                                            )}
                                        </button>
                                    ),
                                )}
                            </nav>

                            {clasificaciones.length > 0 && (
                                <div className="mt-5 hidden border-t border-border pt-4 lg:block">
                                    <p className="px-3 text-xs font-semibold text-muted-foreground">
                                        Categorías
                                    </p>
                                    <div className="mt-2 grid gap-0.5">
                                        {clasificaciones.map((item) => {
                                            const activa =
                                                clasificacionFiltro ===
                                                item.value;

                                            return (
                                                <button
                                                    key={item.value}
                                                    type="button"
                                                    onClick={() =>
                                                        setClasificacionFiltro(
                                                            activa
                                                                ? ''
                                                                : item.value,
                                                        )
                                                    }
                                                    aria-pressed={activa}
                                                    className={`truncate rounded-lg px-3 py-1.5 text-left text-xs transition-colors ${activa ? 'bg-primary/10 font-semibold text-primary' : 'text-muted-foreground hover:bg-card hover:text-foreground'}`}
                                                >
                                                    {item.label}
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>
                            )}
                        </aside>

                        <section
                            className={`min-w-0 flex-col border-b border-border lg:flex lg:min-h-0 lg:border-r lg:border-b-0 ${mensajeId ? 'hidden' : 'flex'}`}
                        >
                            <div className="border-b border-border p-4">
                                <div className="flex items-baseline justify-between gap-2">
                                    <h2 className="font-semibold text-foreground">
                                        {carpetaActual?.label}
                                    </h2>
                                    <p className="text-xs text-muted-foreground">
                                        {mensajes.total} ·{' '}
                                        <span className="font-semibold text-primary">
                                            {noLeidos} sin leer
                                        </span>
                                    </p>
                                </div>
                                <div className="mt-3 flex gap-2">
                                    <div className="relative min-w-0 flex-1">
                                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                        <Input
                                            value={buscar}
                                            onChange={(event) =>
                                                setBuscar(event.target.value)
                                            }
                                            placeholder="Buscar remitente, asunto o contenido"
                                            aria-label="Buscar correos"
                                            className="h-11 rounded-xl bg-background pl-9 text-sm lg:h-10"
                                        />
                                    </div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() =>
                                            setFiltrosAbiertos(!filtrosAbiertos)
                                        }
                                        aria-expanded={filtrosAbiertos}
                                        aria-controls="mailbox-filtros"
                                        className={`h-11 rounded-xl text-xs lg:h-10 ${filtrosAbiertos || filtrosActivos > 0 ? 'border-primary/40 bg-primary/5 text-primary' : 'bg-background'}`}
                                    >
                                        <SlidersHorizontal className="size-3.5" />
                                        Filtros
                                        {filtrosActivos > 0 && (
                                            <span className="rounded-full bg-primary px-1.5 text-xs text-primary-foreground">
                                                {filtrosActivos}
                                            </span>
                                        )}
                                    </Button>
                                </div>
                                <div className="mt-3 flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setNoLeidosFiltro(!noLeidosFiltro)
                                        }
                                        aria-pressed={noLeidosFiltro}
                                        className={chipClass(noLeidosFiltro)}
                                    >
                                        <Mail className="size-3" />
                                        No leídos
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setSoloAdjuntosFiltro(
                                                !soloAdjuntosFiltro,
                                            )
                                        }
                                        aria-pressed={soloAdjuntosFiltro}
                                        className={chipClass(
                                            soloAdjuntosFiltro,
                                        )}
                                    >
                                        <Paperclip className="size-3" />
                                        Con adjuntos
                                    </button>
                                    {(filtrosActivos > 0 ||
                                        noLeidosFiltro ||
                                        soloAdjuntosFiltro) && (
                                        <button
                                            type="button"
                                            onClick={limpiarFiltros}
                                            className="ml-auto h-11 rounded-full px-2 text-xs font-semibold text-muted-foreground hover:text-foreground sm:h-8"
                                        >
                                            Limpiar
                                        </button>
                                    )}
                                </div>
                                {filtrosAbiertos && (
                                    <div
                                        id="mailbox-filtros"
                                        className="mt-3 grid gap-2 rounded-xl border border-border bg-surface-soft p-2 sm:grid-cols-2"
                                    >
                                        <select
                                            value={estadoFiltro}
                                            onChange={(event) =>
                                                setEstadoFiltro(
                                                    event.target.value,
                                                )
                                            }
                                            aria-label="Estado"
                                            className={selectClass}
                                        >
                                            <option value="">
                                                Todos los estados
                                            </option>
                                            {estados.map((item) => (
                                                <option key={item} value={item}>
                                                    {item}
                                                </option>
                                            ))}
                                        </select>
                                        <select
                                            value={prioridadFiltro}
                                            onChange={(event) =>
                                                setPrioridadFiltro(
                                                    event.target.value,
                                                )
                                            }
                                            aria-label="Prioridad"
                                            className={selectClass}
                                        >
                                            <option value="">
                                                Toda prioridad
                                            </option>
                                            {prioridades.map((item) => (
                                                <option key={item} value={item}>
                                                    Prioridad {item}
                                                </option>
                                            ))}
                                        </select>
                                        <select
                                            value={clasificacionFiltro}
                                            onChange={(event) =>
                                                setClasificacionFiltro(
                                                    event.target.value,
                                                )
                                            }
                                            aria-label="Categoría"
                                            className={selectClass}
                                        >
                                            <option value="">
                                                Todas las categorías
                                            </option>
                                            {clasificaciones.map((item) => (
                                                <option
                                                    key={item.value}
                                                    value={item.value}
                                                >
                                                    {item.label}
                                                </option>
                                            ))}
                                        </select>
                                        <select
                                            value={clasificacionEstadoFiltro}
                                            onChange={(event) =>
                                                setClasificacionEstadoFiltro(
                                                    event.target.value,
                                                )
                                            }
                                            aria-label="Revisión de la clasificación"
                                            className={selectClass}
                                        >
                                            <option value="">
                                                Toda revisión
                                            </option>
                                            {clasificacionEstados.map(
                                                (item) => (
                                                    <option
                                                        key={item}
                                                        value={item}
                                                    >
                                                        {item.replaceAll(
                                                            '_',
                                                            ' ',
                                                        )}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                    </div>
                                )}
                            </div>

                            <div
                                className="relative min-h-[320px] flex-1 lg:min-h-0 lg:overflow-y-auto"
                                aria-busy={syncing}
                            >
                                {syncing && (
                                    <div
                                        className="sticky top-0 z-10 flex items-center gap-2 border-b border-primary/15 bg-card px-4 py-2 text-xs font-semibold text-primary"
                                        role="status"
                                        aria-live="polite"
                                    >
                                        <span className="relative flex size-2 shrink-0">
                                            <span className="absolute inline-flex size-full rounded-full bg-primary/45 motion-safe:animate-ping motion-reduce:animate-none" />
                                            <span className="relative inline-flex size-2 rounded-full bg-primary" />
                                        </span>
                                        Buscando correos nuevos…
                                    </div>
                                )}
                                <div
                                    className={`space-y-1 p-2 transition-opacity duration-300 motion-reduce:transition-none ${syncing ? 'opacity-45' : 'opacity-100'}`}
                                >
                                    {mensajes.data.length === 0 ? (
                                        <p className="px-5 py-12 text-center text-sm text-muted-foreground">
                                            No hay correos. Probá con otra
                                            carpeta o filtro.
                                        </p>
                                    ) : (
                                        mensajes.data.map((mensaje) => (
                                            <button
                                                type="button"
                                                key={mensaje.id}
                                                onClick={() =>
                                                    abrirMensaje(mensaje)
                                                }
                                                aria-current={
                                                    mensaje.id === mensajeId
                                                        ? 'true'
                                                        : undefined
                                                }
                                                className={`block w-full rounded-xl px-3.5 py-3 text-left transition-colors hover:bg-accent ${mensaje.id === mensajeId ? 'bg-secondary ring-1 ring-primary/20' : mensaje.is_read ? 'bg-card' : 'bg-surface-soft'}`}
                                            >
                                                <div className="flex items-start gap-3">
                                                    <span
                                                        className={`mt-1.5 size-2 shrink-0 rounded-full ${mensaje.is_read ? 'bg-transparent' : 'bg-primary'}`}
                                                    />
                                                    <div className="min-w-0 flex-1">
                                                        <div className="flex items-start justify-between gap-2">
                                                            <p
                                                                className={`truncate text-sm text-foreground ${mensaje.is_read ? 'font-medium' : 'font-bold'}`}
                                                            >
                                                                {mensaje.direction ===
                                                                'outgoing'
                                                                    ? `Para: ${mensaje.to_email}`
                                                                    : mensaje.from_name ||
                                                                      mensaje.from_email}
                                                            </p>
                                                            <span className="flex shrink-0 items-center gap-1.5">
                                                                {mensaje.has_attachments && (
                                                                    <Paperclip className="size-3 text-muted-foreground" />
                                                                )}
                                                                {mensaje.is_starred && (
                                                                    <Star className="size-3 fill-warning text-warning" />
                                                                )}
                                                                <time className="text-xs text-muted-foreground">
                                                                    {formatDate(
                                                                        mensaje.received_at ??
                                                                            mensaje.sent_at,
                                                                    )}
                                                                </time>
                                                            </span>
                                                        </div>
                                                        <p className="mt-0.5 truncate text-xs font-medium text-foreground/80">
                                                            {mensaje.subject}
                                                        </p>
                                                        <p className="mt-0.5 line-clamp-1 text-xs leading-5 text-muted-foreground">
                                                            {mensaje.preview ||
                                                                'Sin contenido de texto.'}
                                                        </p>
                                                        <div className="mt-1.5 flex flex-wrap items-center gap-1.5">
                                                            {mensaje.estado && (
                                                                <span
                                                                    className={`rounded-full border px-2 py-0.5 text-xs font-semibold ${estadoClasses[mensaje.estado] ?? estadoClasses.Nuevo}`}
                                                                >
                                                                    {
                                                                        mensaje.estado
                                                                    }
                                                                </span>
                                                            )}
                                                            {mensaje.clasificacion_categoria_label && (
                                                                <span className="max-w-[150px] truncate rounded-full border border-primary/20 bg-primary/5 px-2 py-0.5 text-xs font-semibold text-primary">
                                                                    {
                                                                        mensaje.clasificacion_categoria_label
                                                                    }
                                                                </span>
                                                            )}
                                                            {mensaje.prioridad &&
                                                                mensaje.prioridad !==
                                                                    'normal' && (
                                                                    <span className="rounded-full border border-warning/25 bg-warning/10 px-2 py-0.5 text-xs font-semibold text-warning">
                                                                        {
                                                                            mensaje.prioridad
                                                                        }
                                                                    </span>
                                                                )}
                                                        </div>
                                                    </div>
                                                </div>
                                            </button>
                                        ))
                                    )}
                                </div>
                            </div>
                            <div className="flex items-center justify-between border-t border-border px-4 py-3 text-xs text-muted-foreground">
                                <span>
                                    {mensajes.from ?? 0}-{mensajes.to ?? 0} de{' '}
                                    {mensajes.total}
                                </span>
                                <div className="flex items-center gap-1">
                                    <button
                                        type="button"
                                        disabled={!previousPage?.url}
                                        onClick={() =>
                                            previousPage?.url &&
                                            router.visit(previousPage.url, {
                                                preserveState: true,
                                                preserveScroll: true,
                                            })
                                        }
                                        className="flex size-11 items-center justify-center rounded-lg text-muted-foreground hover:bg-accent hover:text-foreground disabled:opacity-40 sm:size-8"
                                        aria-label="Página anterior"
                                    >
                                        <ChevronLeft className="size-4" />
                                    </button>
                                    <span className="px-2 font-medium text-foreground/75">
                                        {mensajes.current_page} /{' '}
                                        {mensajes.last_page}
                                    </span>
                                    <button
                                        type="button"
                                        disabled={!nextPage?.url}
                                        onClick={() =>
                                            nextPage?.url &&
                                            router.visit(nextPage.url, {
                                                preserveState: true,
                                                preserveScroll: true,
                                            })
                                        }
                                        className="flex size-11 items-center justify-center rounded-lg text-muted-foreground hover:bg-accent hover:text-foreground disabled:opacity-40 sm:size-8"
                                        aria-label="Página siguiente"
                                    >
                                        <ChevronRight className="size-4" />
                                    </button>
                                </div>
                            </div>
                        </section>

                        <section
                            className={`min-w-0 flex-col bg-card lg:flex lg:min-h-0 ${mensajeId ? 'flex' : 'hidden'}`}
                        >
                            {!detalle ? (
                                <div className="flex h-full min-h-[520px] items-center justify-center px-6 text-center">
                                    <h2 className="text-base font-medium text-muted-foreground">
                                        Seleccioná un correo
                                    </h2>
                                </div>
                            ) : (
                                <>
                                    <div className="flex flex-wrap items-center gap-2 border-b border-border px-4 py-3 sm:px-6">
                                        <button
                                            type="button"
                                            onClick={() => setMensajeId(null)}
                                            className="inline-flex h-11 items-center gap-1 rounded-xl pr-3 pl-2 text-sm font-semibold text-muted-foreground hover:bg-accent hover:text-foreground lg:hidden"
                                        >
                                            <ChevronLeft className="size-4" />
                                            Bandeja
                                        </button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() =>
                                                abrirRespuesta(detalle)
                                            }
                                            disabled={
                                                detalle.direction === 'outgoing'
                                            }
                                            className="h-11 rounded-xl bg-background text-xs sm:h-9"
                                        >
                                            <Reply className="size-3.5" />
                                            Responder
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() =>
                                                abrirClasificacion(detalle)
                                            }
                                            className="h-11 rounded-xl bg-background text-xs sm:h-9"
                                        >
                                            <Tag className="size-3.5" />
                                            Clasificar
                                        </Button>
                                        {detalle.clasificacion_estado ===
                                            'sugerido_automaticamente' && (
                                            <Button
                                                type="button"
                                                onClick={() =>
                                                    confirmarClasificacion(
                                                        detalle,
                                                    )
                                                }
                                                className="h-11 rounded-xl text-xs sm:h-9"
                                            >
                                                <Check className="size-3.5" />
                                                Confirmar sugerencia
                                            </Button>
                                        )}
                                        {errorDetalle && (
                                            <span
                                                className="ml-auto inline-flex items-center gap-2 text-xs font-semibold text-destructive"
                                                role="alert"
                                            >
                                                {errorDetalle}
                                                <button
                                                    type="button"
                                                    onClick={recargarDetalle}
                                                    className="inline-flex min-h-11 items-center rounded-md px-2 text-primary underline-offset-2 hover:underline sm:min-h-8"
                                                >
                                                    Reintentar
                                                </button>
                                            </span>
                                        )}
                                        {cargandoDetalle && (
                                            <span
                                                className="ml-auto inline-flex items-center gap-2 text-xs font-semibold text-primary"
                                                role="status"
                                                aria-live="polite"
                                            >
                                                <LoaderCircle className="size-4 motion-safe:animate-spin motion-reduce:animate-none" />
                                                Cargando mensaje
                                            </span>
                                        )}
                                    </div>
                                    {cargandoDetalle && (
                                        <div
                                            className="h-1 overflow-hidden bg-primary/10"
                                            role="progressbar"
                                            aria-label="Cargando mensaje"
                                        >
                                            <div className="h-full w-1/3 animate-[loading-progress_1.2s_ease-in-out_infinite] rounded-full bg-primary motion-reduce:animate-none" />
                                        </div>
                                    )}

                                    <article
                                        className={`flex-1 px-4 py-5 transition-opacity duration-300 motion-reduce:transition-none sm:px-7 sm:py-6 lg:min-h-0 lg:overflow-y-auto ${cargandoDetalle ? 'opacity-55' : 'opacity-100'}`}
                                        aria-busy={cargandoDetalle}
                                    >
                                        <h2 className="text-xl leading-snug font-semibold tracking-tight break-words text-foreground">
                                            {detalle.subject}
                                        </h2>
                                        <div className="mt-3 flex flex-wrap gap-1.5">
                                            <span
                                                className={`rounded-full border px-2.5 py-1 text-xs font-semibold ${estadoClasses[detalle.estado] ?? estadoClasses.Nuevo}`}
                                            >
                                                {detalle.estado}
                                            </span>
                                            {detalle.clasificacion_categoria_label && (
                                                <span className="rounded-full border border-primary/20 bg-primary/5 px-2.5 py-1 text-xs font-semibold text-primary">
                                                    {
                                                        detalle.clasificacion_categoria_label
                                                    }
                                                </span>
                                            )}
                                            {detalle.prioridad && (
                                                <span className="rounded-full border border-warning/25 bg-warning/10 px-2.5 py-1 text-xs font-semibold text-warning">
                                                    Prioridad{' '}
                                                    {detalle.prioridad}
                                                </span>
                                            )}
                                            {detalle.legajos.map((legajo) => (
                                                <Link
                                                    key={legajo.id}
                                                    href={legajosRoutes.show.url(
                                                        legajo.id,
                                                    )}
                                                    className="inline-flex min-h-11 items-center rounded-full bg-muted px-2.5 text-xs font-medium text-muted-foreground transition-colors hover:bg-accent hover:text-foreground sm:min-h-7"
                                                >
                                                    Legajo{' '}
                                                    {legajo.numero_legajo}
                                                </Link>
                                            ))}
                                        </div>

                                        <div className="mt-5 flex flex-wrap items-start justify-between gap-x-3 gap-y-1 rounded-xl border border-border bg-surface-soft px-4 py-3">
                                            <div className="flex min-w-0 items-center gap-3">
                                                <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-sm font-semibold text-primary">
                                                    {(
                                                        (detalle.direction ===
                                                        'outgoing'
                                                            ? detalle.to_email
                                                            : detalle.from_name ||
                                                              detalle.from_email) ??
                                                        '?'
                                                    )
                                                        .charAt(0)
                                                        .toUpperCase()}
                                                </span>
                                                <div className="min-w-0 text-sm">
                                                    <p className="truncate font-semibold text-foreground">
                                                        {detalle.direction ===
                                                        'outgoing'
                                                            ? `Para: ${detalle.to_email ?? ''}`
                                                            : detalle.from_name ||
                                                              'Remitente desconocido'}
                                                    </p>
                                                    <p className="truncate text-xs text-muted-foreground">
                                                        {detalle.from_email}
                                                        {detalle.cc_email &&
                                                            ` · CC: ${detalle.cc_email}`}
                                                    </p>
                                                </div>
                                            </div>
                                            <time className="shrink-0 text-xs text-muted-foreground">
                                                {formatDate(
                                                    detalle.received_at ??
                                                        detalle.sent_at,
                                                )}
                                            </time>
                                        </div>

                                        <div className="mt-6 max-w-3xl text-sm leading-7 break-words whitespace-pre-wrap text-foreground/80">
                                            {detalle.body_text ||
                                                detalle.preview ||
                                                'Sin contenido de texto.'}
                                        </div>

                                        {detalle.attachments.length > 0 && (
                                            <div className="mt-8 border-t border-border pt-5">
                                                <h3 className="text-sm font-semibold text-foreground">
                                                    Adjuntos (
                                                    {detalle.attachments.length}
                                                    )
                                                </h3>
                                                <div className="mt-3 flex flex-wrap gap-2">
                                                    {detalle.attachments.map(
                                                        (attachment) => (
                                                            <a
                                                                key={
                                                                    attachment.index
                                                                }
                                                                href={mailbox.attachment.url(
                                                                    [
                                                                        detalle.id,
                                                                        attachment.index,
                                                                    ],
                                                                )}
                                                                download
                                                                className="inline-flex min-h-11 max-w-full items-center gap-2 rounded-xl border border-border bg-surface-soft px-3 py-2 text-xs font-semibold text-foreground transition-colors hover:border-primary/50 hover:bg-accent sm:min-h-0"
                                                            >
                                                                <Paperclip className="size-3.5 shrink-0" />
                                                                <span className="truncate">
                                                                    {
                                                                        attachment.name
                                                                    }
                                                                </span>
                                                                <span className="shrink-0 font-normal text-muted-foreground">
                                                                    {formatBytes(
                                                                        attachment.size,
                                                                    )}
                                                                </span>
                                                            </a>
                                                        ),
                                                    )}
                                                </div>
                                            </div>
                                        )}

                                        {detalle.clasificacion_motivos.length >
                                            0 && (
                                            <div className="mt-6 rounded-xl border border-border bg-surface-soft p-4">
                                                <div className="flex items-center justify-between gap-3">
                                                    <h3 className="text-sm font-semibold text-foreground">
                                                        Motivos de la
                                                        clasificación
                                                    </h3>
                                                    {detalle.clasificacion_confianza !==
                                                        null && (
                                                        <span className="text-xs font-semibold text-primary">
                                                            {Math.round(
                                                                detalle.clasificacion_confianza *
                                                                    100,
                                                            )}
                                                            % de confianza
                                                        </span>
                                                    )}
                                                </div>
                                                <ul className="mt-2 space-y-1 text-xs leading-5 text-muted-foreground">
                                                    {detalle.clasificacion_motivos.map(
                                                        (motivo) => (
                                                            <li key={motivo}>
                                                                • {motivo}
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                            </div>
                                        )}
                                    </article>
                                </>
                            )}
                        </section>
                    </section>
                </div>
            </main>

            <Dialog
                open={mensajeSeleccionado !== null}
                onOpenChange={(open) => !open && setMensajeSeleccionado(null)}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>Clasificar comunicación</DialogTitle>
                        <DialogDescription>
                            Vinculá el correo a legajos y, si corresponde,
                            derivalo.
                        </DialogDescription>
                    </DialogHeader>
                    {mensajeSeleccionado && (
                        <div className="space-y-5">
                            <div className="rounded-xl border border-border bg-surface-soft p-4">
                                <p className="text-sm font-semibold break-words text-foreground">
                                    {mensajeSeleccionado.subject}
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {mensajeSeleccionado.from_name ||
                                        mensajeSeleccionado.from_email}{' '}
                                    · {mensajeSeleccionado.from_email}
                                </p>
                            </div>
                            <label className="grid gap-2 text-sm font-semibold text-foreground">
                                Categoría institucional
                                <select
                                    value={clasificacionCategoria}
                                    onChange={(event) =>
                                        setClasificacionCategoria(
                                            event.target.value,
                                        )
                                    }
                                    className="h-11 rounded-xl border-input bg-background px-3 text-sm font-normal sm:h-10"
                                >
                                    <option value="">
                                        Sin cambiar categoría
                                    </option>
                                    {clasificaciones.map((item) => (
                                        <option
                                            key={item.value}
                                            value={item.value}
                                        >
                                            {item.label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="grid gap-2 text-sm font-semibold text-foreground">
                                Prioridad
                                <select
                                    value={clasificacionPrioridad}
                                    onChange={(event) =>
                                        setClasificacionPrioridad(
                                            event.target.value,
                                        )
                                    }
                                    className="h-11 rounded-xl border-input bg-background px-3 text-sm font-normal sm:h-10"
                                >
                                    {prioridades.map((item) => (
                                        <option key={item} value={item}>
                                            {item}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="grid gap-2 text-sm font-semibold text-foreground">
                                Estado
                                <select
                                    value={estado}
                                    onChange={(event) =>
                                        setEstado(event.target.value)
                                    }
                                    className="h-11 rounded-xl border-input bg-background px-3 text-sm font-normal sm:h-10"
                                >
                                    {estados.map((item) => (
                                        <option key={item} value={item}>
                                            {item}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <div className="grid gap-2">
                                <label className="text-sm font-semibold text-foreground">
                                    Legajos vinculados
                                </label>
                                <div className="flex flex-wrap gap-2">
                                    {legajosSeleccionados.map((legajo) => (
                                        <span
                                            key={legajo.id}
                                            className="inline-flex items-center gap-1 rounded-full bg-secondary py-0.5 pr-0.5 pl-3 text-xs font-semibold text-secondary-foreground"
                                        >
                                            {legajo.numero_legajo}
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    alternarLegajo(legajo)
                                                }
                                                aria-label={`Quitar ${legajo.numero_legajo}`}
                                                className="grid size-9 place-items-center rounded-full hover:bg-accent sm:size-7"
                                            >
                                                <X className="size-3" />
                                            </button>
                                        </span>
                                    ))}
                                </div>
                                <div className="relative">
                                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                    <Input
                                        value={legajoQuery}
                                        onChange={(event) =>
                                            setLegajoQuery(event.target.value)
                                        }
                                        placeholder="Buscar por DNI, nombre o número de legajo"
                                        className="h-11 rounded-xl bg-background pl-9 sm:h-10"
                                    />
                                </div>
                                {legajosEncontrados.length > 0 && (
                                    <div className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card">
                                        {legajosEncontrados.map((legajo) => (
                                            <button
                                                key={legajo.id}
                                                type="button"
                                                onClick={() =>
                                                    alternarLegajo(legajo)
                                                }
                                                className="flex min-h-11 w-full items-center justify-between gap-3 px-3 py-2.5 text-left text-sm hover:bg-accent"
                                            >
                                                <span className="min-w-0">
                                                    <strong className="text-foreground">
                                                        {legajo.numero_legajo}
                                                    </strong>
                                                    <small className="ml-2 text-muted-foreground">
                                                        {legajo.nombre}
                                                    </small>
                                                </span>
                                                <span className="text-xs font-semibold text-primary">
                                                    Vincular
                                                </span>
                                            </button>
                                        ))}
                                    </div>
                                )}
                            </div>
                            {estado === 'Derivado' && (
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <label className="grid gap-2 text-sm font-semibold text-foreground">
                                        Responsable
                                        <select
                                            value={asignadoA}
                                            onChange={(event) =>
                                                setAsignadoA(event.target.value)
                                            }
                                            className="h-11 rounded-xl border-input bg-background px-3 text-sm font-normal sm:h-10"
                                        >
                                            <option value="">
                                                Seleccionar persona
                                            </option>
                                            {responsables.map((responsable) => (
                                                <option
                                                    key={responsable.id}
                                                    value={responsable.id}
                                                >
                                                    {responsable.name}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    <label className="grid gap-2 text-sm font-semibold text-foreground">
                                        Vencimiento
                                        <Input
                                            type="date"
                                            value={fechaLimite}
                                            onChange={(event) =>
                                                setFechaLimite(
                                                    event.target.value,
                                                )
                                            }
                                            className="h-11 rounded-xl bg-background sm:h-10"
                                        />
                                    </label>
                                </div>
                            )}
                        </div>
                    )}
                    <DialogFooter>
                        <MessageSendingIndicator
                            visible={guardandoDerivacion}
                            label="Enviando derivación"
                            compact
                        />
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setMensajeSeleccionado(null)}
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="button"
                            onClick={guardarClasificacion}
                            disabled={guardandoDerivacion}
                            className="rounded-xl"
                        >
                            {guardandoDerivacion
                                ? 'Enviando derivación'
                                : 'Guardar clasificación'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={composeOpen} onOpenChange={setComposeOpen}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>
                            {composeReplyId
                                ? 'Responder correo'
                                : 'Nuevo correo'}
                        </DialogTitle>
                        <DialogDescription>
                            {composeDesde
                                ? `Se envía desde ${composeDesde}.`
                                : 'Se envía desde la cuenta institucional vinculada.'}
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={enviarCorreo} className="grid gap-4">
                        {!composeReplyId && (
                            <label className="grid gap-2 text-sm font-semibold text-foreground">
                                Destinatario
                                <Input
                                    type="email"
                                    required
                                    value={composeTo}
                                    onChange={(event) =>
                                        setComposeTo(event.target.value)
                                    }
                                    placeholder="correo@ejemplo.com"
                                    className="bg-background"
                                />
                            </label>
                        )}
                        <div className="grid gap-4 sm:grid-cols-2">
                            <label className="grid gap-2 text-sm font-semibold text-foreground">
                                CC
                                <Input
                                    type="email"
                                    value={composeCc}
                                    onChange={(event) =>
                                        setComposeCc(event.target.value)
                                    }
                                    placeholder="copia@ejemplo.com"
                                    className="bg-background"
                                />
                            </label>
                            <label className="grid gap-2 text-sm font-semibold text-foreground">
                                CCO
                                <Input
                                    type="email"
                                    value={composeBcc}
                                    onChange={(event) =>
                                        setComposeBcc(event.target.value)
                                    }
                                    placeholder="oculta@ejemplo.com"
                                    className="bg-background"
                                />
                            </label>
                        </div>
                        <label className="grid gap-2 text-sm font-semibold text-foreground">
                            Asunto
                            <Input
                                required
                                value={composeSubject}
                                onChange={(event) =>
                                    setComposeSubject(event.target.value)
                                }
                                className="bg-background"
                            />
                        </label>
                        <label className="grid gap-2 text-sm font-semibold text-foreground">
                            Mensaje
                            <textarea
                                required
                                value={composeBody}
                                onChange={(event) =>
                                    setComposeBody(event.target.value)
                                }
                                rows={8}
                                className="min-h-40 rounded-xl border border-input bg-background px-3 py-2 text-sm outline-none focus:border-ring focus:ring-2 focus:ring-ring/30"
                            />
                        </label>
                        <label className="grid gap-2 text-sm font-semibold text-foreground">
                            Adjuntos
                            <Input
                                type="file"
                                multiple
                                onChange={(event) =>
                                    setComposeFiles(
                                        Array.from(event.target.files ?? []),
                                    )
                                }
                                className="bg-background text-sm font-normal"
                            />
                        </label>
                        <MessageSendingIndicator
                            visible={sending}
                            label={etiquetaEnvioCorreo}
                            compact
                        />
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setComposeOpen(false)}
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                disabled={sending}
                                className="rounded-xl"
                            >
                                <Mail className="size-4" />
                                {sending
                                    ? etiquetaEnvioCorreo
                                    : 'Enviar correo'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
