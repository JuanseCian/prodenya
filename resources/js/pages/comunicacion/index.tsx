import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Check,
    CheckCheck,
    Clock3,
    FileText,
    MessageCircle,
    Paperclip,
    Plus,
    RefreshCw,
    Search,
    Send,
    UserPlus,
    X,
} from 'lucide-react';
import type { FormEvent, KeyboardEvent } from 'react';
import { Fragment, useEffect, useMemo, useRef, useState } from 'react';

import {
    Conversation,
    ConversationContent,
    ConversationScrollButton,
} from '@/components/ui/conversation';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Message,
    MessageAvatar,
    MessageContent,
    MessageGroup,
    MessageHeader,
} from '@/components/ui/message';
import { Skeleton } from '@/components/ui/skeleton';
import { UserAvatar } from '@/components/user-avatar';
import type { RealtimeNotification } from '@/lib/realtime';
import {
    REALTIME_NOTIFICATION_EVENT,
    isMensajeEntregado,
    isMensajePrivado,
} from '@/lib/realtime';

interface Conversacion {
    id: number;
    nombre: string;
    avatar: string | null;
    ultimo_mensaje: string;
    ultimo_mensaje_en: string | null;
    no_leidos: number;
}

interface Recurso {
    tipo: string;
    id: number;
    label: string;
    detail?: string | null;
    accesible?: boolean;
    url?: string | null;
}

interface ArchivoMensaje {
    id: number;
    nombre: string;
    mime: string;
    tamanio: number;
    url: string;
}

interface Mensaje {
    id: number;
    cuerpo: string | null;
    usuario_id: number;
    usuario: string | null;
    usuario_avatar: string | null;
    creado_en: string | null;
    recursos: Recurso[];
    archivos: ArchivoMensaje[];
    entregado_en: string | null;
    estado_entrega?: 'enviando' | 'enviado' | 'entregado';
}

interface Usuario {
    id: number;
    name: string;
    email: string;
    profesion: string | null;
    avatar: string | null;
}

interface Props {
    conversaciones: Conversacion[];
    conversacionSeleccionada: number | null;
    nombreConversacion: string | null;
    avatarConversacion: string | null;
    mensajes: Mensaje[];
    usuarios: Usuario[];
}

/** Mensajes seguidos de la misma persona, dentro de este margen, se agrupan. */
const MINUTOS_PARA_AGRUPAR = 5;

const formatoHora = new Intl.DateTimeFormat('es-AR', {
    hour: '2-digit',
    minute: '2-digit',
});

const inicioDelDia = (fecha: Date) =>
    new Date(fecha.getFullYear(), fecha.getMonth(), fecha.getDate()).getTime();

const diasDesde = (fecha: Date) =>
    Math.round((inicioDelDia(new Date()) - inicioDelDia(fecha)) / 86_400_000);

const capitalizar = (texto: string) =>
    texto.charAt(0).toUpperCase() + texto.slice(1);

const etiquetaDia = (valor: string | null): string => {
    if (!valor) {
        return 'Sin fecha';
    }

    const fecha = new Date(valor);
    const dias = diasDesde(fecha);

    if (dias === 0) {
        return 'Hoy';
    }

    if (dias === 1) {
        return 'Ayer';
    }

    return capitalizar(
        new Intl.DateTimeFormat('es-AR', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year:
                fecha.getFullYear() === new Date().getFullYear()
                    ? undefined
                    : 'numeric',
        }).format(fecha),
    );
};

/** Hora si es de hoy, "Ayer", día de la semana en la última semana o fecha corta. */
const fechaCorta = (valor: string | null): string => {
    if (!valor) {
        return '';
    }

    const fecha = new Date(valor);
    const dias = diasDesde(fecha);

    if (dias === 0) {
        return formatoHora.format(fecha);
    }

    if (dias === 1) {
        return 'Ayer';
    }

    if (dias < 7) {
        return capitalizar(
            new Intl.DateTimeFormat('es-AR', { weekday: 'short' }).format(
                fecha,
            ),
        );
    }

    return new Intl.DateTimeFormat('es-AR', {
        day: '2-digit',
        month: '2-digit',
    }).format(fecha);
};

const formatoTamanio = (bytes: number) => {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${Math.ceil(bytes / 1024)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
};

const normalizar = (texto: string) =>
    texto.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

type GrupoDeMensajes = {
    clave: string;
    usuarioId: number;
    mensajes: Mensaje[];
};

type DiaDeMensajes = {
    dia: string;
    grupos: GrupoDeMensajes[];
};

/** Ordena los mensajes en días y, dentro de cada día, en grupos por persona. */
const agruparMensajes = (mensajes: Mensaje[]): DiaDeMensajes[] => {
    const dias: DiaDeMensajes[] = [];

    mensajes.forEach((mensaje) => {
        const dia = etiquetaDia(mensaje.creado_en);
        let diaActual = dias.at(-1);

        if (!diaActual || diaActual.dia !== dia) {
            diaActual = { dia, grupos: [] };
            dias.push(diaActual);
        }

        const grupo = diaActual.grupos.at(-1);
        const anterior = grupo?.mensajes.at(-1);
        const minutos =
            anterior?.creado_en && mensaje.creado_en
                ? (new Date(mensaje.creado_en).getTime() -
                      new Date(anterior.creado_en).getTime()) /
                  60_000
                : Infinity;

        if (
            grupo &&
            grupo.usuarioId === mensaje.usuario_id &&
            minutos <= MINUTOS_PARA_AGRUPAR
        ) {
            grupo.mensajes.push(mensaje);
        } else {
            diaActual.grupos.push({
                clave: `grupo-${mensaje.id}`,
                usuarioId: mensaje.usuario_id,
                mensajes: [mensaje],
            });
        }
    });

    return dias;
};

function AdjuntosDelMensaje({
    mensaje,
    propio,
}: {
    mensaje: Mensaje;
    propio: boolean;
}) {
    const estiloEnlace = propio
        ? 'border-white/20 bg-white/10 text-white hover:bg-white/15'
        : 'border-[#CFE1D4] bg-[#EAF3ED] text-[#267148] hover:bg-[#DDEBE1]';
    const pendiente = mensaje.estado_entrega === 'enviando';

    return (
        <>
            {mensaje.recursos.length > 0 && (
                <div className={`${mensaje.cuerpo ? 'mt-2' : ''} space-y-1.5`}>
                    {mensaje.recursos.map((recurso) => (
                        <a
                            key={`${recurso.tipo}-${recurso.id}`}
                            href={
                                recurso.accesible
                                    ? (recurso.url ?? '#')
                                    : undefined
                            }
                            className={`flex items-center gap-2 rounded-lg border px-3 py-2 text-xs ${recurso.accesible ? estiloEnlace : 'border-[#E4E8E5] bg-[#F8FAF9] text-[#697586]'}`}
                        >
                            <Paperclip size={14} className="shrink-0" />
                            <span className="truncate font-semibold">
                                {recurso.label}
                            </span>
                            {!recurso.accesible && (
                                <span className="ml-auto shrink-0 text-[11px]">
                                    Sin acceso
                                </span>
                            )}
                        </a>
                    ))}
                </div>
            )}
            {mensaje.archivos.length > 0 && (
                <div
                    className={`${mensaje.cuerpo || mensaje.recursos.length > 0 ? 'mt-2' : ''} space-y-1.5`}
                >
                    {mensaje.archivos.map((archivo) => {
                        if (!pendiente && archivo.mime.startsWith('image/')) {
                            return (
                                <a
                                    key={archivo.id}
                                    href={archivo.url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="block overflow-hidden rounded-xl"
                                >
                                    <img
                                        src={archivo.url}
                                        alt={archivo.nombre}
                                        loading="lazy"
                                        className="max-h-64 w-full object-cover"
                                    />
                                </a>
                            );
                        }

                        return (
                            <a
                                key={archivo.id}
                                href={pendiente ? undefined : archivo.url}
                                target={pendiente ? undefined : '_blank'}
                                rel={pendiente ? undefined : 'noreferrer'}
                                className={`flex items-center gap-2 rounded-lg border px-3 py-2 text-xs ${estiloEnlace}`}
                            >
                                <FileText size={14} className="shrink-0" />
                                <span className="min-w-0 truncate font-semibold">
                                    {archivo.nombre}
                                </span>
                                <span className="ml-auto shrink-0 opacity-70">
                                    {formatoTamanio(archivo.tamanio)}
                                </span>
                            </a>
                        );
                    })}
                </div>
            )}
        </>
    );
}

function EstadoEntrega({
    mensaje,
    propio,
}: {
    mensaje: Mensaje;
    propio: boolean;
}) {
    const estado =
        mensaje.estado_entrega ??
        (mensaje.entregado_en ? 'entregado' : 'enviado');
    const Icon =
        estado === 'enviando'
            ? Clock3
            : estado === 'entregado'
              ? CheckCheck
              : Check;
    const etiqueta =
        estado === 'enviando'
            ? 'Enviando'
            : estado === 'entregado'
              ? 'Entregado'
              : 'Enviado';

    return (
        <span
            className={`inline-flex items-center ${estado === 'entregado' ? (propio ? 'text-[#8EC9FF]' : 'text-[#2684C2]') : propio ? 'text-white/65' : 'text-[#8A9AA1]'}`}
            title={etiqueta}
            aria-label={etiqueta}
        >
            <Icon size={13} strokeWidth={2.4} />
        </span>
    );
}

export default function Comunicacion({
    conversaciones,
    conversacionSeleccionada,
    nombreConversacion,
    avatarConversacion,
    mensajes,
    usuarios,
}: Props) {
    const [mostrarNuevo, setMostrarNuevo] = useState(false);
    const [buscarConversacion, setBuscarConversacion] = useState('');
    const [buscarPersona, setBuscarPersona] = useState('');
    const [abriendoChatCon, setAbriendoChatCon] = useState<number | null>(null);
    const [buscarRecurso, setBuscarRecurso] = useState('');
    const [sugerencias, setSugerencias] = useState<Recurso[]>([]);
    const [recursoSeleccionado, setRecursoSeleccionado] =
        useState<Recurso | null>(null);
    const [mostrarAdjuntos, setMostrarAdjuntos] = useState(false);
    const [recursoModalAbierto, setRecursoModalAbierto] = useState(false);
    const [actualizando, setActualizando] = useState(false);
    const [mensajePendiente, setMensajePendiente] = useState<Mensaje | null>(
        null,
    );
    const archivoInputRef = useRef<HTMLInputElement>(null);
    const textareaRef = useRef<HTMLTextAreaElement>(null);
    const currentUser = usePage().props.auth.user;
    const currentUserId = currentUser.id;

    const mensajeForm = useForm({
        cuerpo: '',
        tipo_recurso: '',
        recurso_id: '',
        archivos: [] as File[],
    });

    useEffect(() => {
        if (buscarRecurso.trim().length < 2) {
            return;
        }

        const controller = new AbortController();
        const timeout = setTimeout(() => {
            fetch(
                `/comunicacion/recursos/buscar?buscar=${encodeURIComponent(buscarRecurso)}`,
                {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                },
            )
                .then((response) => response.json())
                .then((recursos: Recurso[]) => setSugerencias(recursos))
                .catch(() => setSugerencias([]));
        }, 250);

        return () => {
            clearTimeout(timeout);
            controller.abort();
        };
    }, [buscarRecurso]);

    /** El cuadro de texto crece con el mensaje, hasta un máximo. */
    useEffect(() => {
        const textarea = textareaRef.current;

        if (!textarea) {
            return;
        }

        textarea.style.height = 'auto';
        textarea.style.height = `${Math.min(textarea.scrollHeight, 160)}px`;
    }, [mensajeForm.data.cuerpo]);

    const conversacionesVisibles = useMemo(() => {
        const termino = normalizar(buscarConversacion.trim());

        return termino
            ? conversaciones.filter((conversacion) =>
                  normalizar(
                      `${conversacion.nombre} ${conversacion.ultimo_mensaje}`,
                  ).includes(termino),
              )
            : conversaciones;
    }, [buscarConversacion, conversaciones]);

    const personasVisibles = useMemo(() => {
        const termino = normalizar(buscarPersona.trim());

        return termino
            ? usuarios.filter((usuario) =>
                  normalizar(
                      `${usuario.name} ${usuario.profesion ?? ''} ${usuario.email}`,
                  ).includes(termino),
              )
            : usuarios;
    }, [buscarPersona, usuarios]);

    const dias = useMemo(
        () =>
            agruparMensajes(
                mensajePendiente ? [...mensajes, mensajePendiente] : mensajes,
            ),
        [mensajes, mensajePendiente],
    );
    const recursosVisibles =
        buscarRecurso.trim().length >= 2 ? sugerencias : [];
    const puedeEnviar =
        !mensajeForm.processing &&
        (mensajeForm.data.cuerpo.trim() !== '' ||
            recursoSeleccionado !== null ||
            mensajeForm.data.archivos.length > 0);
    const tieneDocumentacion =
        recursoSeleccionado !== null || mensajeForm.data.archivos.length > 0;
    const etiquetaEnvio = tieneDocumentacion
        ? mensajeForm.data.cuerpo.trim() !== ''
            ? 'Enviando mensaje y documentación'
            : 'Enviando documentación'
        : 'Enviando mensaje';

    const abrirChatCon = (usuarioId: number) => {
        setAbriendoChatCon(usuarioId);
        router.post(
            '/comunicacion/conversaciones',
            { usuario_id: usuarioId },
            {
                onSuccess: () => {
                    setMostrarNuevo(false);
                    setBuscarPersona('');
                },
                onFinish: () => setAbriendoChatCon(null),
            },
        );
    };

    const seleccionarRecurso = (recurso: Recurso) => {
        setRecursoSeleccionado(recurso);
        mensajeForm.setData('tipo_recurso', recurso.tipo);
        mensajeForm.setData('recurso_id', String(recurso.id));
        setBuscarRecurso('');
        setSugerencias([]);
        setRecursoModalAbierto(false);
    };

    const abrirSelectorRecursos = () => {
        setMostrarAdjuntos(false);
        setBuscarRecurso('');
        setSugerencias([]);
        setRecursoModalAbierto(true);
    };

    const quitarRecurso = () => {
        setRecursoSeleccionado(null);
        mensajeForm.setData('tipo_recurso', '');
        mensajeForm.setData('recurso_id', '');
    };

    const seleccionarArchivos = (files: FileList | null) => {
        if (!files) {
            return;
        }

        mensajeForm.setData(
            'archivos',
            [...mensajeForm.data.archivos, ...Array.from(files)].slice(0, 10),
        );
    };

    const quitarArchivo = (index: number) => {
        mensajeForm.setData(
            'archivos',
            mensajeForm.data.archivos.filter(
                (_, archivoIndex) => archivoIndex !== index,
            ),
        );
    };

    const enviarMensaje = () => {
        if (!conversacionSeleccionada || !puedeEnviar) {
            return;
        }

        setMensajePendiente({
            id: -Date.now(),
            cuerpo: mensajeForm.data.cuerpo.trim() || null,
            usuario_id: currentUserId,
            usuario: currentUser.name,
            usuario_avatar: currentUser.avatar ?? null,
            creado_en: new Date().toISOString(),
            recursos: recursoSeleccionado ? [recursoSeleccionado] : [],
            archivos: mensajeForm.data.archivos.map((archivo, index) => ({
                id: -(index + 1),
                nombre: archivo.name,
                mime: archivo.type || 'application/octet-stream',
                tamanio: archivo.size,
                url: '',
            })),
            entregado_en: null,
            estado_entrega: 'enviando',
        });

        mensajeForm.post(`/comunicacion/${conversacionSeleccionada}/mensajes`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setMensajePendiente(null);
                mensajeForm.reset();
                quitarRecurso();

                if (archivoInputRef.current) {
                    archivoInputRef.current.value = '';
                }

                textareaRef.current?.focus();
            },
            onError: () => setMensajePendiente(null),
        });
    };

    const enviar = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        enviarMensaje();
    };

    const manejarTeclaMensaje = (event: KeyboardEvent<HTMLTextAreaElement>) => {
        if (
            event.key !== 'Enter' ||
            event.shiftKey ||
            event.nativeEvent.isComposing
        ) {
            return;
        }

        event.preventDefault();
        enviarMensaje();
    };

    /** Cuando llega un mensaje por WebSocket (Pusher), se recarga la conversación sin tocar nada. */
    useEffect(() => {
        const recibirMensaje = (event: Event) => {
            const notification = (event as CustomEvent<RealtimeNotification>)
                .detail;

            if (
                !isMensajePrivado(notification) &&
                !isMensajeEntregado(notification)
            ) {
                return;
            }

            router.reload({
                only: ['conversaciones', 'mensajes', 'comunicacionNoLeidos'],
                onSuccess: (page) => {
                    document.dispatchEvent(
                        new CustomEvent('prodenya:mensajes-changed', {
                            detail: Number(
                                page.props.comunicacionNoLeidos ?? 0,
                            ),
                        }),
                    );
                },
            });
        };

        document.addEventListener(REALTIME_NOTIFICATION_EVENT, recibirMensaje);

        return () =>
            document.removeEventListener(
                REALTIME_NOTIFICATION_EVENT,
                recibirMensaje,
            );
    }, []);

    const actualizar = () => {
        setActualizando(true);
        router.reload({
            only: [
                'conversaciones',
                'mensajes',
                'nombreConversacion',
                'avatarConversacion',
            ],
            onFinish: () => setActualizando(false),
        });
    };

    return (
        <>
            <Head title="Mensajes" />
            <Dialog
                open={recursoModalAbierto}
                onOpenChange={(abierto) => {
                    setRecursoModalAbierto(abierto);

                    if (!abierto) {
                        setBuscarRecurso('');
                        setSugerencias([]);
                    }
                }}
            >
                <DialogContent className="border-[#DCE3DF] bg-[#FBFCFB] sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="text-[#173247]">
                            Compartir legajo o acta
                        </DialogTitle>
                        <DialogDescription className="text-[#697586]">
                            Se comparte un acceso al registro, no una copia.
                            Solo lo abre quien tenga permiso.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="relative">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-[#697586]" />
                        <input
                            autoFocus
                            value={buscarRecurso}
                            onChange={(event) =>
                                setBuscarRecurso(event.target.value)
                            }
                            placeholder="Buscar por número, nombre o título…"
                            className="h-11 w-full rounded-xl border border-[#D5D1C6] bg-white pr-3 pl-10 text-sm text-[#2B2F36] transition outline-none placeholder:text-[#697586] focus:border-[#2C4A5E] focus:ring-2 focus:ring-[#2C4A5E]/20"
                        />
                    </div>
                    <div className="max-h-72 overflow-y-auto rounded-xl border border-[#E4E8E5] bg-white p-1">
                        {recursosVisibles.length > 0 ? (
                            recursosVisibles.map((recurso) => (
                                <button
                                    key={`${recurso.tipo}-${recurso.id}`}
                                    type="button"
                                    onClick={() => seleccionarRecurso(recurso)}
                                    className="flex w-full items-start gap-3 rounded-lg px-3 py-3 text-left transition hover:bg-[#F4F6F5]"
                                >
                                    <Paperclip
                                        size={16}
                                        className="mt-0.5 shrink-0 text-[#6B8F71]"
                                    />
                                    <span className="min-w-0">
                                        <span className="block truncate text-sm font-semibold text-[#2C4A5E]">
                                            {recurso.label}
                                        </span>
                                        {recurso.detail && (
                                            <span className="mt-1 block truncate text-xs text-[#697586]">
                                                {recurso.detail}
                                            </span>
                                        )}
                                    </span>
                                </button>
                            ))
                        ) : (
                            <p className="px-3 py-8 text-center text-sm text-[#697586]">
                                {buscarRecurso.trim().length >= 2
                                    ? 'No encontramos recursos con esa búsqueda.'
                                    : 'Escribí al menos dos caracteres para buscar.'}
                            </p>
                        )}
                    </div>
                </DialogContent>
            </Dialog>

            <main className="admin-page-shell bg-background px-3 py-4 sm:px-6 sm:py-6 lg:px-8">
                <div className="mx-auto max-w-7xl">
                    <div className="grid h-[calc(100dvh-var(--site-header-height,0px)-2rem)] min-h-[520px] overflow-hidden rounded-2xl border border-[#D5E0DA] bg-white shadow-[0_18px_48px_rgba(23,50,71,0.08)] sm:h-[calc(100dvh-var(--site-header-height,0px)-3rem)] lg:grid-cols-[320px_minmax(0,1fr)]">
                        {/* Conversaciones */}
                        <aside
                            className={`min-h-0 flex-col border-[#E4E8E5] bg-[#F8FAF9] lg:flex lg:border-r ${conversacionSeleccionada ? 'hidden' : 'flex'}`}
                        >
                            <div className="flex items-center justify-between gap-2 px-4 pt-4 pb-3">
                                <div>
                                    <h1 className="text-lg font-semibold text-[#173247]">
                                        Mensajes
                                    </h1>
                                    <p className="text-xs text-[#697586]">
                                        {conversaciones.length === 1
                                            ? '1 conversación'
                                            : `${conversaciones.length} conversaciones`}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() =>
                                        setMostrarNuevo((value) => !value)
                                    }
                                    aria-expanded={mostrarNuevo}
                                    className={`inline-flex h-9 items-center gap-1.5 rounded-lg px-3 text-xs font-semibold transition ${mostrarNuevo ? 'border border-[#DCE3DF] bg-white text-[#2C4A5E]' : 'bg-[#2C4A5E] text-white hover:bg-[#1F394B]'}`}
                                >
                                    {mostrarNuevo ? (
                                        <>
                                            <X size={15} /> Cerrar
                                        </>
                                    ) : (
                                        <>
                                            <UserPlus size={15} /> Nuevo chat
                                        </>
                                    )}
                                </button>
                            </div>

                            <div className="px-4 pb-3">
                                <div className="relative">
                                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-[#8a9aa1]" />
                                    <input
                                        type="search"
                                        value={
                                            mostrarNuevo
                                                ? buscarPersona
                                                : buscarConversacion
                                        }
                                        onChange={(event) =>
                                            mostrarNuevo
                                                ? setBuscarPersona(
                                                      event.target.value,
                                                  )
                                                : setBuscarConversacion(
                                                      event.target.value,
                                                  )
                                        }
                                        placeholder={
                                            mostrarNuevo
                                                ? 'Buscar persona por nombre o profesión…'
                                                : 'Buscar conversación…'
                                        }
                                        aria-label={
                                            mostrarNuevo
                                                ? 'Buscar persona'
                                                : 'Buscar conversación'
                                        }
                                        className="h-9 w-full rounded-lg border border-[#DCE3DF] bg-white pr-3 pl-9 text-sm text-[#2B2F36] outline-none placeholder:text-[#8a9aa1] focus:border-[#7db493] focus:ring-2 focus:ring-[#d8eee0]"
                                    />
                                </div>
                            </div>

                            <div className="min-h-0 flex-1 overflow-y-auto px-2 pb-2">
                                {mostrarNuevo ? (
                                    personasVisibles.length === 0 ? (
                                        <p className="px-4 py-10 text-center text-sm text-[#697586]">
                                            No encontramos personas con esa
                                            búsqueda.
                                        </p>
                                    ) : (
                                        personasVisibles.map((usuario) => (
                                            <button
                                                key={usuario.id}
                                                type="button"
                                                onClick={() =>
                                                    abrirChatCon(usuario.id)
                                                }
                                                disabled={
                                                    abriendoChatCon !== null
                                                }
                                                className="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left transition hover:bg-white disabled:opacity-60"
                                            >
                                                <UserAvatar
                                                    name={usuario.name}
                                                    src={usuario.avatar}
                                                    className="size-10"
                                                    fallbackClassName="text-xs"
                                                />
                                                <span className="min-w-0 flex-1">
                                                    <span className="block truncate text-sm font-semibold text-[#2C4A5E]">
                                                        {usuario.name}
                                                    </span>
                                                    <span className="block truncate text-xs text-[#697586]">
                                                        {usuario.profesion ??
                                                            usuario.email}
                                                    </span>
                                                </span>
                                                {abriendoChatCon ===
                                                    usuario.id && (
                                                    <RefreshCw
                                                        size={14}
                                                        className="animate-spin text-[#6B8F71]"
                                                    />
                                                )}
                                            </button>
                                        ))
                                    )
                                ) : conversaciones.length === 0 ? (
                                    <div className="px-4 py-12 text-center">
                                        <MessageCircle className="mx-auto size-8 text-[#6B8F71]" />
                                        <p className="mt-3 text-sm font-semibold text-[#2C4A5E]">
                                            Todavía no tenés conversaciones
                                        </p>
                                        <p className="mt-1 text-xs leading-5 text-[#697586]">
                                            Tocá “Nuevo chat” para escribirle a
                                            alguien del equipo.
                                        </p>
                                    </div>
                                ) : conversacionesVisibles.length === 0 ? (
                                    <p className="px-4 py-10 text-center text-sm text-[#697586]">
                                        Ninguna conversación coincide con “
                                        {buscarConversacion}”.
                                    </p>
                                ) : (
                                    conversacionesVisibles.map(
                                        (conversacion) => {
                                            const activa =
                                                conversacion.id ===
                                                conversacionSeleccionada;
                                            const sinLeer =
                                                conversacion.no_leidos > 0;

                                            return (
                                                <button
                                                    key={conversacion.id}
                                                    type="button"
                                                    onClick={() =>
                                                        router.visit(
                                                            `/comunicacion/${conversacion.id}`,
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                    aria-current={
                                                        activa
                                                            ? 'page'
                                                            : undefined
                                                    }
                                                    className={`mb-0.5 flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left transition ${activa ? 'bg-[#EAF3ED]' : 'hover:bg-white'}`}
                                                >
                                                    <UserAvatar
                                                        name={
                                                            conversacion.nombre
                                                        }
                                                        src={
                                                            conversacion.avatar
                                                        }
                                                        className="size-11"
                                                        fallbackClassName="text-xs"
                                                    />
                                                    <span className="min-w-0 flex-1">
                                                        <span className="flex items-baseline justify-between gap-2">
                                                            <span
                                                                className={`truncate text-sm text-[#173247] ${sinLeer ? 'font-bold' : 'font-semibold'}`}
                                                            >
                                                                {conversacion.nombre ||
                                                                    'Conversación'}
                                                            </span>
                                                            <span
                                                                className={`shrink-0 text-[11px] ${sinLeer ? 'font-semibold text-[#267148]' : 'text-[#8a9aa1]'}`}
                                                            >
                                                                {fechaCorta(
                                                                    conversacion.ultimo_mensaje_en,
                                                                )}
                                                            </span>
                                                        </span>
                                                        <span className="mt-0.5 flex items-center justify-between gap-2">
                                                            <span
                                                                className={`truncate text-xs ${sinLeer ? 'font-medium text-[#2B2F36]' : 'text-[#697586]'}`}
                                                            >
                                                                {
                                                                    conversacion.ultimo_mensaje
                                                                }
                                                            </span>
                                                            {sinLeer && (
                                                                <span className="flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-[#267148] px-1.5 text-[11px] font-bold text-white">
                                                                    {
                                                                        conversacion.no_leidos
                                                                    }
                                                                </span>
                                                            )}
                                                        </span>
                                                    </span>
                                                </button>
                                            );
                                        },
                                    )
                                )}
                            </div>
                        </aside>

                        {/* Conversación abierta */}
                        <section
                            className={`min-h-0 min-w-0 flex-col bg-white lg:flex ${conversacionSeleccionada ? 'flex' : 'hidden'}`}
                        >
                            {conversacionSeleccionada ? (
                                <>
                                    <header className="flex items-center gap-3 border-b border-[#E4E8E5] bg-white px-3 py-3 sm:px-5">
                                        <button
                                            type="button"
                                            onClick={() =>
                                                router.visit('/comunicacion')
                                            }
                                            className="inline-flex size-9 items-center justify-center rounded-lg text-[#2C4A5E] hover:bg-[#F4F6F5] lg:hidden"
                                            aria-label="Volver a las conversaciones"
                                        >
                                            <ArrowLeft size={18} />
                                        </button>
                                        <UserAvatar
                                            name={nombreConversacion}
                                            src={avatarConversacion}
                                            className="size-10"
                                            fallbackClassName="text-xs"
                                        />
                                        <div className="min-w-0 flex-1">
                                            <h2 className="truncate text-[15px] font-semibold text-[#173247]">
                                                {nombreConversacion ||
                                                    'Conversación'}
                                            </h2>
                                            <p className="text-xs text-[#697586]">
                                                Conversación interna · solo la
                                                ven sus participantes
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={actualizar}
                                            disabled={actualizando}
                                            className="inline-flex size-9 items-center justify-center rounded-lg border border-[#DCE3DF] text-[#2C4A5E] transition hover:bg-[#F4F6F5] disabled:opacity-50"
                                            aria-label="Buscar mensajes nuevos"
                                            title="Buscar mensajes nuevos"
                                        >
                                            <RefreshCw
                                                size={16}
                                                className={
                                                    actualizando
                                                        ? 'animate-spin'
                                                        : ''
                                                }
                                            />
                                        </button>
                                    </header>

                                    <Conversation className="min-h-0 bg-[#F4F7F5]">
                                        <ConversationContent className="px-3 py-4 sm:px-6">
                                            {actualizando &&
                                            mensajes.length === 0 ? (
                                                <div className="space-y-4">
                                                    {[0, 1, 2].map((index) => (
                                                        <div
                                                            key={index}
                                                            className={`flex ${index % 2 ? 'justify-end' : 'justify-start'}`}
                                                        >
                                                            <Skeleton className="h-12 w-2/3 max-w-sm rounded-2xl" />
                                                        </div>
                                                    ))}
                                                </div>
                                            ) : mensajes.length === 0 ? (
                                                <div className="flex h-full min-h-72 flex-col items-center justify-center text-center">
                                                    <UserAvatar
                                                        name={
                                                            nombreConversacion
                                                        }
                                                        src={avatarConversacion}
                                                        className="size-16"
                                                        fallbackClassName="text-base"
                                                    />
                                                    <p className="mt-3 text-sm font-semibold text-[#2C4A5E]">
                                                        Empezá la conversación
                                                        con {nombreConversacion}
                                                    </p>
                                                    <p className="mt-1 max-w-xs text-xs leading-5 text-[#697586]">
                                                        Podés escribir, adjuntar
                                                        archivos o compartir un
                                                        legajo o un acta.
                                                    </p>
                                                </div>
                                            ) : (
                                                dias.map((dia) => (
                                                    <Fragment key={dia.dia}>
                                                        <div
                                                            className="sticky top-0 z-10 my-3 flex justify-center"
                                                            role="separator"
                                                        >
                                                            <span className="rounded-full bg-white/95 px-3 py-1 text-[11px] font-semibold text-[#5e747d] shadow-sm ring-1 ring-[#E4E8E5]">
                                                                {dia.dia}
                                                            </span>
                                                        </div>
                                                        {dia.grupos.map(
                                                            (grupo) => {
                                                                const propio =
                                                                    grupo.usuarioId ===
                                                                    currentUserId;
                                                                const primero =
                                                                    grupo
                                                                        .mensajes[0];

                                                                return (
                                                                    <MessageGroup
                                                                        key={
                                                                            grupo.clave
                                                                        }
                                                                        className="mb-3 gap-0.5"
                                                                    >
                                                                        {grupo.mensajes.map(
                                                                            (
                                                                                mensaje,
                                                                                indice,
                                                                            ) => {
                                                                                const ultimo =
                                                                                    indice ===
                                                                                    grupo
                                                                                        .mensajes
                                                                                        .length -
                                                                                        1;

                                                                                return (
                                                                                    <Message
                                                                                        key={
                                                                                            mensaje.id
                                                                                        }
                                                                                        align={
                                                                                            propio
                                                                                                ? 'end'
                                                                                                : 'start'
                                                                                        }
                                                                                    >
                                                                                        {!propio &&
                                                                                            (ultimo ? (
                                                                                                <MessageAvatar className="size-8 bg-transparent">
                                                                                                    <UserAvatar
                                                                                                        name={
                                                                                                            primero.usuario
                                                                                                        }
                                                                                                        src={
                                                                                                            primero.usuario_avatar
                                                                                                        }
                                                                                                        className="size-8"
                                                                                                        fallbackClassName="text-[10px]"
                                                                                                    />
                                                                                                </MessageAvatar>
                                                                                            ) : (
                                                                                                <span
                                                                                                    className="w-8 shrink-0"
                                                                                                    aria-hidden="true"
                                                                                                />
                                                                                            ))}
                                                                                        <MessageContent
                                                                                            className={`max-w-[min(36rem,82%)] gap-1 ${propio ? 'items-end' : 'ml-2 items-start'}`}
                                                                                        >
                                                                                            {!propio &&
                                                                                                indice ===
                                                                                                    0 && (
                                                                                                    <MessageHeader className="px-1 text-xs font-semibold text-[#41634A]">
                                                                                                        {mensaje.usuario ??
                                                                                                            'Usuario'}
                                                                                                    </MessageHeader>
                                                                                                )}
                                                                                            <div
                                                                                                className={`w-fit max-w-full rounded-2xl px-3.5 py-2 text-sm leading-6 shadow-sm ${propio ? `bg-[#2C4A5E] text-white ${ultimo ? 'rounded-br-md' : ''}` : `bg-white text-[#2B2F36] ring-1 ring-[#E4E8E5] ${ultimo ? 'rounded-bl-md' : ''}`}`}
                                                                                            >
                                                                                                {mensaje.cuerpo && (
                                                                                                    <p className="whitespace-pre-wrap">
                                                                                                        {
                                                                                                            mensaje.cuerpo
                                                                                                        }
                                                                                                    </p>
                                                                                                )}
                                                                                                <AdjuntosDelMensaje
                                                                                                    mensaje={
                                                                                                        mensaje
                                                                                                    }
                                                                                                    propio={
                                                                                                        propio
                                                                                                    }
                                                                                                />
                                                                                                <span
                                                                                                    className={`mt-0.5 flex items-center justify-end gap-1 text-[10.5px] tabular-nums ${propio ? 'text-white/65' : 'text-[#8a9aa1]'}`}
                                                                                                >
                                                                                                    <time
                                                                                                        dateTime={
                                                                                                            mensaje.creado_en ??
                                                                                                            undefined
                                                                                                        }
                                                                                                    >
                                                                                                        {mensaje.creado_en
                                                                                                            ? formatoHora.format(
                                                                                                                  new Date(
                                                                                                                      mensaje.creado_en,
                                                                                                                  ),
                                                                                                              )
                                                                                                            : ''}
                                                                                                    </time>
                                                                                                    <EstadoEntrega
                                                                                                        mensaje={
                                                                                                            mensaje
                                                                                                        }
                                                                                                        propio={
                                                                                                            propio
                                                                                                        }
                                                                                                    />
                                                                                                </span>
                                                                                            </div>
                                                                                        </MessageContent>
                                                                                    </Message>
                                                                                );
                                                                            },
                                                                        )}
                                                                    </MessageGroup>
                                                                );
                                                            },
                                                        )}
                                                    </Fragment>
                                                ))
                                            )}
                                        </ConversationContent>
                                        <ConversationScrollButton aria-label="Ir al mensaje más reciente" />
                                    </Conversation>

                                    <form
                                        onSubmit={enviar}
                                        className="border-t border-[#E4E8E5] bg-white px-3 py-3 sm:px-5"
                                    >
                                        {(recursoSeleccionado ||
                                            mensajeForm.data.archivos.length >
                                                0) && (
                                            <div className="mb-2 flex flex-wrap gap-2">
                                                {recursoSeleccionado && (
                                                    <span className="inline-flex max-w-full items-center gap-2 rounded-lg border border-[#CFE1D4] bg-[#EAF3ED] px-2.5 py-1.5 text-xs text-[#267148]">
                                                        <Paperclip
                                                            size={13}
                                                            className="shrink-0"
                                                        />
                                                        <span className="max-w-56 truncate font-semibold">
                                                            {
                                                                recursoSeleccionado.label
                                                            }
                                                        </span>
                                                        <button
                                                            type="button"
                                                            onClick={
                                                                quitarRecurso
                                                            }
                                                            className="rounded p-0.5 hover:bg-[#DDEBE1]"
                                                            aria-label="Quitar recurso"
                                                        >
                                                            <X size={13} />
                                                        </button>
                                                    </span>
                                                )}
                                                {mensajeForm.data.archivos.map(
                                                    (archivo, index) => (
                                                        <span
                                                            key={`${archivo.name}-${index}`}
                                                            className="inline-flex max-w-full items-center gap-2 rounded-lg border border-[#DCE3DF] bg-[#F8FAF9] px-2.5 py-1.5 text-xs text-[#2C4A5E]"
                                                        >
                                                            <FileText
                                                                size={13}
                                                                className="shrink-0 text-[#6B8F71]"
                                                            />
                                                            <span className="max-w-48 truncate font-semibold">
                                                                {archivo.name}
                                                            </span>
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    quitarArchivo(
                                                                        index,
                                                                    )
                                                                }
                                                                className="rounded p-0.5 text-[#697586] hover:bg-[#EAF3ED] hover:text-[#2C4A5E]"
                                                                aria-label={`Quitar ${archivo.name}`}
                                                            >
                                                                <X size={13} />
                                                            </button>
                                                        </span>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                        <div className="flex items-end gap-2">
                                            <div className="relative">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setMostrarAdjuntos(
                                                            (value) => !value,
                                                        )
                                                    }
                                                    className="inline-flex size-10 items-center justify-center rounded-full text-[#2C4A5E] transition hover:bg-[#F4F6F5]"
                                                    aria-label="Adjuntar"
                                                    aria-expanded={
                                                        mostrarAdjuntos
                                                    }
                                                >
                                                    <Plus size={20} />
                                                </button>
                                                {mostrarAdjuntos && (
                                                    <div className="absolute bottom-full left-0 z-30 mb-2 w-60 rounded-xl border border-[#DCE3DF] bg-white p-1.5 shadow-[0_15px_35px_rgba(23,50,71,0.15)]">
                                                        <button
                                                            type="button"
                                                            onClick={
                                                                abrirSelectorRecursos
                                                            }
                                                            className="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm text-[#2C4A5E] hover:bg-[#F4F6F5]"
                                                        >
                                                            <Paperclip
                                                                size={16}
                                                                className="text-[#6B8F71]"
                                                            />
                                                            Legajo o acta
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => {
                                                                setMostrarAdjuntos(
                                                                    false,
                                                                );
                                                                archivoInputRef.current?.click();
                                                            }}
                                                            className="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm text-[#2C4A5E] hover:bg-[#F4F6F5]"
                                                        >
                                                            <FileText
                                                                size={16}
                                                                className="text-[#6B8F71]"
                                                            />
                                                            Foto o archivo
                                                        </button>
                                                    </div>
                                                )}
                                                <input
                                                    ref={archivoInputRef}
                                                    type="file"
                                                    multiple
                                                    accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt,.zip"
                                                    className="hidden"
                                                    onChange={(event) => {
                                                        seleccionarArchivos(
                                                            event.target.files,
                                                        );
                                                        event.target.value = '';
                                                    }}
                                                />
                                            </div>
                                            <textarea
                                                ref={textareaRef}
                                                value={mensajeForm.data.cuerpo}
                                                onChange={(event) =>
                                                    mensajeForm.setData(
                                                        'cuerpo',
                                                        event.target.value,
                                                    )
                                                }
                                                onKeyDown={manejarTeclaMensaje}
                                                rows={1}
                                                placeholder="Escribí un mensaje"
                                                aria-label="Mensaje"
                                                className="block max-h-40 min-h-10 flex-1 resize-none rounded-2xl border border-[#DCE3DF] bg-[#F8FAF9] px-4 py-2 text-sm leading-6 text-[#2B2F36] outline-none placeholder:text-[#8a9aa1] focus:border-[#7db493] focus:bg-white focus:ring-2 focus:ring-[#d8eee0]"
                                            />
                                            <button
                                                type="submit"
                                                disabled={!puedeEnviar}
                                                className="inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-[#2C4A5E] text-white transition hover:bg-[#1F394B] disabled:cursor-not-allowed disabled:opacity-40"
                                                aria-label={
                                                    mensajeForm.processing
                                                        ? etiquetaEnvio
                                                        : 'Enviar mensaje'
                                                }
                                                title={
                                                    mensajeForm.processing
                                                        ? etiquetaEnvio
                                                        : undefined
                                                }
                                            >
                                                <Send
                                                    size={17}
                                                    className={
                                                        mensajeForm.processing
                                                            ? 'motion-safe:animate-pulse'
                                                            : undefined
                                                    }
                                                />
                                            </button>
                                        </div>
                                        <p className="mt-1.5 pl-12 text-[11px] text-[#8a9aa1]">
                                            Enter para enviar · Shift + Enter
                                            para un salto de línea
                                        </p>
                                        {mensajeForm.errors.cuerpo && (
                                            <p className="mt-1 pl-12 text-xs text-[#A84635]">
                                                {mensajeForm.errors.cuerpo}
                                            </p>
                                        )}
                                    </form>
                                </>
                            ) : (
                                <div className="flex flex-1 flex-col items-center justify-center bg-[#F4F7F5] px-6 py-16 text-center">
                                    <span className="flex size-16 items-center justify-center rounded-2xl bg-[#EAF3ED] text-[#267148]">
                                        <MessageCircle size={30} />
                                    </span>
                                    <h2 className="mt-5 text-lg font-semibold text-[#2C4A5E]">
                                        Elegí una conversación
                                    </h2>
                                    <p className="mt-2 max-w-sm text-sm leading-6 text-[#697586]">
                                        O empezá una nueva con cualquier persona
                                        del equipo.
                                    </p>
                                    <button
                                        type="button"
                                        onClick={() => setMostrarNuevo(true)}
                                        className="mt-5 inline-flex h-10 items-center gap-2 rounded-lg bg-[#2C4A5E] px-4 text-sm font-semibold text-white transition hover:bg-[#1F394B]"
                                    >
                                        <UserPlus size={15} />
                                        Nuevo chat
                                    </button>
                                </div>
                            )}
                        </section>
                    </div>
                </div>
            </main>
        </>
    );
}
